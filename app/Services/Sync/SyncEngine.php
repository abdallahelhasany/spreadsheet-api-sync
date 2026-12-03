<?php

namespace App\Services\Sync;

use App\Models\SyncConflict;
use App\Models\SyncProfile;
use App\Models\SyncRecord;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Two-way sync between the sheet and the API.
 *
 * Change detection compares each side's current fingerprint against the
 * fingerprint recorded at the last sync, per record. A record changed on
 * exactly one side is applied to the other; changed on both it becomes a
 * conflict and nothing is written. Deletions propagate to the other side and
 * never resurrect a record unless a human resolves a conflict that way.
 */
class SyncEngine
{
    public function __construct(private readonly AdapterFactory $adapters)
    {
    }

    public function run(SyncProfile $profile, string $trigger = 'manual', ?User $user = null): SyncRun
    {
        $run = $profile->runs()->create([
            'user_id' => $user?->id,
            'trigger' => $trigger,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            $this->execute($profile, $run);
        } catch (Throwable $e) {
            $run->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            $profile->update(['last_run_at' => now()]);

            throw $e;
        }

        $profile->update(['last_run_at' => now()]);

        return $run->refresh();
    }

    private function execute(SyncProfile $profile, SyncRun $run): void
    {
        $sheet = $this->adapters->sheetFor($profile);
        $api = $this->adapters->apiFor($profile);
        $mapper = new CanonicalMapper($profile);

        // ---- Read the sheet and validate the mapping against its header ----
        $header = $sheet->header();
        $missingColumns = array_diff(array_keys($profile->column_mapping), $header);
        if ($missingColumns !== []) {
            throw new \RuntimeException(
                'Column mapping references sheet columns that do not exist: '.implode(', ', $missingColumns)
            );
        }

        // ---- Map + validate sheet rows --------------------------------------
        /** @var array<string, array{row:int,data:array}> $sheetRecords */
        $sheetRecords = [];
        $counts = array_fill_keys(array_merge(SyncRun::ACTIONS, ['unchanged']), 0);
        $items = [];

        foreach ($sheet->rows() as $rowNumber => $row) {
            $canonical = $mapper->toCanonical($row);
            $problems = $mapper->problems($canonical);
            $key = $canonical[$profile->keyField()] ?? '';

            if ($problems !== []) {
                $counts['skipped']++;
                $items[] = ['record_key' => $key !== '' ? $key : null, 'row_number' => $rowNumber, 'action' => 'skipped',
                    'detail' => 'Row failed validation: '.implode('; ', $problems)];

                continue;
            }

            if (isset($sheetRecords[$key])) {
                $counts['skipped']++;
                $items[] = ['record_key' => $key, 'row_number' => $rowNumber, 'action' => 'skipped',
                    'detail' => "Duplicate key [{$key}]; row {$sheetRecords[$key]['row']} already carries it"];

                continue;
            }

            $sheetRecords[$key] = ['row' => $rowNumber, 'data' => $canonical];
        }

        // ---- Read the API side ----------------------------------------------
        $apiRecords = $api->all();
        $tracked = $profile->records()->get()->keyBy('record_key');
        $openConflicts = $profile->openConflicts()->pluck('id', 'record_key');

        $keys = collect(array_keys($sheetRecords))
            ->merge(array_keys($apiRecords))
            ->merge($tracked->keys())
            ->unique();

        /** @var array<string, array<string, mixed>> $recordUpdates */
        $recordUpdates = [];
        $recordDeletes = [];
        $newConflicts = [];

        foreach ($keys as $key) {
            $s = $sheetRecords[$key] ?? null;
            $a = $apiRecords[$key] ?? null;
            /** @var SyncRecord|null $t */
            $t = $tracked->get($key);

            // An open conflict freezes the record: nothing moves until a human resolves it.
            if ($openConflicts->has($key)) {
                $counts['skipped']++;
                $items[] = ['record_key' => $key, 'row_number' => $s['row'] ?? $t?->sheet_row, 'action' => 'skipped',
                    'detail' => 'Open conflict; resolve it before this record can sync'];

                continue;
            }

            $sHash = $s ? Fingerprint::of($s['data']) : null;
            $aHash = $a ? Fingerprint::of($a) : null;

            $lastSheetHash = $t?->sheet_present ? $t->sheet_hash : null;
            $lastApiHash = $t?->api_present ? $t->api_hash : null;

            $sheetChanged = $sHash !== $lastSheetHash;
            $apiChanged = $aHash !== $lastApiHash;

            try {
                $outcome = $this->reconcile($profile, $sheet, $api, $mapper, $key, $s, $a, $t, $sheetChanged, $apiChanged, $sHash, $aHash);
            } catch (Throwable $e) {
                $counts['skipped']++;
                $items[] = ['record_key' => $key, 'row_number' => $s['row'] ?? $t?->sheet_row, 'action' => 'skipped',
                    'detail' => 'Write failed: '.$e->getMessage()];

                continue;
            }

            if ($outcome === null) {
                $counts['unchanged']++;

                continue;
            }

            $counts[$outcome['action']]++;
            $items[] = ['record_key' => $key, 'row_number' => $outcome['row_number'], 'action' => $outcome['action'], 'detail' => $outcome['detail']];

            if (isset($outcome['conflict'])) {
                $newConflicts[] = $outcome['conflict'] + ['record_key' => $key, 'row_number' => $outcome['row_number']];
            }
            if (isset($outcome['record'])) {
                $recordUpdates[$key] = $outcome['record'];
            }
            if (($outcome['forget'] ?? false) && $t) {
                $recordDeletes[] = $t->id;
            }
        }

        $sheet->flush();

        // ---- Persist state in one transaction -------------------------------
        DB::transaction(function () use ($profile, $run, $counts, $items, $recordUpdates, $recordDeletes, $newConflicts) {
            foreach ($recordUpdates as $key => $attributes) {
                $profile->records()->updateOrCreate(['record_key' => $key], $attributes);
            }
            if ($recordDeletes !== []) {
                SyncRecord::whereIn('id', $recordDeletes)->delete();
            }
            foreach ($newConflicts as $conflict) {
                $profile->conflicts()->create($conflict + ['sync_run_id' => $run->id]);
            }
            foreach ($items as $item) {
                $run->items()->create($item);
            }

            $run->update([
                'status' => 'completed',
                'counts' => $counts,
                'finished_at' => now(),
            ]);
        });
    }

    /**
     * Decide and apply the movement for one record key.
     *
     * @param  array{row:int,data:array}|null  $s
     * @return array{action:string,row_number:?int,detail:?string,record?:array,conflict?:array,forget?:bool}|null
     *         null means "no change".
     */
    private function reconcile(
        SyncProfile $profile,
        \App\Services\Sheets\SheetAdapter $sheet,
        \App\Services\Apis\ApiAdapter $api,
        CanonicalMapper $mapper,
        string $key,
        ?array $s,
        ?array $a,
        ?SyncRecord $t,
        bool $sheetChanged,
        bool $apiChanged,
        ?string $sHash,
        ?string $aHash,
    ): ?array {
        $rowNumber = $s['row'] ?? $t?->sheet_row;

        // ---- Both sides currently present -----------------------------------
        if ($s !== null && $a !== null) {
            if (! $sheetChanged && ! $apiChanged) {
                return null;
            }

            if ($sheetChanged && $apiChanged) {
                if ($sHash === $aHash) {
                    // Both sides made the same edit: just record the new common state.
                    return [
                        'action' => 'updated_api', 'row_number' => $rowNumber,
                        'detail' => 'Both sides made the same change; recorded the new state',
                        'record' => $this->state($s['data'], $sHash, $aHash, $s['row'], true, true),
                    ];
                }

                return [
                    'action' => 'conflict', 'row_number' => $rowNumber,
                    'detail' => 'Edited on both sides since the last sync',
                    'conflict' => [
                        'sync_record_id' => $t?->id,
                        'type' => $t ? 'edit_edit' : 'duplicate_new',
                        'sheet_data' => $s['data'], 'api_data' => $a,
                        'base_data' => $t?->snapshot,
                    ],
                    // Freeze last-synced state so the record does not move until resolved.
                    'record' => $t ? [] : $this->state(null, null, null, $s['row'], true, true),
                ];
            }

            if ($sheetChanged) {
                $api->update($key, $s['data']);

                return [
                    'action' => 'updated_api', 'row_number' => $rowNumber,
                    'detail' => 'Sheet edit applied to the API',
                    'record' => $this->state($s['data'], $sHash, Fingerprint::of($s['data']), $s['row'], true, true),
                ];
            }

            // apiChanged only
            $sheet->putRow($s['row'], $mapper->toSheet($a));

            return [
                'action' => 'updated_sheet', 'row_number' => $s['row'],
                'detail' => 'API edit applied to the sheet',
                'record' => $this->state($a, Fingerprint::of($a), $aHash, $s['row'], true, true),
            ];
        }

        // ---- Only the sheet has it ------------------------------------------
        if ($s !== null && $a === null) {
            if ($t && $t->api_present) {
                // The API deleted it since the last sync.
                if ($sheetChanged) {
                    return [
                        'action' => 'conflict', 'row_number' => $rowNumber,
                        'detail' => 'Edited in the sheet but deleted from the API',
                        'conflict' => [
                            'sync_record_id' => $t->id,
                            'type' => 'edit_delete',
                            'sheet_data' => $s['data'], 'api_data' => null,
                            'base_data' => $t->snapshot,
                        ],
                    ];
                }

                $sheet->removeRow($s['row']);

                return [
                    'action' => 'deleted_sheet', 'row_number' => $s['row'],
                    'detail' => 'Deleted on the API; removed from the sheet (not resurrected)',
                    'record' => $this->state(null, null, null, null, false, false),
                    'forget' => true,
                ];
            }

            // Never seen on the API: create it there.
            $api->create($s['data']);
            $hash = Fingerprint::of($s['data']);

            return [
                'action' => 'created_api', 'row_number' => $s['row'],
                'detail' => 'New sheet row pushed to the API',
                'record' => $this->state($s['data'], $hash, $hash, $s['row'], true, true),
            ];
        }

        // ---- Only the API has it --------------------------------------------
        if ($s === null && $a !== null) {
            if ($t && $t->sheet_present) {
                // The sheet deleted it since the last sync.
                if ($apiChanged) {
                    return [
                        'action' => 'conflict', 'row_number' => $rowNumber,
                        'detail' => 'Deleted from the sheet but edited on the API',
                        'conflict' => [
                            'sync_record_id' => $t->id,
                            'type' => 'delete_edit',
                            'sheet_data' => null, 'api_data' => $a,
                            'base_data' => $t->snapshot,
                        ],
                    ];
                }

                $api->delete($key);

                return [
                    'action' => 'deleted_api', 'row_number' => $rowNumber,
                    'detail' => 'Deleted from the sheet; removed from the API (not resurrected)',
                    'record' => $this->state(null, null, null, null, false, false),
                    'forget' => true,
                ];
            }

            // Never seen in the sheet: add it there.
            $rowNumber = $sheet->addRow($mapper->toSheet($a));

            return [
                'action' => 'created_sheet', 'row_number' => $rowNumber,
                'detail' => 'New API record added to the sheet',
                'record' => $this->state($a, $aHash, $aHash, $rowNumber, true, true),
            ];
        }

        // ---- Neither side has it --------------------------------------------
        if ($t) {
            // Both sides removed it (or a deletion finished propagating): drop the tombstone.
            return [
                'action' => 'unchanged', 'row_number' => null,
                'detail' => 'Absent on both sides; tracking cleared',
                'forget' => true,
            ];
        }

        return null;
    }

    private function state(?array $snapshot, ?string $sheetHash, ?string $apiHash, ?int $sheetRow, bool $sheetPresent, bool $apiPresent): array
    {
        return [
            'snapshot' => $snapshot,
            'sheet_hash' => $sheetHash,
            'api_hash' => $apiHash,
            'sheet_row' => $sheetRow,
            'sheet_present' => $sheetPresent,
            'api_present' => $apiPresent,
        ];
    }
}
