<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Site;
use App\Models\Worker;
use App\Monitoring\Readings;
use App\Sites\PublicWebsite;
use App\Sites\SaveSite;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class SiteController
{
    public function show(Project $project, Site $site, Readings $readings): Response
    {
        $now = CarbonImmutable::now();
        $workers = $site->workers()->orderBy('workers.id')->get()->map(fn(Worker $worker) => [
            'id' => $worker->id, 'name' => $worker->name, 'status' => $worker->connectionStatus($now),
        ]);

        return Inertia::render('Site', [
            'project' => $project,
            'site' => $site->load('monitors')->toArray() + ['workers' => $workers],
            'canEdit' => Gate::allows('editSites', $project),
            'history' => $readings->history($project->id, $site->id),
            'summaries' => $readings->summaries($project->id, $site->id),
            'timezone' => DB::table('installations')->value('timezone') ?? 'UTC',
        ]);
    }

    public function edit(Project $project, ?Site $site = null): Response
    {
        return Inertia::render('SiteForm', [
            'project' => $project,
            'workers' => $project->workers()->orderBy('name')->get(['workers.id', 'name']),
            'site' => $site?->load(['workers:id', 'monitors']),
        ]);
    }

    public function save(Request $request, SaveSite $save, Project $project, ?Site $site = null): RedirectResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'url' => ['bail', 'required', 'string', 'max:2048', 'url:http,https', new PublicWebsite()],
            'paused' => ['required', 'boolean'],
            'workers' => ['required', 'array', 'list', 'min:1'],
            'workers.*' => ['integer', 'distinct'],
            'tls_enabled' => ['sometimes', 'boolean'],
        ];
        $types = str_starts_with(strtolower((string) $request->string('url')), 'https://') ? ['http', 'tls'] : ['http'];
        foreach ($types as $type) {
            $rules[$type . '_interval'] = ['required', 'integer', 'min:15', 'max:86400'];
            $rules[$type . '_timeout'] = ['required', 'integer', 'min:1', 'max:60', 'lt:' . $type . '_interval'];
        }

        $save->save($project, $site, $request->validate($rules));

        return redirect("/projects/$project->id")->with('notice', 'Настройки сайта сохранены.');
    }

    public function destroy(Project $project, Site $site, SaveSite $save): RedirectResponse
    {
        $save->delete($project, $site);

        return redirect("/projects/$project->id")->with('notice', 'Сайт удалён из мониторинга.');
    }
}
