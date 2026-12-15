<?php

namespace LaraAdmin;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LaraAdmin\Console\BuildResourceCommand;
use LaraAdmin\Console\InstallCommand;
use LaraAdmin\Console\MakeResourceCommand;
use LaraAdmin\Http\Middleware\EnsureAdmin;
use LaraAdmin\Livewire\ResourceForm;
use LaraAdmin\Livewire\ResourceIndex;
use LaraAdmin\Resources\UserResource;
use Livewire\Livewire;

class LaraAdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lara-admin.php', 'lara-admin');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lara-admin');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // The Users page lists the app's own user model.
        UserResource::$model = config('auth.providers.users.model', UserResource::$model);

        // Change this for roles/permissions; users.is_admin is the default check.
        Gate::define('access-lara-admin', fn ($user) => (bool) ($user->is_admin ?? false));
        // Its own ability, so a role allowed to "create" records can't generate code. Only "*" or "build-resources" passes.
        Gate::define('use-lara-admin-builder', fn ($user) => Panel::roleAllows('build-resources', 'builder'));

        if (class_exists(Livewire::class)) {
            Livewire::component('lara-admin.index', ResourceIndex::class);
            Livewire::component('lara-admin.form', ResourceForm::class);
            // Livewire's own update requests must pass the same admin check as the page.
            Livewire::addPersistentMiddleware([EnsureAdmin::class]);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, MakeResourceCommand::class, BuildResourceCommand::class]);

            $this->publishes([__DIR__.'/../config/lara-admin.php' => config_path('lara-admin.php')], 'lara-admin-config');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'lara-admin-migrations');
            // The Vue and React pages are built by the app's Vite, so they live in the app.
            $this->publishes([__DIR__.'/../resources/js/admin' => resource_path('js/admin')], 'lara-admin-pages');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/lara-admin')], 'lara-admin-views');
        }
    }
}
