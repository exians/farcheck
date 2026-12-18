<?php

namespace App\Access;

use App\Installation\Installation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageUsers
{
    public function change(User $actor, User $target, ?array $data): void
    {
        DB::transaction(function () use ($actor, $target, $data): void {
            Installation::lock();
            abort_unless($actor->fresh()?->is_admin === true, 403);
            $target->refresh();

            $admin = $data !== null && ($data['is_admin'] ?? $target->is_admin);
            if ($target->is_admin && !$admin && User::query()->where('is_admin', true)->count() === 1) {
                throw ValidationException::withMessages(['user' => 'Нельзя удалить или понизить последнего администратора.']);
            }

            if ($data === null) {
                $target->delete();
            } else {
                unset($data['is_admin']);
                $target->fill(array_filter($data, fn($value) => $value !== null));
                if ($target->isDirty('email')) {
                    $target->email_verified_at = null;
                }
                $target->is_admin = $admin;
                $target->save();
            }
        });
    }
}
