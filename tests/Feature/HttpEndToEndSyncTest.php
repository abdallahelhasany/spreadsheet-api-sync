<?php

namespace Tests\Feature;

use App\Models\SyncProfile;
use App\Models\User;
use App\Services\Sync\SyncEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The HTTP adapter against the app's own sandbox API: real HTTP verbs through
 * Laravel's HTTP layer (faked at the transport, routed through the real
 * sandbox controllers by pointing the adapter at the app itself).
 */
class HttpEndToEndSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_over_the_http_adapter_against_the_sandbox(): void
    {
        $csv = storage_path('app/e2e-'.Str::random(6).'.csv');
        file_put_contents($csv, "sku,name,price\nA-1,Mouse,240\nA-2,Hub,980\n");

        // The store behind the sandbox API.
        $store = SyncProfile::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Store',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $csv],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name', 'price' => 'price'],
            'required_fields' => [],
            'api_token' => Str::random(48),
        ]);

        // A second profile whose API side is the first profile's store, over HTTP.
        $httpProfile = SyncProfile::create([
            'user_id' => $store->user_id,
            'name' => 'HTTP sync',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $csv],
            'api_driver' => 'http',
            'api_config' => [
                'base_url' => config('app.url'),
                'path' => '/api/sandbox/'.$store->api_token.'/records',
                'key_field' => 'sku',
                'token' => null,
            ],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name', 'price' => 'price'],
            'required_fields' => [],
            'api_token' => Str::random(48),
        ]);

        // Route the adapter's HTTP calls back into this app: the fake answers
        // each request by dispatching it through the real sandbox controllers.
        \Illuminate\Support\Facades\Http::fake([
            config('app.url').'/api/sandbox/*' => function ($request) {
                $response = $this->call(
                    $request->method(),
                    str_replace(config('app.url'), '', $request->url()),
                    $request->data() ?? [],
                );

                return \Illuminate\Support\Facades\Http::response($response->getContent(), $response->getStatusCode());
            },
        ]);

        $run = app(SyncEngine::class)->run($httpProfile, 'manual');

        $this->assertEquals('completed', $run->status);
        $this->assertEquals(2, $run->countFor('created_api'));
        $this->assertEquals(2, $store->fakeApiRecords()->count());

        // Edit through the sandbox, then re-sync: the sheet should get the edit.
        $this->putJson('/api/sandbox/'.$store->api_token.'/records/A-1', ['sku' => 'A-1', 'name' => 'Mouse Pro', 'price' => '240'])
            ->assertOk();

        $run2 = app(SyncEngine::class)->run($httpProfile, 'manual');
        $this->assertEquals(1, $run2->countFor('updated_sheet'));

        $rows = array_map('str_getcsv', file($csv));
        $this->assertEquals('Mouse Pro', $rows[1][1]);

        @unlink($csv);
    }
}
