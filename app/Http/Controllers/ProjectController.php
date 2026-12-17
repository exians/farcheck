<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Models\Worker;
use App\Monitoring\Readings;
use App\Projects\SaveProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class ProjectController
{
    public function index(Request $request): Response
    {
        $user = $request->user() ?? abort(401);
        $query = Project::visibleTo($user)->withCount('sites')->orderBy('name');

        return Inertia::render('Projects', ['projects' => $query->get()]);
    }

    public function show(Project $project, Readings $readings): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('Project', [
            'project' => $project,
            'canEdit' => Gate::allows('editSites', $project),
            'sites' => $project->sites()->with(['workers:id,name', 'monitors'])->orderBy('name')->get(),
            'latest' => fn() => $readings->latest($project->id),
            'summaries' => fn() => $readings->summaries($project->id),
            'timezone' => DB::table('installations')->value('timezone') ?? 'UTC',
        ]);
    }

    public function edit(?Project $project = null): Response
    {
        return Inertia::render('ProjectForm', [
            'project' => $project?->load(['workers:id', 'members:id']),
            'people' => User::query()->orderBy('name')->get(['id', 'name', 'email', 'is_admin']),
            'workers' => Worker::query()->orderBy('name')->get(['id', 'name', 'is_local']),
        ]);
    }

    public function save(Request $request, SaveProject $save, ?Project $project = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'workers' => ['present', 'array', 'list', $project ? 'min:0' : 'min:1'],
            'unassign' => ['sometimes', 'boolean'],
            'workers.*' => ['integer', 'distinct', 'exists:workers,id'],
            'members' => ['present', 'array', 'list'],
            'members.*.id' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where('is_admin', false)],
            'members.*.role' => ['required', 'in:editor,viewer'],
        ]);

        $saved = $save->save($project, $data['name'], $data['workers'], $data['members'], (bool) ($data['unassign'] ?? false));

        return redirect("/projects/$saved->id")->with('notice', 'Проект сохранён.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();

        return redirect('/')->with('notice', 'Проект удалён.');
    }
}
