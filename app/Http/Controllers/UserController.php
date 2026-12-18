<?php

namespace App\Http\Controllers;

use App\Access\ManageUsers;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final class UserController
{
    public function index(): Response
    {
        return Inertia::render('Users', [
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email', 'is_admin']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = new User($data);
        $user->is_admin = $data['is_admin'];
        $user->save();

        return back()->with('notice', 'Пользователь создан.');
    }

    public function update(Request $request, User $user, ManageUsers $users): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        $users->change($actor, $user, $this->validated($request, $user));
        if ($actor->is($user)) {
            Auth::setUser($user);
        }

        return redirect($actor->is($user) && !$user->is_admin ? '/' : '/users')->with('notice', 'Изменения сохранены.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $required = $user ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'name' => [...$required, 'string', 'max:100'],
            'email' => [...$required, 'email', 'max:254', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults(), 'max:72'],
            'is_admin' => [...$required, 'boolean'],
        ]);
    }

    public function destroy(Request $request, User $user, ManageUsers $users): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        $users->change($actor, $user, null);

        return redirect($actor->is($user) ? '/login' : '/users')->with('notice', 'Пользователь удалён.');
    }
}
