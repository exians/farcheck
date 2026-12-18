<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use App\Workers\WorkerAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class WorkerController
{
    public function index(): Response
    {
        $installation = DB::table('installations')->firstOrFail();
        $now = CarbonImmutable::now();

        return Inertia::render('Workers', [
            'externalUrl' => $installation->external_url,
            'timezone' => $installation->timezone ?? 'UTC',
            'workers' => Worker::query()->orderByDesc('is_local')->orderBy('name')->orderBy('id')
                ->get()->map(function (Worker $worker) use ($now): array {
                    $last = $worker->last_seen_at ? CarbonImmutable::parse($worker->last_seen_at) : null;
                    $status = $worker->connectionStatus($now);

                    return $worker->only(['id', 'name', 'is_local', 'version']) + ['status' => $status, 'last_seen_at' => $last?->timestamp];
                }),
        ]);
    }

    public function issue(Request $request, WorkerAccess $access, ?int $worker = null): JsonResponse
    {
        $name = $worker === null ? $request->validate(['name' => ['required', 'string', 'max:100']])['name'] : null;

        return response()->json($access->issue($worker, $name))->header('Cache-Control', 'no-store');
    }

    public function rename(Request $request, Worker $worker): RedirectResponse
    {
        $worker->name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        $worker->save();

        return redirect('/workers')->with('notice', 'Название точки сохранено.');
    }

    public function revoke(WorkerAccess $access, int $worker): RedirectResponse
    {
        $access->revoke($worker);

        return redirect('/workers')->with('notice', 'Доступ отозван. Назначения точки сохранены.');
    }
}
