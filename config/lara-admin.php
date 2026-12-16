<?php

use LaraAdmin\Resources\UserResource;

return [
    'path' => 'console',
    // blade | livewire | vue | react. Set by `php artisan admin:install`.
    'frontend' => env('LARA_ADMIN_FRONTEND', 'blade'),
    // Extra middleware. Login and the 'access-lara-admin' gate (users.is_admin) are always enforced.
    'middleware' => ['web'],
    // Resource classes: the Users page, then the app's own (the Resource builder adds them here).
    'resources' => [
        UserResource::class,
    ],
    // Pages that open full screen, without the menu and top bar: resource keys (users) or "builder". Empty keeps the menu everywhere.
    'full_screen' => [],
    'per_page' => 15,
    /*
     * What each role may do, by the value of users.role (role_column). List abilities for every
     * resource (viewAny, view, create, update, delete), "users.delete" for one resource, "users.*"
     * for all of one resource, or "*" for everything. Policies still apply on top.
     * Empty: roles are off. A user with no role is not limited; a role not listed here can do nothing.
     */
    'roles' => [
        'admin' => ['*'],
        'editor' => ['viewAny', 'view', 'create', 'update'],
        'viewer' => ['viewAny', 'view'],
    ],
    'role_column' => 'role',
    // Filesystem disk for Field::image() and Field::file() uploads. "public" needs `php artisan storage:link`.
    'disk' => 'public',
    // The Overview page. Off: the panel opens the first resource and the menu has no Overview link.
    'dashboard' => false,
    // The Resource builder menu: creates a model, migration and resource from a form. It writes PHP files and
    // runs migrations, so it only ever works when APP_ENV is local (and in tests), and only with this on.
    'builder' => env('LARA_ADMIN_BUILDER', false),
];
