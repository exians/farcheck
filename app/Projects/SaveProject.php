<?php

namespace App\Projects;

use App\Models\Project;
use App\Monitoring\ReviseMonitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveProject
{
    public function save(?Project $project, string $name, array $workerIds, array $members, bool $unassign = false): Project
    {
        return DB::transaction(function () use ($project, $name, $workerIds, $members, $unassign): Project {
            $current = $project ? Project::query()->lockForUpdate()->findOrFail($project->id) : new Project();

            if ($current->exists) {
                $affected = $current->sites()->whereHas('workers', fn($q) => $q->whereNotIn('workers.id', $workerIds))->get();
                if (!$unassign && $affected->isNotEmpty()) {
                    throw ValidationException::withMessages(['workers' => 'Подтвердите снятие точек с сайтов проекта.']);
                }
                foreach ($affected as $site) {
                    $remaining = $site->workers()->whereKey($workerIds)->pluck('workers.id')->all();
                    $site->workers()->sync($remaining);
                    foreach ($site->monitors()->lockForUpdate()->get() as $rule) {
                        (new ReviseMonitor())->apply($rule, $remaining);
                    }
                }
            }

            $current->name = $name;
            $current->save();
            $current->workers()->sync($workerIds);
            $roles = [];
            foreach ($members as $member) {
                $roles[$member['id']] = ['role' => $member['role']];
            }
            $current->members()->sync($roles);

            return $current;
        }, 3);
    }
}
