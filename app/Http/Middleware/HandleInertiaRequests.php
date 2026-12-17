<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Override;

final class HandleInertiaRequests extends Middleware
{
    #[Override]
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'account' => $request->user()?->only(['id', 'name', 'is_admin']),
            'notice' => $request->session()->get('notice'),
        ];
    }
}
