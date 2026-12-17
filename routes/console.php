<?php

use App\Jobs\RecordHeartbeat;
use App\Monitoring\FinishCycles;
use App\Monitoring\PruneRuns;
use App\Monitoring\ScheduleRuns;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new RecordHeartbeat(time()))->everyMinute();
Schedule::call(new ScheduleRuns())->name('schedule-runs')->everySecond();
Schedule::call(fn() => (new FinishCycles())->recover())->name('recover-cycles')->everyFiveSeconds();
Schedule::call(new PruneRuns())->name('prune-runs')->everyMinute();
