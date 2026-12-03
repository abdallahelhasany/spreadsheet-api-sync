<?php

namespace App\Services\Sync;

use App\Models\SyncProfile;
use App\Services\Apis\ApiAdapter;
use App\Services\Apis\FakeApiAdapter;
use App\Services\Apis\HttpApiAdapter;
use App\Services\Sheets\CsvSheetAdapter;
use App\Services\Sheets\GoogleSheetsAdapter;
use App\Services\Sheets\SheetAdapter;
use InvalidArgumentException;

class AdapterFactory
{
    public function sheetFor(SyncProfile $profile): SheetAdapter
    {
        $config = $profile->sheet_config ?? [];

        return match ($profile->sheet_driver) {
            'csv' => new CsvSheetAdapter($config['path'] ?? throw new InvalidArgumentException('CSV sheet_config.path is missing.')),
            'google' => new GoogleSheetsAdapter(
                $config['spreadsheet_id'] ?? throw new InvalidArgumentException('Google sheet_config.spreadsheet_id is missing.'),
                $config['sheet_name'] ?? 'Sheet1',
                $config['access_token'] ?? throw new InvalidArgumentException('Google sheet_config.access_token is missing.'),
            ),
            default => throw new InvalidArgumentException("Unknown sheet driver [{$profile->sheet_driver}]."),
        };
    }

    public function apiFor(SyncProfile $profile): ApiAdapter
    {
        $config = $profile->api_config ?? [];

        return match ($profile->api_driver) {
            'fake' => new FakeApiAdapter($profile),
            'http' => new HttpApiAdapter(
                $config['base_url'] ?? throw new InvalidArgumentException('HTTP api_config.base_url is missing.'),
                $config['path'] ?? throw new InvalidArgumentException('HTTP api_config.path is missing.'),
                $config['key_field'] ?? $profile->keyField(),
                $config['token'] ?? null,
            ),
            default => throw new InvalidArgumentException("Unknown api driver [{$profile->api_driver}]."),
        };
    }
}
