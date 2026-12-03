<?php

namespace App\Services\Apis;

/**
 * The API side of a sync. Records are associative arrays of api field => string
 * value, keyed by the profile's key field.
 */
interface ApiAdapter
{
    /** @return array<string, array<string, string>> All records, keyed by record key. */
    public function all(): array;

    public function create(array $record): void;

    public function update(string $key, array $record): void;

    public function delete(string $key): void;
}
