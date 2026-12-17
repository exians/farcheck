<?php

namespace App\Monitoring;

use App\Models\Monitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Incidents
{
    /** @param Collection<int, \stdClass> $rows */
    public function observe(Monitor $monitor, Collection $rows, CarbonImmutable $scheduled, CarbonImmutable $freshUntil): void
    {
        $failures = $monitor->failures;
        $changedAt = null;
        foreach ($rows as $row) {
            $id = $row->worker_id;
            $previous = $failures[$id] ?? null;
            if (in_array($row->status, ['ok', 'warning'], true)) {
                if ($previous && $previous['confirmed']) {
                    $changedAt = max($changedAt, $row->received_at);
                }
                unset($failures[$id]);
            } elseif ($previous && $previous['confirmed']) {
                $failures[$id]['missing'] = $row->status !== 'failed';
            } elseif ($row->status !== 'failed') {
                unset($failures[$id]);
            } else {
                $time = CarbonImmutable::parse($row->received_at)->timestamp;
                $consecutive = $previous && $scheduled->timestamp < $previous['until'];
                if ($consecutive) {
                    $changedAt = max($changedAt, $row->received_at);
                }
                $failures[$id] = [
                    'id' => $id, 'name' => $row->name,
                    'first' => $consecutive ? $previous['first'] : $time,
                    'confirmed' => $consecutive ? $time : null,
                    'missing' => false, 'until' => $freshUntil->timestamp,
                ];
            }
        }

        $monitor->failures = $failures;
        if ($changedAt !== null) {
            $this->record($monitor, $rows->count(), CarbonImmutable::parse($changedAt), 'recovered');
        }
    }

    public function reconfigure(Monitor $monitor, array $workers, ?string $stop): void
    {
        $monitor->failures = $stop ? [] : array_intersect_key($monitor->failures, array_flip($workers));
        $this->record($monitor, count($workers), CarbonImmutable::now(), $stop ?? 'assignments_changed');
    }

    private function record(Monitor $monitor, int $total, CarbonImmutable $time, string $reason): void
    {
        $affected = [];
        foreach ($monitor->failures as $point) {
            if ($point['confirmed']) {
                unset($point['until'], $point['missing']);
                $affected[] = $point;
            }
        }
        $open = DB::table('incidents')->where('monitor_id', $monitor->id)->whereNull('ended_at')->first();
        if (!$open && !$affected) {
            return;
        }
        $scope = count($affected) === $total ? 'full' : 'partial';
        $snapshot = ['scope' => $scope, 'affected' => json_encode($affected, JSON_THROW_ON_ERROR)];
        if (!$open) {
            $site = DB::table('sites')->where('id', $monitor->site_id)->firstOrFail();
            $reason = 'opened';
            $time = CarbonImmutable::createFromTimestampUTC(collect($affected)->min('confirmed'));
            $id = DB::table('incidents')->insertGetId($snapshot + [
                'project_id' => $site->project_id, 'site_id' => $site->id, 'site_name' => $site->name,
                'monitor_id' => $monitor->id, 'type' => $monitor->type,
                'started_at' => CarbonImmutable::createFromTimestampUTC(collect($affected)->min('first')),
                'confirmed_at' => $time,
            ]);
        } else {
            $id = $open->id;
            $incident = DB::table('incidents')->where('id', $id);
            if (!$affected) {
                if ($reason === 'assignments_changed') {
                    $reason = 'unassigned';
                }
                $incident->update(['ended_at' => $time, 'end_reason' => $reason]);
                $snapshot = ['scope' => 'closed', 'affected' => '[]'];
            } else {
                $before = json_decode($open->affected, true, flags: JSON_THROW_ON_ERROR);
                if ($scope === $open->scope && $before == $affected) {
                    return;
                }
                $removed = array_diff(array_column($before, 'id'), array_column($affected, 'id'));
                $reason = match (true) {
                    $reason === 'recovered' => 'coverage_changed',
                    (bool) $removed => 'unassigned',
                    default => $reason,
                };
                $incident->update($snapshot);
            }
        }
        DB::table('incident_transitions')->insert($snapshot + [
            'incident_id' => $id, 'occurred_at' => $time, 'reason' => $reason,
        ]);
    }
}
