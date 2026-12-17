<?php

namespace App\Monitoring;

use App\Jobs\CompleteCycles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RunExchange
{
    private function assigned(int $worker): Builder
    {
        return DB::table('runs as r')
            ->join('monitors as m', 'm.id', '=', 'r.monitor_id')
            ->join('sites as s', 's.id', '=', 'm.site_id')
            ->join('site_worker as sw', fn($join) => $join->on('sw.site_id', '=', 's.id')->on('sw.worker_id', '=', 'r.worker_id'))
            ->where('r.worker_id', $worker)->whereColumn('r.revision', 'm.revision')
            ->where('m.enabled', true)->where('s.paused', false);
    }

    private function lockWorker(string $hash): int
    {
        // Recheck the credential under the same lock as revocation and parallel claims.
        $id = DB::table('workers')->where('key_hash', $hash)->lockForUpdate()->value('id');
        abort_if($id === null, 401);

        return $id;
    }

    public function claim(string $hash, ?string $version = null): ?array
    {
        return DB::transaction(function () use ($hash, $version): ?array {
            $worker = $this->lockWorker($hash);
            $now = CarbonImmutable::now();
            DB::table('workers')->where('id', $worker)
                ->where(fn($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<=', $now->subSeconds(10)))
                ->update(['last_seen_at' => $now, 'version' => $version]);

            $pending = $this->assigned($worker)
                ->where('r.deadline', '>', $now)
                ->whereNotExists(fn($q) => $q->from('results')->whereColumn('results.run_id', 'r.id'));
            if ((clone $pending)->where('r.lease_until', '>', $now)->exists()) {
                return null;
            }
            $run = $pending
                ->orderBy('r.deadline')->orderBy('r.id')
                ->lock('FOR UPDATE OF r, m SKIP LOCKED')
                ->first(['r.id', 'r.deadline', 'm.type', 'm.timeout_seconds', 's.url']);
            if (!$run) {
                return null;
            }

            $lease = (string) Str::uuid();
            $until = $now->addSeconds($run->timeout_seconds + 10)->min(CarbonImmutable::parse($run->deadline));
            DB::table('runs')->where('id', $run->id)->update(['lease_id' => $lease, 'lease_until' => $until]);

            return [
                'id' => $run->id,
                'lease' => $lease,
                'lease_seconds' => $until->timestamp - $now->timestamp,
                'type' => $run->type,
                'url' => $run->url,
                'timeout_seconds' => $run->timeout_seconds,
            ];
        });
    }

    public function receive(string $hash, int $id, string $lease, array $data): void
    {
        DB::transaction(function () use ($hash, $id, $lease, $data): void {
            $worker = $this->lockWorker($hash);
            $run = $this->assigned($worker)->where('r.id', $id)
                ->lock('FOR UPDATE OF m, r')->first(['r.monitor_id', 'r.lease_id', 'r.lease_until', 'm.type']);
            abort_if(!$run, 404);
            abort_if($run->lease_id !== $lease, 409);
            $values = Measurement::normalize($run->type, $data);

            $previous = DB::table('results')->where('run_id', $id)->first(array_keys($values));
            if ($previous) {
                abort_if((array) $previous !== $values, 409);

                return;
            }

            $now = CarbonImmutable::now();
            abort_if($now->gte(CarbonImmutable::parse($run->lease_until)), 409);
            DB::table('results')->insert($values + [
                'run_id' => $id,
                'received_at' => $now,
                'status' => Measurement::status($values, $now->timestamp),
            ]);
            CompleteCycles::dispatch($run->monitor_id)->afterCommit();
        }, 3);
    }
}
