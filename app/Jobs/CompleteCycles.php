<?php

namespace App\Jobs;

use App\Monitoring\FinishCycles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CompleteCycles implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $monitorId) {}

    public function handle(FinishCycles $cycles): void
    {
        $cycles->finish($this->monitorId);
    }
}
