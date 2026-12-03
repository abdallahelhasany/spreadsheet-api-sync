<?php

namespace App\Services\Sheets;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Sheets source behind the same SheetAdapter interface.
 *
 * Config keys (SyncProfile::sheet_config):
 *   spreadsheet_id  - the sheet's ID from its URL
 *   sheet_name      - tab name, e.g. "Products"
 *   access_token    - OAuth access token with the spreadsheets scope
 *
 * Setup is documented in README.md. The app never ships with credentials;
 * this adapter is selected by setting the profile's sheet_driver to "google".
 * Row numbers map to real sheet rows: row 1 is the header, data starts at 2.
 */
class GoogleSheetsAdapter implements SheetAdapter
{
    private string $base = 'https://sheets.googleapis.com/v4/spreadsheets';

    /** @var array<int, string>|null */
    private ?array $header = null;

    /** @var array<int, array<string, string>>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly string $spreadsheetId,
        private readonly string $sheetName,
        private readonly string $accessToken,
    ) {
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

        $range = $this->a1("A{$rowNumber}:".$this->columnLetter(count($this->header)).$rowNumber);
        $line = [];
        foreach ($this->header as $column) {
            $line[] = array_key_exists($column, $values) ? (string) $values[$column] : ($this->rows[$rowNumber][$column] ?? '');
        }

        $this->request('put', "/values/{$range}", ['valueInputOption' => 'RAW'], [
            'range' => $range,
            'majorDimension' => 'ROWS',
            'values' => [$line],
        ]);

        $this->rows[$rowNumber] = array_merge($this->rows[$rowNumber] ?? [], array_map('strval', $values));
    }

    public function addRow(array $values): int
    {
        $this->load();

        $line = [];
        foreach ($this->header as $column) {
            $line[] = (string) ($values[$column] ?? '');
        }

        $range = $this->a1('A1');
        $this->request('post', "/values/{$range}:append", ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS'], [
            'majorDimension' => 'ROWS',
            'values' => [$line],
        ]);

        $rowNumber = $this->rows === [] ? 2 : max(array_keys($this->rows)) + 1;
        $this->rows[$rowNumber] = array_combine($this->header, $line);

        return $rowNumber;
    }

    public function removeRow(int $rowNumber): void
    {
        $this->load();

        $sheetId = $this->resolveSheetId();
        $this->request('post', ':batchUpdate', [], [
            'requests' => [[
                'deleteDimension' => [
                    'range' => [
                        'sheetId' => $sheetId,
                        'dimension' => 'ROWS',
                        'startIndex' => $rowNumber - 1,
                        'endIndex' => $rowNumber,
                    ],
                ],
            ]],
        ]);

        // Row numbers below the removed row shift up by one.
        $rebuilt = [];
        foreach ($this->rows as $number => $row) {
            if ($number === $rowNumber) {
                continue;
            }
            $rebuilt[$number > $rowNumber ? $number - 1 : $number] = $row;
        }
        $this->rows = $rebuilt;
    }

    public function flush(): void
    {
        // Every operation writes immediately through the API.
    }

    private function load(): void
    {
        if ($this->header !== null) {
            return;
        }

        $response = $this->request('get', '/values/'.$this->a1('A1:ZZ100000'));
        $values = $response['values'] ?? [];

        if ($values === []) {
            throw new RuntimeException('The Google Sheet has no header row.');
        }

        $this->header = array_map(fn ($c) => trim((string) $c), $values[0]);
        $this->rows = [];

        foreach (array_slice($values, 1) as $index => $cells) {
            $row = [];
            foreach ($this->header as $i => $column) {
                $row[$column] = trim((string) ($cells[$i] ?? ''));
            }
            if (implode('', $row) === '') {
                continue;
            }
            $this->rows[$index + 2] = $row;
        }
    }

    private function resolveSheetId(): int
    {
        $response = $this->request('get', '', ['fields' => 'sheets.properties']);
        foreach ($response['sheets'] ?? [] as $sheet) {
            if (($sheet['properties']['title'] ?? null) === $this->sheetName) {
                return (int) $sheet['properties']['sheetId'];
            }
        }

        throw new RuntimeException("Tab [{$this->sheetName}] not found in spreadsheet {$this->spreadsheetId}.");
    }

    private function a1(string $range): string
    {
        return rawurlencode("'{$this->sheetName}'!{$range}");
    }

    private function columnLetter(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $number--;
            $letters = chr(65 + ($number % 26)).$letters;
            $number = intdiv($number, 26);
        }

        return $letters;
    }

    private function request(string $method, string $path, array $query = [], array $body = []): array
    {
        $response = Http::withToken($this->accessToken)
            ->timeout(30)
            ->send(strtoupper($method), $this->base.'/'.$this->spreadsheetId.$path, [
                'query' => $query,
                'json' => $body === [] ? null : $body,
            ]);

        if ($response->failed()) {
            throw new RuntimeException("Google Sheets API error {$response->status()}: ".$response->body());
        }

        return $response->json() ?? [];
    }
}
