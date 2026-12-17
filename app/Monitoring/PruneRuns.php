<?php

namespace App\Monitoring;

use Illuminate\Support\Facades\DB;

final class PruneRuns
{
    public function __invoke(): void
    {
        $old = DB::table('runs')->where('scheduled_at', '<', now()->subDays(30))
            ->where('pending', false)->orderBy('scheduled_at')->limit(5000)->select('id');
        DB::table('runs')->whereIn('id', $old)->delete();
    }
}
