<?php

namespace App\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Readings
{
    public function current(array $projects): Builder
    {
        return DB::table('monitors as m')->join('sites as s', 's.id', '=', 'm.site_id')
            ->leftJoin('incidents as i', fn($join) => $join->on('i.monitor_id', '=', 'm.id')->whereNull('i.ended_at'))
            ->whereIn('s.project_id', $projects)
            ->selectRaw('m.id, m.enabled, m.summary, m.summary_at, m.fresh_until, s.paused,
                exists(select 1 from site_worker where site_id = s.id) as assigned, i.id as incident');
    }

    public function status(object $row, CarbonImmutable $now): string
    {
        return match (true) {
            $row->paused, !$row->enabled => 'paused',
            !$row->assigned, !$row->fresh_until, $now->gte(CarbonImmutable::parse($row->fresh_until)) => 'unknown',
            default => $row->summary,
        };
    }

    public function summaries(int $project, ?int $site = null): Collection
    {
        $progress = DB::table('runs as r')->leftJoin('results as x', 'x.run_id', '=', 'r.id')
            ->whereColumn('r.monitor_id', 'm.id')->whereColumn('r.revision', 'm.revision')->whereRaw('r.pending')
            ->groupBy('r.scheduled_at')->orderByDesc('r.scheduled_at')->limit(1)
            ->selectRaw('count(*) as total, count(x.run_id) as received');
        $now = CarbonImmutable::now();

        $names = null;

        return $this->current([$project])
            ->leftJoinLateral($progress, 'p')
            ->when($site, fn($q) => $q->where('s.id', $site))
            ->addSelect(['m.failures', 'p.total', 'p.received', 'i.scope', 'i.started_at', 'i.confirmed_at'])
            ->get()->keyBy('id')->map(function ($row) use ($now, $project, &$names): array {
                $status = $this->status($row, $now);
                $affected = [];
                foreach (json_decode($row->failures, true, flags: JSON_THROW_ON_ERROR) as $point) {
                    if ($point['confirmed']) {
                        $names ??= DB::table('project_worker as pw')->join('workers as w', 'w.id', '=', 'pw.worker_id')
                            ->where('pw.project_id', $project)->pluck('w.name', 'w.id');
                        $affected[] = [
                            'name' => $names[$point['id']] ?? $point['name'],
                            'missing' => $status === 'unknown' || $point['missing'],
                        ];
                    }
                }

                return [
                    'status' => $status, 'assigned' => $row->assigned,
                    'time' => $row->summary_at ? CarbonImmutable::parse($row->summary_at)->timestamp : null,
                    'total' => $row->total, 'received' => $row->received,
                    'incident' => $row->incident ? [
                        'id' => $row->incident, 'scope' => $row->scope, 'affected' => $affected,
                        'started' => CarbonImmutable::parse($row->started_at)->timestamp,
                        'confirmed' => CarbonImmutable::parse($row->confirmed_at)->timestamp,
                    ] : null,
                ];
            });
    }

    public function latest(int $project): Collection
    {
        return $this->rows($project, null)->groupBy('site_id');
    }

    public function history(int $project, int $site): Collection
    {
        return $this->rows($project, $site);
    }

    private function rows(int $project, ?int $site): Collection
    {
        $runs = DB::table('runs')->whereColumn('monitor_id', 'm.id')
            ->whereColumn('worker_id', 'w.id')->whereColumn('revision', '<=', 'm.revision')
            ->when(
                $site === null,
                fn($q) => $q->whereColumn('revision', 'm.revision'),
                fn($q) => $q->whereRaw('revision >= coalesce(m.history_revision, m.revision)'),
            )
            ->orderByDesc('revision')->orderByDesc('scheduled_at')->limit($site === null ? 1 : 50);
        $query = DB::table('sites as s')
            ->join('monitors as m', 'm.site_id', '=', 's.id')
            ->join('site_worker as sw', 'sw.site_id', '=', 's.id')
            ->join('workers as w', 'w.id', '=', 'sw.worker_id')
            ->joinLateral($runs, 'r')
            ->leftJoin('results as x', 'x.run_id', '=', 'r.id')
            ->where('s.project_id', $project)
            ->where('m.enabled', true)->where('s.paused', false)
            ->orderByDesc('r.scheduled_at')->orderByDesc('r.id');
        if ($site !== null) {
            $query->where('s.id', $site);
        }

        $now = CarbonImmutable::now();

        return $query->get([
            's.id as site_id', 'r.id', 'w.id as worker_id', 'w.name as worker', 'm.type', 'r.scheduled_at', 'r.deadline', 'r.revision',
            'x.status', 'x.received_at', 'x.duration_ms', 'x.http_code', 'x.expires_at', 'x.error',
        ])->each(function ($row) use ($now): void {
            if (!$row->status) {
                $late = $now->gte(CarbonImmutable::parse($row->deadline));
                $row->status = $late ? 'missing' : 'pending';
                $row->error = $late ? 'no_result' : null;
            }
            $row->scheduled = CarbonImmutable::parse($row->scheduled_at)->timestamp;
            $row->time = CarbonImmutable::parse($row->received_at ?? $row->scheduled_at)->timestamp;
            $row->remaining_days = $row->expires_at
                ? (int) floor(($row->expires_at - $row->time) / 86400) : null;
            unset($row->scheduled_at, $row->deadline, $row->received_at);
        });
    }
}
