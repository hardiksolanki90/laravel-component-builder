<?php

namespace LaraAdmin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaraAdmin\Panel;

/** Runs Inertia's middleware only when the panel is set to Vue or React. Read per request, so tests can switch. */
class UseFrontend
{
    public function handle(Request $request, Closure $next)
    {
        return Panel::usesInertia()
            ? app(HandleInertiaRequests::class)->handle($request, $next)
            : $next($request);
    }
}
