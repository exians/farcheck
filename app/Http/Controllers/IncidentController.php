<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentController
{
    public function __invoke(Project $project): Response
    {
        $incidents = DB::table('incidents')->where('project_id', $project->id)
            ->orderByRaw('ended_at IS NULL DESC')->orderByDesc('id')->simplePaginate(20);
        $events = DB::table('incident_transitions')->whereIn('incident_id', $incidents->getCollection()->pluck('id'))
            ->orderBy('id')->get()->groupBy('incident_id');
        $now = CarbonImmutable::now();
        foreach ($incidents as $incident) {
            $end = $incident->ended_at ? CarbonImmutable::parse($incident->ended_at) : $now;
            $incident->duration = $end->timestamp - CarbonImmutable::parse($incident->started_at)->timestamp;
            $incident->affected = json_decode($incident->affected, flags: JSON_THROW_ON_ERROR);
            $incident->transitions = $events->get($incident->id, []);
            foreach ($incident->transitions as $event) {
                $event->affected = json_decode($event->affected, flags: JSON_THROW_ON_ERROR);
            }
        }

        return Inertia::render('Incidents', [
            'project' => $project, 'incidents' => $incidents,
            'timezone' => DB::table('installations')->value('timezone') ?? 'UTC',
        ]);
    }
}
