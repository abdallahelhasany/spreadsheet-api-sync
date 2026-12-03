<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sync:run-due')->everyMinute()->withoutOverlapping();
