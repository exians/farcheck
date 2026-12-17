<?php

namespace App\Monitoring;

use App\Models\Monitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class FinishCycles
{
    public function __construct(private readonly Incidents $incidents = new Incidents()) {}

    public function recover(): void
    {
        $ready = DB::table('runs as r')->leftJoin('results as x', 'x.run_id', '=', 'r.id')
            ->whereRaw('r.pending')->groupBy('r.monitor_id', 'r.scheduled_at')
            ->havingRaw('max(r.deadline) <= ? OR count(x.run_id) = count(*)', [now()])
            ->orderBy('r.scheduled_at')->limit(100)->pluck('r.monitor_id');

        foreach ($ready->unique() as $id) {
            $this->finish($id);
        }
    }

    public function finish(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $monitor = Monitor::query()->lockForUpdate()->find($id);
            if ($monitor) {
                $this->drain($monitor);
            }
        }, 3);
    }

    // Вызывается под блокировкой монитора, в том числе перед сменой версии.
    public function drain(Monitor $monitor): void
    {
        $pending = DB::table('runs')->where('monitor_id', $monitor->id)
            ->where('revision', $monitor->revision)->whereRaw('pending');
        while ($scheduled = (clone $pending)->min('scheduled_at')) {
            $cycle = (clone $pending)->where('scheduled_at', $scheduled);
            $rows = (clone $cycle)->leftJoin('results as x', 'x.run_id', '=', 'runs.id')
                ->join('workers as w', 'w.id', '=', 'runs.worker_id')
                ->orderBy('worker_id')->get(['worker_id', 'w.name', 'deadline', 'x.status', 'x.received_at']);
            $deadline = CarbonImmutable::parse($rows->firstOrFail()->deadline);
            $incomplete = $rows->containsStrict('status', null);
            if ($incomplete && $deadline->isFuture()) {
                return;
            }

            $monitor->summary = self::summarize($rows->pluck('status')->all());
            $monitor->summary_at = $incomplete ? $deadline : CarbonImmutable::parse($rows->max('received_at'));
            $freshUntil = $deadline->addSeconds($monitor->interval_seconds);
            $monitor->fresh_until = $freshUntil;
            $this->incidents->observe($monitor, $rows, CarbonImmutable::parse($scheduled), $freshUntil);
            $monitor->save();
            $cycle->update(['pending' => false]);
        }
    }

    public static function summarize(array $statuses): string
    {
        if (!$statuses) {
            return 'unknown';
        }
        $failed = count(array_keys($statuses, 'failed', true));
        $warning = in_array('warning', $statuses, true);
        $success = $warning || in_array('ok', $statuses, true);

        return match (true) {
            $failed === count($statuses) => 'down',
            $failed && $success => 'partial',
            in_array(null, $statuses, true), in_array('missing', $statuses, true) => 'insufficient',
            $warning => 'warning',
            default => 'up',
        };
    }
}
