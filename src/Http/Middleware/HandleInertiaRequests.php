<?php

namespace LaraAdmin\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use LaraAdmin\Panel;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'lara-admin::inertia';

    public function version(Request $request): ?string
    {
        $manifest = public_path('build/lara-admin/manifest.json');

        return is_file($manifest) ? hash_file('xxh128', $manifest) : null;
    }

    public function share(Request $request): array
    {
        return [...parent::share($request), 'shell' => fn () => Panel::shared()];
    }
}
