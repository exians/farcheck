<?php

namespace App\Monitoring;

use App\Models\Worker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Dashboard
{
    public function __construct(private readonly Readings $readings) {}

    public function overview(array $projects, int $hours): array
    {
        $now = CarbonImmutable::now();
        $sites = $this->sites($projects, $now);

        return [
            'updated' => $now->timestamp,
            'sites' => $sites,
            'counts' => [
                'all' => $sites->count(),
                'up' => $sites->where('http', 'up')->count(),
                'failed' => $sites->whereIn('http', ['down', 'partial'])->count(),
                'incidents' => $sites->sum(fn(array $site) => count($site['incidents'])),
            ],
            'workers' => $this->workers($projects, $now),
            'hours' => $hours,
            'response' => $this->responseTimes($projects, $now, $hours),
        ];
    }

    private function sites(array $projects, CarbonImmutable $now): Collection
    {
        $rows = $this->readings->current($projects)
            ->addSelect(['s.id as site_id', 's.name', 's.project_id', 'm.type'])
            ->orderBy('s.name')->orderBy('s.id')->orderBy('m.type')->get();

        return $rows->groupBy('site_id')->map(function (Collection $rules) use ($now): array {
            $http = $rules->firstWhere('type', 'http');
            $tls = $rules->firstWhere('type', 'tls');
            $site = $rules->firstOrFail();

            return [
                'id' => $site->site_id,
                'name' => $site->name,
                'project_id' => $site->project_id,
                'http' => $http ? $this->readings->status($http, $now) : 'unknown',
                'time' => $http?->summary_at ? CarbonImmutable::parse($http->summary_at)->timestamp : null,
                'tls' => $tls ? ($tls->enabled ? $this->readings->status($tls, $now) : 'disabled') : null,
                'incidents' => $rules->whereNotNull('incident')->pluck('type')->all(),
            ];
        })->values();
    }

    private function workers(array $projects, CarbonImmutable $now): Collection
    {
        $assigned = DB::table('site_worker as sw')->join('sites as s', 's.id', '=', 'sw.site_id')
            ->whereIn('s.project_id', $projects)->select('sw.worker_id');

        return Worker::query()->whereIn('id', $assigned)->orderBy('name')->get()
            ->map(fn(Worker $worker) => [
                'id' => $worker->id, 'name' => $worker->name, 'status' => $worker->connectionStatus($now),
                'lastSeen' => $worker->last_seen_at ? CarbonImmutable::parse($worker->last_seen_at)->timestamp : null,
            ]);
    }

    private function responseTimes(array $projects, CarbonImmutable $now, int $hours): array
    {
        // 60 равных интервалов. Таймаут и потеря связи не дают времени HTTP-ответа.
        $start = $now->subHours($hours);
        $rows = DB::table('sites as s')->join('monitors as m', 'm.site_id', '=', 's.id')
            ->join('runs as r', 'r.monitor_id', '=', 'm.id')
            ->join('results as x', 'x.run_id', '=', 'r.id')
            ->whereIn('s.project_id', $projects)->where('s.paused', false)
            ->where('m.type', 'http')->where('m.enabled', true)->whereNotNull('x.http_code')
            ->whereRaw('r.revision between coalesce(m.history_revision, m.revision) and m.revision')
            ->where('r.scheduled_at', '>', $start)->where('r.scheduled_at', '<=', $now)
            ->selectRaw('ceil((extract(epoch from r.scheduled_at) - ?) / ?)::int - 1 as bucket,
                round(avg(x.duration_ms))::int as ms', [$start->timestamp, $hours * 60])
            ->groupBy('bucket')->pluck('ms', 'bucket');

        return array_replace(array_fill(0, 60, null), $rows->all());
    }
}
