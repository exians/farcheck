<?php

namespace App\Http\Controllers;

use App\Access\ManageUsers;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $request->merge(['email' => strtolower((string) $request->string('email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254', 'unique:users'],
            'password' => ['required', 'string', Password::defaults(), 'max:72'],
            'is_admin' => ['required', 'boolean'],
        ]);
        $user = new User($data);
        $user->is_admin = $data['is_admin'];
        $user->save();

        return back()->with('notice', 'Пользователь создан.');
    }

    public function update(Request $request, User $user, ManageUsers $users): RedirectResponse
    {
        $request->validate(['is_admin' => ['required', 'boolean']]);
        $actor = $request->user() ?? abort(401);
        $users->change($actor, $user, $request->boolean('is_admin'));

        return redirect($actor->is($user) ? '/' : '/users')->with('notice', 'Права изменены.');
    }

    public function destroy(Request $request, User $user, ManageUsers $users): RedirectResponse
    {
        $actor = $request->user() ?? abort(401);
        $users->change($actor, $user, null);

        return redirect($actor->is($user) ? '/login' : '/users')->with('notice', 'Пользователь удалён.');
    }
}
