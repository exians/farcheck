<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PanelEntry
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1/*')) {
            abort_if((int) $request->header('Content-Length') > 4096 || strlen($request->getContent()) > 4096, 413);
        }

        if (config('farcheck.proxy')) {
            // The public listener receives traffic after TLS termination.
            $request->server->set('HTTPS', 'on');
        } else {
            $internalApi = $request->is('api/v1/*') && $request->getHost() === 'app';
            abort_unless($internalApi || in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 404);
        }

        return $next($request);
    }
}
