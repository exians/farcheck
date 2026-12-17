<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

final class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->is_admin || $project->members()->whereKey($user->id)->exists();
    }

    public function editSites(User $user, Project $project): bool
    {
        return $user->is_admin || $project->members()->whereKey($user->id)->wherePivot('role', 'editor')->exists();
    }
}
