<?php

namespace App\Http\Controllers;

use App\Installation\Installation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class SessionController
{
    public function show(): Response|RedirectResponse
    {
        if (!Installation::installed()) {
            abort_if(config('farcheck.proxy'), 404);

            return redirect('/setup');
        }

        return Inertia::render('Login');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Installation::installed(), 404);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = strtolower($credentials['email']);
        $key = 'login:' . hash('sha256', $credentials['email'] . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Слишком много попыток. Повторите через минуту.']);
        }
        if (!Auth::attempt($credentials)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Проверьте адрес почты и пароль.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
