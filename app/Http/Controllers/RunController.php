<?php

namespace App\Http\Controllers;

use App\Monitoring\Measurement;
use App\Monitoring\RunExchange;
use App\Workers\WorkerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

final class RunController
{
    public function pair(Request $request, WorkerAccess $access): JsonResponse
    {
        abort_unless(config('farcheck.proxy'), 404);
        $code = $request->json('code');
        abort_unless(is_string($code) && preg_match('/^[a-f0-9]{32}$/D', $code), 401);

        return response()->json(['key' => $access->pair($code)])->header('Cache-Control', 'no-store');
    }

    private function worker(Request $request): string
    {
        $key = $request->bearerToken();
        $hash = $key && preg_match('/^[a-f0-9]{64}$/D', $key) ? hash('sha256', $key) : null;
        $id = $hash ? DB::table('workers')->where('key_hash', $hash)->where('is_local', !config('farcheck.proxy'))->value('id') : null;
        if ($id === null || $hash === null) {
            abort(RateLimiter::hit('worker-denied:' . $request->ip(), 60) > 60 ? 429 : 401);
        }
        abort_if(RateLimiter::hit("worker:$id", 60) > 240, 429);

        return $hash;
    }

    public function claim(Request $request, RunExchange $exchange): JsonResponse|Response
    {
        $hash = $this->worker($request);
        $version = $request->header('X-Worker-Version');
        abort_if($version !== null && !preg_match('/^[a-zA-Z0-9._-]{1,32}$/D', $version), 422);
        $run = $exchange->claim($hash, $version);

        return $run ? response()->json($run)->header('Cache-Control', 'no-store') : response()->noContent();
    }

    public function receive(Request $request, RunExchange $exchange, int $run): Response
    {
        $worker = $this->worker($request);
        $data = $request->validate([
            'lease' => ['required', 'uuid'],
            'measurement' => ['required', 'array:duration_ms,http_code,expires_at,error'],
            'measurement.duration_ms' => ['required', 'integer', 'between:0,120000'],
            'measurement.http_code' => ['sometimes', 'integer', 'between:200,599'],
            'measurement.expires_at' => ['sometimes', 'integer', 'between:1,253402300799'],
            'measurement.error' => ['sometimes', 'string', Rule::in(Measurement::ERRORS)],
        ]);
        $exchange->receive($worker, $run, $data['lease'], $data['measurement']);

        return response()->noContent();
    }
}
