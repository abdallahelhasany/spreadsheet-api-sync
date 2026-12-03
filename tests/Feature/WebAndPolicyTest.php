<?php

namespace Tests\Feature;

use App\Models\SyncConflict;
use App\Models\SyncProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebAndPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function profileFor(User $owner, array $overrides = []): SyncProfile
    {
        return SyncProfile::create(array_merge([
            'user_id' => $owner->id,
            'name' => 'Owner profile',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => storage_path('app/none.csv')],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name'],
            'required_fields' => [],
            'api_token' => Str::random(48),
        ], $overrides));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/profiles')->assertRedirect('/login');
    }

    public function test_a_user_can_log_in_and_see_the_dashboard(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk()->assertSee('Dashboard');
    }

    public function test_login_throttles_after_five_failures(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
    }

    public function test_a_stranger_cannot_view_or_run_anothers_profile(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $profile = $this->profileFor($owner);

        $this->actingAs($stranger)->get(route('profiles.show', $profile))->assertForbidden();
        $this->actingAs($stranger)->post(route('profiles.run', $profile))->assertForbidden();
        $this->actingAs($stranger)->get(route('profiles.edit', $profile))->assertForbidden();
        $this->actingAs($stranger)->delete(route('profiles.destroy', $profile))->assertForbidden();
    }

    public function test_an_admin_can_view_any_profile(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $profile = $this->profileFor($owner);

        $this->actingAs($admin)->get(route('profiles.show', $profile))->assertOk();
        $this->actingAs($admin)->get(route('profiles.index'))->assertOk()->assertSee('Owner profile');
    }

    public function test_a_member_sees_only_their_own_profiles(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->profileFor($owner);
        $this->profileFor($other, ['name' => 'Other profile']);

        $response = $this->actingAs($owner)->get(route('profiles.index'));
        $response->assertOk()->assertSee('Owner profile')->assertDontSee('Other profile');
    }

    public function test_creating_a_profile_validates_the_mapping(): void
    {
        $user = User::factory()->create();

        // Key column not among mapped columns.
        $this->actingAs($user)->post(route('profiles.store'), [
            'name' => 'Bad profile',
            'sheet_driver' => 'csv',
            'sheet_file' => UploadedFile::fake()->createWithContent('s.csv', "sku,name\nA-1,Mouse\n"),
            'api_driver' => 'fake',
            'key_column' => 'sku',
            'mapping' => [['column' => 'name', 'field' => 'name']],
        ])->assertSessionHasErrors('key_column');

        // Duplicate target field.
        $this->actingAs($user)->post(route('profiles.store'), [
            'name' => 'Bad profile',
            'sheet_driver' => 'csv',
            'sheet_file' => UploadedFile::fake()->createWithContent('s.csv', "sku,name\nA-1,Mouse\n"),
            'api_driver' => 'fake',
            'key_column' => 'sku',
            'mapping' => [
                ['column' => 'sku', 'field' => 'same'],
                ['column' => 'name', 'field' => 'same'],
            ],
        ])->assertSessionHasErrors(['mapping.1.field']);

        // Required field outside the mapping.
        $this->actingAs($user)->post(route('profiles.store'), [
            'name' => 'Bad profile',
            'sheet_driver' => 'csv',
            'sheet_file' => UploadedFile::fake()->createWithContent('s.csv', "sku,name\nA-1,Mouse\n"),
            'api_driver' => 'fake',
            'key_column' => 'sku',
            'mapping' => [['column' => 'sku', 'field' => 'sku'], ['column' => 'name', 'field' => 'name']],
            'required_fields' => ['price'],
        ])->assertSessionHasErrors('required_fields');
    }

    public function test_creating_a_valid_profile_stores_the_mapping_and_sheet(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('profiles.store'), [
            'name' => 'Products',
            'sheet_driver' => 'csv',
            'sheet_file' => UploadedFile::fake()->createWithContent('s.csv', "sku,name,price\nA-1,Mouse,240\n"),
            'api_driver' => 'fake',
            'key_column' => 'sku',
            'mapping' => [
                ['column' => 'sku', 'field' => 'sku'],
                ['column' => 'name', 'field' => 'name'],
                ['column' => 'price', 'field' => 'price'],
            ],
            'required_fields' => ['name'],
            'schedule_interval_minutes' => 30,
        ]);

        $profile = SyncProfile::sole();
        $response->assertRedirect(route('profiles.show', $profile));
        $this->assertEquals(['sku' => 'sku', 'name' => 'name', 'price' => 'price'], $profile->column_mapping);
        $this->assertEquals(['name'], $profile->required_fields);
        $this->assertFileExists($profile->sheet_config['path']);
    }

    public function test_running_a_profile_from_the_ui_creates_a_run(): void
    {
        $user = User::factory()->create();
        $csv = storage_path('app/ui-run-'.Str::random(4).'.csv');
        file_put_contents($csv, "sku,name\nA-1,Mouse\n");
        $profile = $this->profileFor($user, ['sheet_config' => ['path' => $csv]]);

        $this->actingAs($user)->post(route('profiles.run', $profile))
            ->assertRedirect();

        $this->assertEquals(1, $profile->runs()->count());
        $this->assertDatabaseHas('fake_api_records', ['sync_profile_id' => $profile->id, 'record_key' => 'A-1']);
        @unlink($csv);
    }

    public function test_a_stranger_cannot_resolve_a_conflict(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $profile = $this->profileFor($owner);
        $conflict = SyncConflict::create([
            'sync_profile_id' => $profile->id,
            'record_key' => 'A-1',
            'type' => 'edit_edit',
            'sheet_data' => ['sku' => 'A-1', 'name' => 'Sheet'],
            'api_data' => ['sku' => 'A-1', 'name' => 'Api'],
        ]);

        $this->actingAs($stranger)->get(route('conflicts.show', $conflict))->assertForbidden();
        $this->actingAs($stranger)->post(route('conflicts.resolve', $conflict), ['resolution' => 'sheet'])->assertForbidden();
    }


    public function test_the_owner_can_view_the_conflict_page(): void
    {
        $owner = User::factory()->create();
        $csv = storage_path('app/conf-'.Str::random(4).'.csv');
        file_put_contents($csv, "sku,name\nA-1,Mouse\n");
        $profile = $this->profileFor($owner, ['sheet_config' => ['path' => $csv]]);
        $run = $profile->runs()->create(['trigger' => 'manual', 'status' => 'completed', 'counts' => [], 'started_at' => now(), 'finished_at' => now()]);
        $conflict = SyncConflict::create([
            'sync_profile_id' => $profile->id,
            'sync_run_id' => $run->id,
            'record_key' => 'A-1',
            'row_number' => 2,
            'type' => 'edit_edit',
            'sheet_data' => ['sku' => 'A-1', 'name' => 'Sheet'],
            'api_data' => ['sku' => 'A-1', 'name' => 'Api'],
            'base_data' => ['sku' => 'A-1', 'name' => 'Mouse'],
        ]);

        $this->actingAs($owner)->get(route('conflicts.show', $conflict))
            ->assertOk()->assertSee('A-1')->assertSee('Edited on both sides');

        @unlink($csv);
    }

    public function test_a_themed_404_page_is_served(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/no-such-page');
        $response->assertNotFound()->assertSee('404')->assertSee('Abdallah Elhasany');
    }
}
