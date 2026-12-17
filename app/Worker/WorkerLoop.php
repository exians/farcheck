<?php

namespace App\Worker;

use App\Probe\Probe;
use Throwable;

final class WorkerLoop
{
    public function __construct(private readonly WorkerApi $api, private readonly Probe $probe = new Probe()) {}

    public function run(): never
    {
        while (true) {
            try {
                if (!$this->once()) {
                    sleep(1);
                }
            } catch (Throwable) {
                fwrite(STDERR, "Не удалось выполнить цикл проверки.\n");
                sleep(5);
            }
        }
    }

    public function once(): bool
    {
        $start = hrtime(true);
        [$code, $run] = $this->api->post();
        if ($code !== 200 || !$run || !is_int($run['id'] ?? null)
            || !is_string($run['lease'] ?? null) || !is_int($run['lease_seconds'] ?? null)
            || !is_string($run['url'] ?? null) || !is_string($run['type'] ?? null)
            || !is_int($run['timeout_seconds'] ?? null)) {
            return false;
        }

        $deadline = $start + $this->seconds($run['lease_seconds'], 70) * 1_000_000_000;
        if ($deadline <= hrtime(true)) {
            return false;
        }
        $payload = [
            'lease' => $run['lease'],
            'measurement' => $this->probe->measure($run['type'], $run['url'], $this->seconds($run['timeout_seconds'], 60)),
        ];

        // A lost acknowledgement must only replay the envelope, never the probe.
        $delay = 100;
        while (true) {
            $remaining = (int) (($deadline - hrtime(true)) / 1_000_000);
            if ($remaining < 1) {
                return false;
            }
            [$status] = $this->api->post($run['id'], $payload, min(5000, $remaining));
            if ($status > 0 && $status < 500 && !in_array($status, [408, 429], true)) {
                return $status === 204;
            }
            $remaining = (int) (($deadline - hrtime(true)) / 1_000_000);
            if ($remaining <= $delay) {
                return false;
            }
            usleep($delay * 1000);
            $delay = min(2000, $delay * 2);
        }
    }

    /** @psalm-taint-escape sleep */
    private function seconds(int $value, int $limit): int
    {
        return $value >= 1 && $value <= $limit ? $value : 0;
    }
}
