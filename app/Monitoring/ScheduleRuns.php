<?php

namespace App\Monitoring;

use App\Models\Monitor;
use Illuminate\Support\Facades\DB;

final class ScheduleRuns
{
    public function __invoke(): void
    {
        DB::transaction(function (): void {
            $now = now()->toImmutable()->startOfSecond();
            $due = Monitor::query()->from('monitors as m')
                ->join('sites as s', 's.id', '=', 'm.site_id')
                ->where('m.enabled', true)->where('s.paused', false)
                ->whereExists(fn($q) => $q->from('site_worker')->whereColumn('site_worker.site_id', 's.id'))
                ->where(fn($query) => $query->whereNull('m.next_run_at')->orWhere('m.next_run_at', '<=', $now))
                ->orderByRaw('m.next_run_at ASC NULLS FIRST, m.id')
                ->limit(100)->lock('FOR UPDATE OF m SKIP LOCKED')->get(['m.*']);

            if ($due->isEmpty()) {
                return;
            }

            $points = DB::table('site_worker')->whereIn('site_id', $due->pluck('site_id'))
                ->get()->groupBy('site_id');
            $runs = [];
            foreach ($due as $monitor) {
                // Anchor the next cycle to the actual tick. Never replay missed intervals.
                $next = $now->addSeconds($monitor->interval_seconds);
                $deadline = $now->addSeconds($monitor->window());
                foreach ($points->get($monitor->site_id, []) as $point) {
                    $runs[] = [
                        'monitor_id' => $monitor->id,
                        'revision' => $monitor->revision,
                        'scheduled_at' => $now,
                        'deadline' => $deadline,
                        'pending' => true,
                        'worker_id' => $point->worker_id,
                    ];
                }
                DB::table('monitors')->where('id', $monitor->id)->update(['next_run_at' => $next]);
            }
            DB::table('runs')->insert($runs);
        });
    }
}
