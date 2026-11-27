<?php

use App\Models\DemandPool;
use App\Services\DemandPools;
use App\Support\SimulatedCommerce;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pools:expire', function (DemandPools $service) {
    DemandPool::query()->whereIn('status', ['open', 'paused', 'locked'])
        ->where('deadline', '<=', now())->eachById(fn (DemandPool $pool) => $service->expire($pool));
})->purpose('Release expired demand pool contributions and reservations');

Schedule::command('pools:expire')->everyMinute()->when(fn () => SimulatedCommerce::enabled())->withoutOverlapping();

Schedule::call(fn () => Cache::put('operations.scheduler-heartbeat', now()->timestamp, now()->addMinutes(10)))
    ->name('operations.scheduler-heartbeat')->everyMinute();

Artisan::command('operations:check', function () {
    $problems = [];
    if ((int) Cache::get('operations.scheduler-heartbeat', 0) < now()->subMinutes(3)->timestamp) {
        $problems[] = 'Scheduler heartbeat is missing or more than three minutes old.';
    }

    if (config('queue.default') === 'database') {
        $queue = config('queue.connections.database');
        $staleJobs = DB::connection($queue['connection'])->table($queue['table'])
            ->where(fn ($query) => $query
                ->where(fn ($waiting) => $waiting->whereNull('reserved_at')->where('available_at', '<=', now()->subMinutes(5)->timestamp))
                ->orWhere('reserved_at', '<=', now()->subMinutes(5)->timestamp))->count();
        if ($staleJobs > 0) {
            $problems[] = "$staleJobs queue job(s) have waited or run for more than five minutes.";
        }
        $failed = config('queue.failed');
        $failedJobs = DB::connection($failed['database'])->table($failed['table'])->count();
        if ($failedJobs > 0) {
            $problems[] = "$failedJobs failed job(s) require review.";
        }
    }

    foreach ($problems as $problem) {
        $this->error($problem);
    }

    if ($problems === []) {
        $this->info('Scheduler and configured queue checks passed.');
    }

    return $problems === [] ? 0 : 1;
})->purpose('Report stale scheduler or database queue activity');
