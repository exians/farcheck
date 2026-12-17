<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Project extends Model
{
    public static function visibleTo(User $user): Builder
    {
        $query = self::query();
        if (!$user->is_admin) {
            $query->whereHas('members', fn($members) => $members->whereKey($user->id));
        }

        return $query;
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    public function workers(): BelongsToMany
    {
        return $this->belongsToMany(Worker::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
