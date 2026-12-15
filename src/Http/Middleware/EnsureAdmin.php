<?php

namespace LaraAdmin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()) {
            return redirect()->guest(route('lara-admin.login'));
        }

        abort_unless(Gate::allows('access-lara-admin'), 403);

        return $next($request);
    }
}
