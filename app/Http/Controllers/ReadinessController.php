<?php

namespace App\Http\Controllers;

use App\Installation\Installation;
use App\Jobs\RecordHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class ReadinessController
{
    public function __invoke(): Response
    {
        try {
            $installed = Installation::installed();
            $database = true;
        } catch (Throwable $error) {
            report($error);
            $database = false;
            $installed = false;
        }

        if ($database && $installed) {
            Gate::authorize('admin');
        }

        try {
            $heartbeat = Cache::has(RecordHeartbeat::KEY);
            $redis = true;
        } catch (Throwable $error) {
            report($error);
            $redis = false;
            $heartbeat = false;
        }

        return Inertia::render('Readiness', [
            'database' => $database,
            'redis' => $redis,
            'heartbeat' => $heartbeat,
        ]);
    }
}
