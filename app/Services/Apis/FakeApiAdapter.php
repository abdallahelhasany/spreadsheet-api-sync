<?php

namespace App\Services\Apis;

use App\Models\FakeApiRecord;
use App\Models\SyncProfile;

/**
 * In-database stand-in for a remote API: a per-profile record store that
 * persists between runs, so the demo works offline and API-side changes can
 * be made from the UI or the sandbox HTTP API.
 */
class FakeApiAdapter implements ApiAdapter
{
    public function __construct(private readonly SyncProfile $profile)
    {
    }

    public function all(): array
    {
        return $this->profile->fakeApiRecords()
            ->get()
            ->mapWithKeys(fn (FakeApiRecord $record) => [
                $record->record_key => $this->stringValues($record->data ?? []),
            ])
            ->all();
    }

    public function create(array $record): void
    {
        $key = (string) ($record[$this->profile->keyField()] ?? '');

        $this->profile->fakeApiRecords()->updateOrCreate(
            ['record_key' => $key],
            ['data' => $record],
        );
    }

    public function update(string $key, array $record): void
    {
        $existing = $this->profile->fakeApiRecords()->where('record_key', $key)->first();

        if (! $existing) {
            // An update against a vanished record is a create; the next run's
            // diff sees the record exactly once either way.
            $this->create($record);

            return;
        }

        $existing->update(['data' => $record]);
    }

    public function delete(string $key): void
    {
        $this->profile->fakeApiRecords()->where('record_key', $key)->delete();
    }

    private function stringValues(array $data): array
    {
        return collect($data)->map(fn ($v) => is_scalar($v) || $v === null ? trim((string) $v) : json_encode($v))->all();
    }
}
