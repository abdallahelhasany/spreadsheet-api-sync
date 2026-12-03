<?php

namespace App\Services\Sheets;

/**
 * A spreadsheet source, addressed by 1-based row numbers (row 1 is the header).
 * Implementations must normalise every cell value to a trimmed string.
 */
interface SheetAdapter
{
    /** @return array<int, string> Column names in header order. */
    public function header(): array;

    /** @return array<int, array<string, string>> Data rows keyed by sheet row number (first data row = 2). */
    public function rows(): array;

    /** Overwrite an existing row's mapped columns. Unlisted columns are left untouched. */
    public function putRow(int $rowNumber, array $values): void;

    /** Append a row. Returns the new sheet row number. */
    public function addRow(array $values): int;

    public function removeRow(int $rowNumber): void;

    /** Persist buffered writes (no-op for adapters that write immediately). */
    public function flush(): void;
}
