<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

final class RecordHeartbeat implements ShouldQueue
{
    use Queueable;

    public const string KEY = 'system:scheduler-heartbeat';
    public const int TTL = 150;

    public function __construct(public readonly int $scheduledAt) {}

    public function handle(): void
    {
        // A delayed job must not make a stopped scheduler look healthy.
        $remaining = $this->scheduledAt + self::TTL - time();

        if ($remaining > 0) {
            Cache::put(self::KEY, true, $remaining);
        }
    }
}
