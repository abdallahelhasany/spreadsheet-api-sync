<?php

namespace App\Console\Commands;

use App\Models\SyncProfile;
use App\Services\Sync\SyncEngine;
use Illuminate\Console\Command;
use Throwable;

class RunDueSyncProfiles extends Command
{
    protected $signature = 'sync:run-due';

    protected $description = 'Run every sync profile whose schedule interval has elapsed';

    public function handle(SyncEngine $engine): int
    {
        $due = SyncProfile::query()
            ->whereNotNull('schedule_interval_minutes')
            ->get()
            ->filter(fn (SyncProfile $profile) => $profile->isDueForScheduledRun());

        foreach ($due as $profile) {
            try {
                $engine->run($profile, 'scheduled');
                $this->info("Ran profile #{$profile->id} ({$profile->name}).");
            } catch (Throwable $e) {
                $this->error("Profile #{$profile->id} failed: {$e->getMessage()}");
            }
        }

        if ($due->isEmpty()) {
            $this->line('No profiles due.');
        }

        return self::SUCCESS;
    }
}
