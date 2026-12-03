<?php

namespace App\Console\Commands;

use App\Models\SyncProfile;
use App\Services\Sync\SyncEngine;
use Illuminate\Console\Command;

class RunSyncProfile extends Command
{
    protected $signature = 'sync:run {profile : Sync profile ID}';

    protected $description = 'Run one sync profile now and print its report';

    public function handle(SyncEngine $engine): int
    {
        $profile = SyncProfile::find($this->argument('profile'));

        if (! $profile) {
            $this->error('Profile not found.');

            return self::FAILURE;
        }

        $run = $engine->run($profile, 'command');

        $this->info("Run #{$run->id} {$run->status}.");
        foreach (($run->counts ?? []) as $action => $count) {
            if ($count > 0) {
                $this->line("  {$action}: {$count}");
            }
        }

        return $run->status === 'completed' ? self::SUCCESS : self::FAILURE;
    }
}
