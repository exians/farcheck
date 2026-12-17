<?php

namespace App\Access;

use App\Installation\Installation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageUsers
{
    public function change(User $actor, User $target, ?bool $admin): void
    {
        DB::transaction(function () use ($actor, $target, $admin): void {
            Installation::lock();
            abort_unless($actor->fresh()?->is_admin === true, 403);
            $target->refresh();

            if ($target->is_admin && !$admin && User::query()->where('is_admin', true)->count() === 1) {
                throw ValidationException::withMessages(['user' => 'Нельзя удалить или понизить последнего администратора.']);
            }

            if ($admin === null) {
                $target->delete();
            } else {
                $target->is_admin = $admin;
                $target->save();
            }
        });
    }
}
