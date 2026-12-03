<?php

namespace Tests\Feature;

use App\Models\SyncProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduledSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $csvPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->csvPath = storage_path('app/sched-'.Str::random(6).'.csv');
        file_put_contents($this->csvPath, "sku,name\nA-1,Mouse\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->csvPath);
        parent::tearDown();
    }

    private function profile(?int $interval, ?\DateTimeInterface $lastRun): SyncProfile
    {
        return SyncProfile::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Sched',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $this->csvPath],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name'],
            'required_fields' => [],
            'schedule_interval_minutes' => $interval,
            'last_run_at' => $lastRun,
            'api_token' => Str::random(48),
        ]);
    }

    public function test_only_due_profiles_run(): void
    {
        $manual = $this->profile(null, null);
        $dueNeverRan = $this->profile(30, null);
        $dueElapsed = $this->profile(30, now()->subMinutes(45));
        $notDue = $this->profile(30, now()->subMinutes(10));

        $this->artisan('sync:run-due')->assertSuccessful();

        $this->assertEquals(0, $manual->runs()->count(), 'manual-only profile untouched');
        $this->assertEquals(1, $dueNeverRan->runs()->count());
        $this->assertEquals(1, $dueElapsed->runs()->count());
        $this->assertEquals(0, $notDue->runs()->count(), 'inside the interval: not due yet');

        $this->assertEquals('scheduled', $dueNeverRan->runs()->first()->trigger);
    }

    public function test_sync_run_command_runs_one_profile(): void
    {
        $profile = $this->profile(null, null);

        $this->artisan('sync:run', ['profile' => $profile->id])
            ->expectsOutputToContain('created_api: 1')
            ->assertSuccessful();

        $this->assertEquals('command', $profile->runs()->first()->trigger);
    }
}
