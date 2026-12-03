<?php

namespace App\Services\Sheets;

use RuntimeException;

/**
 * Local CSV file as the sheet source: runs offline, no Google credentials needed.
 * Writes are buffered in memory and flushed atomically (temp file + rename).
 */
class CsvSheetAdapter implements SheetAdapter
{
    /** @var array<int, string> */
    private array $header = [];

    /** @var array<int, array<string, string>> row number => column => value */
    private array $rows = [];

    private bool $loaded = false;

    private bool $dirty = false;

    public function __construct(private readonly string $path)
    {
    }

    public function header(): array
    {
        $this->load();

        return $this->header;
    }

    public function rows(): array
    {
        $this->load();

        return $this->rows;
    }

    public function putRow(int $rowNumber, array $values): void
    {
        $this->load();

        if (! isset($this->rows[$rowNumber])) {
            throw new RuntimeException("Row {$rowNumber} does not exist in the sheet.");
        }

        foreach ($values as $column => $value) {
            if (! in_array($column, $this->header, true)) {
                throw new RuntimeException("Column [{$column}] does not exist in the sheet.");
            }
            $this->rows[$rowNumber][$column] = $this->normalise($value);
        }

        $this->dirty = true;
    }

    public function addRow(array $values): int
    {
        $this->load();

        $row = [];
        foreach ($this->header as $column) {
            $row[$column] = $this->normalise($values[$column] ?? '');
        }

        $rowNumber = $this->rows === [] ? 2 : max(array_keys($this->rows)) + 1;
        $this->rows[$rowNumber] = $row;
        $this->dirty = true;

        return $rowNumber;
    }

    public function removeRow(int $rowNumber): void
    {
        $this->load();
        unset($this->rows[$rowNumber]);
        $this->dirty = true;
    }

    public function flush(): void
    {
        if (! $this->dirty) {
            return;
        }

        $tmp = $this->path.'.tmp';
        $handle = fopen($tmp, 'w');

        if ($handle === false) {
            throw new RuntimeException("Cannot open [{$tmp}] for writing.");
        }

        fputcsv($handle, $this->header);
        foreach ($this->rows as $row) {
            $line = [];
            foreach ($this->header as $column) {
                $line[] = $row[$column] ?? '';
            }
            fputcsv($handle, $line);
        }
        fclose($handle);

        rename($tmp, $this->path);
        $this->dirty = false;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        if (! is_file($this->path)) {
            throw new RuntimeException("Sheet file [{$this->path}] does not exist.");
        }

        $handle = fopen($this->path, 'r');
        if ($handle === false) {
            throw new RuntimeException("Cannot open sheet file [{$this->path}].");
        }

        $header = fgetcsv($handle);
        if ($header === false || $header === [null]) {
            fclose($handle);
            throw new RuntimeException("Sheet file [{$this->path}] has no header row.");
        }

        $this->header = array_map(fn ($c) => trim((string) $c), $header);

        $rowNumber = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $rowNumber++;
            if ($cells === [null] || $cells === false) {
                continue;
            }
            $row = [];
            foreach ($this->header as $index => $column) {
                $row[$column] = $this->normalise($cells[$index] ?? '');
            }
            // Skip fully blank lines but keep real row numbering.
            if (implode('', $row) === '') {
                continue;
            }
            $this->rows[$rowNumber] = $row;
        }

        fclose($handle);
        $this->loaded = true;
    }

    private function normalise(mixed $value): string
    {
        return trim((string) $value);
    }
}
