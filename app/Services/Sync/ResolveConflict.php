<?php

namespace App\Services\Sync;

use App\Models\SyncConflict;
use App\Models\SyncRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies a human's decision on an open conflict.
 *
 * "sheet" / "api": that side's data wins. When the losing side is missing
 * (an edit-vs-delete conflict), winning with the deleted side deletes the
 * record on the surviving side; winning with the surviving side writes its
 * data back to the missing side. "merge" takes a field-by-field merged record
 * and writes it to both sides.
 */
class ResolveConflict
{
    public function __construct(private readonly AdapterFactory $adapters)
    {
    }

    public function handle(SyncConflict $conflict, string $resolution, ?array $mergedData, User $user): SyncConflict
    {
        if (! $conflict->isOpen()) {
            throw ValidationException::withMessages(['resolution' => 'This conflict is already resolved.']);
        }

        $profile = $conflict->profile;
        $involvesDeletion = in_array($conflict->type, ['edit_delete', 'delete_edit'], true);

        if (! in_array($resolution, ['sheet', 'api', 'merge'], true)) {
            throw ValidationException::withMessages(['resolution' => 'Resolution must be sheet, api or merge.']);
        }

        if ($resolution === 'merge' && $involvesDeletion) {
            throw ValidationException::withMessages(['resolution' => 'A deleted record cannot be merged; pick which side wins.']);
        }

        if ($resolution === 'merge') {
            $mergedData = $this->validatedMerge($conflict, $mergedData);
        }

        $sheet = $this->adapters->sheetFor($profile);
        $api = $this->adapters->apiFor($profile);
        $mapper = new CanonicalMapper($profile);

        $key = $conflict->record_key;
        $sheetData = $conflict->sheet_data;
        $apiData = $conflict->api_data;

        $winning = match ($resolution) {
            'sheet' => $sheetData,
            'api' => $apiData,
            'merge' => $mergedData,
        };

        // ---- Apply to the sheet side --------------------------------------
        $rowNumber = $conflict->row_number ?? $conflict->record?->sheet_row;
        $sheetGone = $sheetData === null;
        $finalSheetPresent = true;

        if ($winning === null) {
            // The deleted sheet side won: remove the sheet row entirely.
            if ($rowNumber) {
                $sheet->removeRow($rowNumber);
            }
            $finalSheetPresent = false;
        } elseif ($sheetGone) {
            $rowNumber = $sheet->addRow($mapper->toSheet($winning));
        } else {
            if (! $rowNumber) {
                $rowNumber = $this->findRowByKey($sheet, $mapper, $profile, $key);
            }
            if ($rowNumber) {
                $sheet->putRow($rowNumber, $mapper->toSheet($winning));
            } else {
                $rowNumber = $sheet->addRow($mapper->toSheet($winning));
            }
        }
        $sheet->flush();

        // ---- Apply to the API side ----------------------------------------
        $apiGone = $apiData === null;
        $finalApiPresent = true;

        if ($winning === null) {
            $api->delete($key);
            $finalApiPresent = false;
        } elseif ($apiGone) {
            $api->create($winning);
        } else {
            $api->update($key, $winning);
        }

        // ---- Persist --------------------------------------------------------
        DB::transaction(function () use ($conflict, $profile, $key, $winning, $finalSheetPresent, $finalApiPresent, $rowNumber, $resolution, $mergedData, $user) {
            if ($finalSheetPresent || $finalApiPresent) {
                $hash = $winning !== null ? Fingerprint::of($winning) : null;
                SyncRecord::updateOrCreate(
                    ['sync_profile_id' => $profile->id, 'record_key' => $key],
                    [
                        'snapshot' => $winning,
                        'sheet_hash' => $finalSheetPresent ? $hash : null,
                        'api_hash' => $finalApiPresent ? $hash : null,
                        'sheet_row' => $finalSheetPresent ? $rowNumber : null,
                        'sheet_present' => $finalSheetPresent,
                        'api_present' => $finalApiPresent,
                    ],
                );
            } else {
                // The winning side was a deletion on both ends: nothing left to track.
                SyncRecord::where('sync_profile_id', $profile->id)->where('record_key', $key)->delete();
            }

            $conflict->update([
                'status' => 'resolved',
                'resolution' => $resolution,
                'resolved_data' => $winning,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ]);
        });

        return $conflict->refresh();
    }

    private function validatedMerge(SyncConflict $conflict, ?array $mergedData): array
    {
        $fields = array_values($conflict->profile->column_mapping);

        if (! is_array($mergedData) || $mergedData === []) {
            throw ValidationException::withMessages(['merged' => 'Merged data is required for a merge resolution.']);
        }

        $clean = [];
        foreach ($fields as $field) {
            $clean[$field] = trim((string) ($mergedData[$field] ?? ''));
        }

        $keyField = $conflict->profile->keyField();
        if ($clean[$keyField] === '') {
            throw ValidationException::withMessages(["merged.{$keyField}" => 'The key field cannot be empty.']);
        }

        if ($clean[$keyField] !== $conflict->record_key) {
            throw ValidationException::withMessages(["merged.{$keyField}" => 'The key field cannot change during a merge.']);
        }

        return $clean;
    }

    private function findRowByKey($sheet, CanonicalMapper $mapper, \App\Models\SyncProfile $profile, string $key): ?int
    {
        foreach ($sheet->rows() as $rowNumber => $row) {
            $canonical = $mapper->toCanonical($row);
            if (($canonical[$profile->keyField()] ?? null) === $key) {
                return $rowNumber;
            }
        }

        return null;
    }
}
