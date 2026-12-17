<?php

namespace App\Workers;

use App\Models\Worker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkerAccess
{
    public function issue(?int $id, ?string $name): array
    {
        $url = DB::table('installations')->value('external_url');
        if (!$url) {
            throw ValidationException::withMessages(['worker' => 'Сначала задайте внешний HTTPS-адрес в настройках.']);
        }

        return DB::transaction(function () use ($id, $name, $url): array {
            $worker = $id === null ? new Worker() : $this->lockRemote($id);
            if ($worker->key_hash !== null) {
                throw ValidationException::withMessages(['worker' => 'Точка уже подключена. Сначала отзовите доступ.']);
            }
            if (!$worker->exists) {
                $worker->name = $name;
            }
            $code = bin2hex(random_bytes(16));
            $expires = CarbonImmutable::now()->addMinutes(10)->startOfSecond();
            $worker->pairing_hash = hash('sha256', $code);
            $worker->pairing_expires_at = $expires;
            $worker->save();

            return ['id' => $worker->id, 'url' => $url, 'code' => $code, 'expires_at' => $expires->timestamp];
        });
    }

    public function pair(string $code): string
    {
        return DB::transaction(function () use ($code): string {
            $worker = Worker::query()->where('is_local', false)->whereNull('key_hash')
                ->where('pairing_hash', hash('sha256', $code))->lockForUpdate()->first();
            abort_if(!$worker || CarbonImmutable::now()->gte(CarbonImmutable::parse($worker->pairing_expires_at)), 401);

            $key = bin2hex(random_bytes(32));
            $worker->key_hash = hash('sha256', $key);
            $worker->pairing_hash = $worker->pairing_expires_at = null;
            $worker->version = $worker->last_seen_at = null;
            $worker->save();

            return $key;
        });
    }

    public function revoke(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $worker = $this->lockRemote($id);
            $worker->key_hash = $worker->pairing_hash = $worker->pairing_expires_at = null;
            $worker->save();

            DB::table('runs')->where('worker_id', $id)->where('lease_until', '>', now())
                ->whereNotExists(fn($q) => $q->from('results')->whereColumn('results.run_id', 'runs.id'))
                ->update(['lease_id' => null, 'lease_until' => null]);
        });
    }

    private function lockRemote(int $id): Worker
    {
        return Worker::query()->where('is_local', false)->lockForUpdate()->findOrFail($id);
    }
}
