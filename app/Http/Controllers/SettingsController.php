<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController
{
    public function edit(): Response
    {
        return Inertia::render('Settings', [
            'settings' => DB::table('installations')->where('id', 1)->first(['timezone', 'external_url']),
            'location' => DB::table('workers')->where('is_local', true)->value('name'),
            'timezones' => timezone_identifiers_list(),
            'proxy' => config('farcheck.proxy'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'external_url' => ['present', 'nullable', 'url:https', 'max:255', 'regex:~^https://[^/@?#]+/?$~i'],
            'timezone' => ['required', 'timezone'],
            'location' => ['required', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($data): void {
            DB::table('installations')->where('id', 1)->update([
                'external_url' => $data['external_url'] ? rtrim($data['external_url'], '/') : null,
                'timezone' => $data['timezone'],
            ]);
            DB::table('workers')->where('is_local', true)->update([
                'name' => $data['location'],
                'updated_at' => now(),
            ]);
        });

        return back()->with('notice', 'Настройки сохранены.');
    }
}
