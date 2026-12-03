<?php

namespace Database\Seeders;

use App\Models\SyncProfile;
use App\Models\User;
use App\Services\Sync\SyncEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@sync.test',
            'password' => 'password',
            'role' => 'admin',
        ]);

        User::factory()->create([
            'name' => 'Mariam',
            'email' => 'member@sync.test',
            'password' => 'password',
            'role' => 'member',
        ]);

        $dir = storage_path('app/sheets');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // ---- Demo 1: product catalogue, CSV <-> fake API -------------------
        $csv = $dir.'/demo-products.csv';
        file_put_contents($csv, implode("\n", [
            'sku,name,price,stock,category',
            'SKU-1001,Wireless Mouse,240,35,Accessories',
            'SKU-1002,Mechanical Keyboard,1150,12,Accessories',
            'SKU-1003,USB-C Hub 7-in-1,980,20,Connectivity',
            'SKU-1004,Laptop Stand Aluminium,620,18,Ergonomics',
            'SKU-1005,Webcam 1080p,1450,7,Video',
            'SKU-1006,Noise-Cancel Headphones,3900,5,Audio',
            'SKU-1007,Monitor Light Bar,1750,9,Lighting',
            'SKU-1008,Cable Organiser Set,180,60,Accessories',
        ])."\n");

        $profile = SyncProfile::create([
            'user_id' => $admin->id,
            'name' => 'Product catalogue',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $csv],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => [
                'sku' => 'sku',
                'name' => 'name',
                'price' => 'price',
                'stock' => 'stock',
                'category' => 'category',
            ],
            'required_fields' => ['name', 'price'],
            'schedule_interval_minutes' => null,
            'api_token' => Str::random(48),
        ]);

        // Establish the baseline through the real engine: the fake API gets the
        // sheet's rows and both sides end up tracked and in step.
        app(SyncEngine::class)->run($profile, 'command');

        // ---- Demo 2: the same store over real HTTP against the sandbox -----
        $httpProfile = SyncProfile::create([
            'user_id' => $admin->id,
            'name' => 'Products over HTTP (sandbox)',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $dir.'/demo-products-http.csv'],
            'api_driver' => 'http',
            'api_config' => [
                'base_url' => env('APP_URL', 'http://localhost:8000'),
                'path' => '/api/sandbox/'.$profile->api_token.'/records',
                'key_field' => 'sku',
                'token' => null,
            ],
            'key_column' => 'sku',
            'column_mapping' => $profile->column_mapping,
            'required_fields' => ['name', 'price'],
            'schedule_interval_minutes' => null,
            'api_token' => Str::random(48),
        ]);

        copy($csv, $dir.'/demo-products-http.csv');
    }
}
