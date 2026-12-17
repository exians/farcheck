<?php

namespace App\Http\Controllers;

use App\Installation\Installation;
use App\Jobs\RecordHeartbeat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class SetupController
{
    public function show(): Response
    {
        abort_if(Installation::installed(), 404);

        try {
            $heartbeat = Cache::has(RecordHeartbeat::KEY);
        } catch (Throwable $error) {
            report($error);
            $heartbeat = false;
        }

        return Inertia::render('Setup', [
            'heartbeat' => $heartbeat,
            'timezones' => fn() => timezone_identifiers_list(),
        ]);
    }

    public function store(Request $request, Installation $installation): RedirectResponse
    {
        abort_if(Installation::installed(), 404);
        $request->merge(['email' => strtolower($request->string('email')->trim()->toString())]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed', 'max:72'],
            'timezone' => ['required', 'timezone'],
            'location' => ['required', 'string', 'max:100'],
        ]);

        if (!Cache::has(RecordHeartbeat::KEY)) {
            throw ValidationException::withMessages(['location' => 'Дождитесь первого фонового задания.']);
        }

        $user = $installation->complete($data['name'], $data['email'], $data['password'], $data['timezone'], $data['location']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/');
    }
}
