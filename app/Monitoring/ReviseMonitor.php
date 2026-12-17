<?php

namespace App\Monitoring;

use App\Models\Monitor;
use Illuminate\Support\Facades\DB;

final class ReviseMonitor
{
    // Проект и монитор уже заблокированы. Сначала учитываем все готовые ответы старой версии.
    public function apply(Monitor $monitor, array $workers, ?string $stop = null): void
    {
        (new FinishCycles())->drain($monitor);
        (new Incidents())->reconfigure($monitor, $workers, $stop);
        $pending = DB::table('runs')->where('monitor_id', $monitor->id)->whereRaw('pending');
        (clone $pending)->whereNotExists(fn($q) => $q->from('results')->whereColumn('run_id', 'runs.id'))->delete();
        $pending->update(['pending' => false]);
        $monitor->history_revision = $stop ? null : ($monitor->history_revision ?? $monitor->revision);
        ++$monitor->revision;
        $monitor->summary = $monitor->summary_at = $monitor->fresh_until = $monitor->next_run_at = null;
        $monitor->save();
    }
}
