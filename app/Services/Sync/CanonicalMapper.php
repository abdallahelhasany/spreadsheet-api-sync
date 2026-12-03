<?php

namespace App\Services\Sync;

use App\Models\SyncProfile;

/**
 * Translates between sheet-column space and canonical api-field space
 * using the profile's column mapping.
 */
class CanonicalMapper
{
    public function __construct(private readonly SyncProfile $profile)
    {
    }

    /** Sheet row (column => value) to canonical (api field => value). */
    public function toCanonical(array $sheetRow): array
    {
        $canonical = [];
        foreach ($this->profile->column_mapping as $column => $field) {
            $canonical[$field] = trim((string) ($sheetRow[$column] ?? ''));
        }

        return $canonical;
    }

    /** Canonical record back to sheet-column space. */
    public function toSheet(array $canonical): array
    {
        $row = [];
        foreach ($this->profile->column_mapping as $column => $field) {
            $row[$column] = trim((string) ($canonical[$field] ?? ''));
        }

        return $row;
    }

    /** @return array<int, string> Validation problems with the row; empty = valid. */
    public function problems(array $canonical): array
    {
        $problems = [];

        $keyField = $this->profile->keyField();
        if (($canonical[$keyField] ?? '') === '') {
            $problems[] = "key field [{$keyField}] is empty";
        }

        foreach ($this->profile->required_fields ?? [] as $field) {
            if (($canonical[$field] ?? '') === '') {
                $problems[] = "required field [{$field}] is empty";
            }
        }

        return $problems;
    }
}
