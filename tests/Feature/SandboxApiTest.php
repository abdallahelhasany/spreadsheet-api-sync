<?php

namespace Tests\Feature;

use App\Models\SyncProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SandboxApiTest extends TestCase
{
    use RefreshDatabase;

    private function profile(): SyncProfile
    {
        return SyncProfile::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Sandbox target',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => storage_path('app/none.csv')],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name'],
            'required_fields' => [],
            'api_token' => Str::random(48),
        ]);
    }

    public function test_full_crud_against_the_sandbox(): void
    {
        $profile = $this->profile();
        $base = "/api/sandbox/{$profile->api_token}/records";

        $this->postJson($base, ['sku' => 'A-1', 'name' => 'Mouse'])->assertCreated();
        $this->postJson($base, ['sku' => 'A-2', 'name' => 'Hub'])->assertCreated();

        $this->getJson($base)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("$base/A-1")->assertOk()->assertJsonPath('data.name', 'Mouse');

        $this->putJson("$base/A-1", ['sku' => 'A-1', 'name' => 'Mouse Pro'])
            ->assertOk()->assertJsonPath('data.name', 'Mouse Pro');

        $this->deleteJson("$base/A-2")->assertNoContent();
        $this->getJson($base)->assertJsonCount(1, 'data');
    }

    public function test_an_unknown_token_is_a_404(): void
    {
        $this->getJson('/api/sandbox/nope/records')->assertNotFound();
    }

    public function test_missing_key_field_is_rejected(): void
    {
        $profile = $this->profile();

        $this->postJson("/api/sandbox/{$profile->api_token}/records", ['name' => 'No key'])
            ->assertStatus(422);
    }

    public function test_the_key_field_cannot_change_via_update(): void
    {
        $profile = $this->profile();
        $base = "/api/sandbox/{$profile->api_token}/records";
        $this->postJson($base, ['sku' => 'A-1', 'name' => 'Mouse']);

        $this->putJson("$base/A-1", ['sku' => 'A-2', 'name' => 'Mouse'])->assertStatus(422);
    }
}
