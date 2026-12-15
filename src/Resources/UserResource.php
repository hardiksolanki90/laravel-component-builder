<?php

namespace LaraAdmin\Resources;

use Illuminate\Validation\Rule;
use LaraAdmin\Field;
use LaraAdmin\Resource;

class UserResource extends Resource
{
    /** Set to the app's user model (auth.providers.users.model) when the panel boots. */
    public static string $model = 'App\Models\User';

    public static string $icon = 'users';

    public function fields(): array
    {
        return [
            Field::text('name')->placeholder('John Doe')->rules(['required', 'max:255']),
            Field::email('email')->placeholder('john@example.com')->rules(fn ($u) => ['required', 'email', Rule::unique(static::$model)->ignore($u)]),
            // Only admins (or users with no role) may change roles and passwords, so an editor can't promote themselves.
            Field::select('role')->options(['admin' => 'Admin', 'editor' => 'Editor', 'viewer' => 'Viewer'])->canSee($isAdmin = fn ($user) => in_array($user->role, [null, 'admin'], true)),
            Field::password()->rules(fn ($u) => [$u ? 'nullable' : 'required', 'min:8'])->canSee($isAdmin),
            Field::image('avatar'),
        ];
    }
}
