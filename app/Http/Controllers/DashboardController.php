<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Monitoring\Dashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(Request $request, Dashboard $dashboard): Response|RedirectResponse
    {
        $user = $request->user() ?? abort(401);
        $projects = Project::visibleTo($user)->orderBy('name')->get(['id', 'name']);
        $selected = $request->integer('project');
        if ($selected && !$projects->contains($selected)) {
            return redirect('/');
        }
        $hours = $request->integer('hours', 1);
        $ids = $selected ? [$selected] : $projects->modelKeys();

        return Inertia::render('Dashboard', [
            'projects' => $projects,
            'selected' => $selected,
            'timezone' => DB::table('installations')->value('timezone') ?? 'UTC',
            'overview' => fn() => $dashboard->overview($ids, in_array($hours, [1, 6, 24], true) ? $hours : 1),
        ]);
    }
}
