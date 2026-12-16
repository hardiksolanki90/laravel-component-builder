# Laravel Component Builder

An admin panel for Laravel apps, as one Composer package. It gives you:

- **Users**: a ready-made page to list, search, filter, create, edit and delete your app's users, with roles and avatars.
- **Resource builder**: a form that writes a new model, migration, admin page and, if you want them, a factory, seeder, policy, JSON API and test. You describe the columns; it writes the files and runs the migration.
- **An admin page for any model**: lists with search, filters, sorting, paging, CSV export and bulk actions, plus create, edit and detail pages.
- **Four frontends**: Blade (the default), Livewire, Vue or React. They all show the same pages from the same PHP code.

Package name: `hardiksolanki/laravel-component-builder`. PHP namespace: `LaraAdmin\`.

### Screenshots

The Users page:

![The Users page](docs/screenshots/users.jpg)

The Resource builder:

![The Resource builder](docs/screenshots/resource-builder.jpg)

### Build a component, step by step

This walks through making a **Product** component (name, price, description, in stock) in a fresh Laravel app, from an empty builder to a working admin page.

**1. Open the builder.** Choose **New resource** under **Developer → Resource builder** (`/console/builder`).

![New resource form](docs/screenshots/01-new-resource.jpg)

**2. Name the component.** Type `Product`. The model name (`Product`) and table name (`products`) are filled in for you, and the list of files on the right updates to match.

![Name and menu](docs/screenshots/02-name-and-menu.jpg)

**3. Add the columns.** Use **Add column** for each one and pick a type: `name` (Text), `price` (Number), `description` (Long text), `in_stock` (Yes / no). On the right, tick **Factory** and **Seeder** if you want sample data.

![Columns](docs/screenshots/03-columns.jpg)

**4. Preview the files.** **Preview files** lists every file that will be created and the SQL the migration will run. Nothing is written yet.

![Preview](docs/screenshots/04-preview.jpg)

**5. Write the files.** Enter your password and choose **Write files**. The model, migration, panel resource and the optional factory and seeder are written to your app.

![Files written](docs/screenshots/05-files-written.jpg)

**6. Run the migration.** Enter your password again and choose **Run migration**. The table is created and **Products** appears in the menu.

![Migration run](docs/screenshots/06-migration-run.jpg)

**7. Use the new page.** The list has search, filters, sorting, paging, CSV export and bulk actions. This one shows records added with the seeder (`php artisan db:seed --class=ProductSeeder`).

![Products list](docs/screenshots/07-products-list.jpg)

**8. Create a record.** **New product** opens a form with a field for each column.

![New product form](docs/screenshots/08-new-product-form.jpg)

---

## Contents

1. [Requirements](#requirements)
2. [Installation](#installation)
3. [Signing in](#signing-in)
4. [Configuration](#configuration)
5. [The Users page](#the-users-page)
6. [The Resource builder](#the-resource-builder)
7. [Adding a page for an existing model](#adding-a-page-for-an-existing-model)
8. [Writing resources by hand](#writing-resources-by-hand)
9. [Field reference](#field-reference)
10. [Relationships](#relationships)
11. [List actions](#list-actions)
12. [Who can do what: admins, roles and policies](#who-can-do-what-admins-roles-and-policies)
13. [Frontends](#frontends)
14. [Full-screen pages](#full-screen-pages)
15. [Changing the look](#changing-the-look)
16. [Commands](#commands)
17. [Routes](#routes)
18. [Troubleshooting](#troubleshooting)
19. [Updating and removing](#updating-and-removing)

---

## Requirements

- PHP 8.3 or newer
- Laravel 13
- A `users` table (Laravel's default one is fine)
- For the Livewire frontend: `livewire/livewire` 4
- For Vue or React: `inertiajs/inertia-laravel` 3, Node.js and npm

The installer adds the Livewire or Inertia package for you if the frontend you pick needs it.

---

## Installation

```bash
composer require hardiksolanki/laravel-component-builder
```

That one command works once the package is on Packagist. Until then, first tell Composer where to find it, using one of the options below, then run the same command.

Laravel finds the package's service provider on its own, so there is nothing to register.

### 1. Tell Composer where the package is (until it's on Packagist)

**From a folder on the same computer**, for example when the package sits next to your app:

```bash
composer config repositories.laravel-component-builder '{"type": "path", "url": "../laravel-component-builder", "options": {"versions": {"hardiksolanki/laravel-component-builder": "1.0.0"}}}'
```

Composer links the folder into `vendor/` instead of copying it, so changes to the package show up in your app straight away. The `versions` part gives the folder a version number, so the plain `composer require` works without a `:*@dev` suffix.

**From a Git repository**, for example on GitHub, private repositories included:

```bash
composer config repositories.laravel-component-builder vcs https://github.com/hardiksolanki90/laravel-component-builder
```

The repository needs a version tag such as `v1.0.0`. Without one, require `"hardiksolanki/laravel-component-builder:dev-main"` instead.

**From Packagist**: nothing to add. Once the package is published there with a version tag, any app can install it with the command above.

### 2. Require the package

```bash
composer require hardiksolanki/laravel-component-builder
```

### 3. Run the installer

```bash
php artisan admin:install
```

It asks all its questions first:

1. **Which frontend?** Blade, Livewire, Vue or React.
2. **Project name?** This is shown in the panel and saved as `APP_NAME` in `.env`.
3. **Enable the Resource builder?** Only asked when `APP_ENV=local`; yes sets `LARA_ADMIN_BUILDER=true` in `.env`, so **Resource builder** shows in the menu. Use `--no-builder` to leave it off.
4. **Create or promote an admin user now?** If yes:
   - **Admin email.** If that email already belongs to a user, it asks whether to make them an admin, and whether to set a new password.
   - **Name**, for a new user.
   - **Password**, at least 8 characters. Leave it blank to get a generated one, shown once at the end.

Then it does the work, without further questions:

- copies `config/lara-admin.php` and three migrations into your app (`is_admin`, `role` and `avatar` columns on `users`);
- for Livewire, Vue or React, installs the packages that frontend needs;
- for Vue or React, copies the pages to `resources/js/admin`, adds the `admin:dev` and `admin:build` npm scripts, and builds the bundle;
- sets `LARA_ADMIN_FRONTEND` and `LARA_ADMIN_BUILDER` in `.env`;
- runs `php artisan migrate`;
- runs `php artisan storage:link` if uploads go to the `public` disk and the link is missing;
- creates the admin user, or makes the existing user an admin.

It finishes with a table: the panel URL, the sign-in URL, the files it wrote, and the admin account.

If a step fails, for example `npm` or a migration, it stops with **"Setup stopped. Fix the error above, then run php artisan admin:install again."** The error is just above that line. Running it again is safe: files it already copied are kept.

To answer the questions up front, for example in a script:

```bash
php artisan admin:install --frontend=blade --name="My Shop" --no-interaction
```

With `--no-interaction` it skips the admin user. To create one later, run `php artisan admin:install` again: it keeps your existing config and migrations.

### 4. Open the panel

Go to `/console` on your app, for example `http://localhost:8000/console`, and sign in with your admin's email and password.

---

## Signing in

- The panel has its own sign-in page at `/console/login`. Sign-in attempts are limited to 5 a minute.
- Only users allowed by the `access-lara-admin` gate get in. By default that means users whose `is_admin` column is true. Everyone else sees "403 Forbidden".
- To make someone an admin, either run `php artisan admin:install` and answer yes to "Create or promote an admin user now?", or set the column directly:

  ```php
  User::where('email', 'ada@example.com')->update(['is_admin' => true]);
  ```

- To use a different rule, define the gate again in your `AppServiceProvider::boot()`. Yours replaces the package's:

  ```php
  use Illuminate\Support\Facades\Gate;

  Gate::define('access-lara-admin', fn ($user) => $user->hasVerifiedEmail() && $user->is_admin);
  ```

---

## Configuration

Everything lives in `config/lara-admin.php` in your app. Settings you leave out fall back to the package's defaults.

| Setting | Default | What it does |
|---|---|---|
| `path` | `'console'` | The panel's address: `/console`. |
| `frontend` | `env('LARA_ADMIN_FRONTEND', 'blade')` | `blade`, `livewire`, `vue` or `react`. |
| `middleware` | `['web']` | Middleware for every panel page. Add your own here. Sign-in and the admin check always apply. |
| `resources` | `[UserResource::class]` | The pages in the menu, in this order. The Resource builder adds new ones here for you. |
| `full_screen` | `[]` | Pages that open without the menu and top bar. See [Full-screen pages](#full-screen-pages). |
| `per_page` | `15` | Rows per page in lists. People can also pick 10, 15, 25, 50 or 100. |
| `roles` | admin, editor, viewer | What each role may do. See [Roles](#roles). Use `[]` to turn roles off. |
| `role_column` | `'role'` | The `users` column that holds each user's role. |
| `disk` | `'public'` | Where image and file uploads are stored. |
| `dashboard` | `false` | `true` adds an Overview page with counts and charts. When it's off, the panel opens on its first page. |
| `builder` | `env('LARA_ADMIN_BUILDER', false)` | Turns on the Resource builder. It only ever works when `APP_ENV` is `local`. |

After editing the config while `php artisan config:cache` is in use, run `php artisan config:clear`.

---

## The Users page

The Users page comes with the package (`LaraAdmin\Resources\UserResource`) and lists the model your app signs in with (`auth.providers.users.model`, usually `App\Models\User`).

| Field | Notes |
|---|---|
| Name | Required. |
| Email | Required and unique. |
| Role | Admin, Editor or Viewer. Only admins, and users with no role, can see or change it. |
| Password | Required for a new user. On edit, leave it blank to keep the current one. Only admins and users with no role can see it. |
| Avatar | An image, shown as the user's picture in the list. |

Your `User` model must hash passwords. Laravel's default model already does, with the `'password' => 'hashed'` cast.

**To change the Users page**, for example to add a field, make your own resource that extends it:

```php
namespace App\Http\Resources\Admin;

use LaraAdmin\Field;
use LaraAdmin\Resources\UserResource as BaseUserResource;

class UserResource extends BaseUserResource
{
    public function fields(): array
    {
        return [
            ...parent::fields(),
            Field::text('phone')->rules(['nullable', 'max:30']),
        ];
    }
}
```

Then, in `config/lara-admin.php`, list `App\Http\Resources\Admin\UserResource::class` in place of the package's.

**To hide the Users page**, remove `UserResource::class` from `resources`.

---

## The Resource builder

The Resource builder creates a whole new section of your app from a form: the table, the model and its admin page.

### Turning it on

It writes PHP files and runs migrations, so it is off by default in the config. `php artisan admin:install` turns it on for you when `APP_ENV=local`. It only works when all of these are true:

1. `APP_ENV=local` (or `testing`) in `.env`. It never runs in production, even if switched on there. The `admin:build` and `admin:resource` commands follow the same rule.
2. `LARA_ADMIN_BUILDER=true` in `.env`.
3. You are an admin whose role allows `build-resources`, or whose role is `*`, or who has no role.

Then **Resource builder** shows under **Developer** in the menu, at `/console/builder`.

### Building a resource

1. Open **Resource builder** and click **New resource**.
2. Under **Name and menu**:
   - **Component name**: say it the way you would, such as `Blog post`. It fills in the next three.
   - **Model name**: singular, in StudlyCase, such as `BlogPost`.
   - **Table name**: leave it empty for the usual plural (`blog_posts`).
   - **Menu icon**: click to choose one, or type any [Tabler icon](https://tabler.io/icons) name without the `ti-` prefix, such as `article`.
   - **Menu label**: leave it empty for the plural (`Blog Posts`).
3. Under **Columns**, click **Add column** for each column and pick its **Type**:

   | Type | Column | Form input |
   |---|---|---|
   | Text | `string` | text box |
   | Email | `string` | email box |
   | Number | `integer`, `bigInteger` or `decimal(10, 2)`, picked as Int, Big int or Decimal | number box |
   | Yes / no | `boolean` | checkbox |
   | Long text | `text` | text area |
   | Password | `string`, hashed | password box |
   | Choice list | `string` | dropdown of the options you list |
   | Date | `date` | date picker |
   | Image | `string` (the stored path) | image upload |
   | File | `string` (the stored path) | file upload |
   | Belongs to | `foreignId` | dropdown of the related records |
   | Has many | none | no input; adds a relationship method to the model |
   | Belongs to many | a pivot table | multi-select of the related records |

   Give each column a name in lower case with underscores, such as `published_on`. Tick **Required** unless it may be empty. Open a row's settings for the rest; each type shows only the settings it uses:
   - **Length**
   - **Default**
   - **Minimum** and **Maximum**
   - **Number kind**: Int, Big int or Decimal (2 places)
   - **Format**: Url, Alpha Dash, Alpha Num, Lowercase or Uppercase
   - **Options**, for a choice list: one per line, as `value=Label`, such as `draft=Draft`
   - **Unique** and **Indexed**
   - **Related resource** and **On delete** (Clear the link, Delete this record too, or Block the delete), for belongs-to
   - **Show in list** and **Show on form**

   The first column you add is how each record is named in lists and messages, so make it something like `name` or `title`. Below the columns, tick **Include** next to `created_at, updated_at` to record when each record was added and changed, and next to `deleted_at` to keep deleted records so they can be restored.
4. Under **Files**, tick the extras you want:
   - **Factory**: fake records for tests.
   - **Seeder**: adds 10 sample records. Needs the factory.
   - **Policy**: allows everything until you tighten it.
   - **JSON API**: a controller, two form requests and an API resource.
   - **Feature test**: opens the panel pages for the new resource.
5. Click **Preview files**. You see every file it will write, the SQL the migration will run and, for files that already exist, what changes.
6. Enter **your password** and click **Write files**.
7. On the Resource builder list, click **Run migration** next to the new resource. It creates the table and adds the page to the menu.

### What it writes

For a resource called `Post`:

| File | When |
|---|---|
| `database/migrations/…_create_posts_table.php` | always |
| `app/Models/Post.php` | always |
| `app/Http/Resources/Admin/PostResource.php` | always: the admin page |
| `database/factories/PostFactory.php` | Factory ticked |
| `database/seeders/PostSeeder.php` | Seeder ticked |
| `app/Policies/PostPolicy.php` | Policy ticked |
| `app/Http/Controllers/PostController.php`, `app/Http/Requests/StorePostRequest.php`, `UpdatePostRequest.php`, `app/Http/Resources/PostResource.php` | JSON API ticked |
| `tests/Feature/PostResourceTest.php` | Feature test ticked |
| `database/lara-admin/Post.json` | always: the saved form, used for later edits |

For the JSON API, the builder prints the route to add to `routes/api.php` yourself, for example:

```php
Route::apiResource('posts', \App\Http\Controllers\PostController::class);
```

### Editing a resource later

Open **Resource builder** and click **Edit** next to the resource. Change the columns and preview again:

- If the table doesn't exist yet, the builder rewrites the create migration.
- If the table exists, it writes a new migration with only the changes.
- Files you have edited by hand are kept. The preview shows them, and you can tick **Replace this file** to overwrite one.

### Deleting a resource

On the edit page, use **Delete**. It removes the files the builder made and that you haven't edited, and takes the page out of the menu. Tick **Also remove the table and every record in it** to also write a migration that drops the table.

### From the command line

The builder saves each resource's form as `database/lara-admin/{Model}.json`. To write the files again from that file, without the browser:

```bash
php artisan admin:build Post --dry-run
```
```bash
php artisan admin:build Post --migrate
```

`--dry-run` only lists the files. `--migrate` also runs the migration and adds the page to the menu. `--force` also replaces files you edited by hand.

Both commands only run when `APP_ENV` is `local` or `testing`. In any other environment they stop with an error and change nothing.

---

## Adding a page for an existing model

If the table and model already exist, let the package read the table and write the admin page:

```bash
php artisan admin:resource Product
```

It creates `app/Http/Resources/Admin/ProductResource.php`, with a field for each column:

- `*_email` becomes an email field.
- `*_id` becomes a belongs-to field when a matching resource exists.
- Yes/no, number, date and long text columns get the matching field.
- `id`, `created_at`, `updated_at`, `deleted_at`, `email_verified_at` and `remember_token` are left out.
- Columns that can't be empty are marked required.

Then add `App\Http\Resources\Admin\ProductResource::class` to `resources` in `config/lara-admin.php`. Use `--force` to overwrite a resource class that already exists.

---

## Writing resources by hand

A resource is a class that says which model a page shows and which fields it has:

```php
namespace App\Http\Resources\Admin;

use App\Models\Product;
use LaraAdmin\Field;
use LaraAdmin\Resource;

class ProductResource extends Resource
{
    public static string $model = Product::class;

    /** Tabler icon name, without the "ti-" prefix: https://tabler.io/icons */
    public static string $icon = 'package';

    public function fields(): array
    {
        return [
            Field::text('name')->rules(['required', 'max:120']),
            Field::number('price')->rules(['required', 'numeric', 'min:0']),
            Field::boolean('active'),
            Field::textarea('description'),
        ];
    }
}
```

Add it to `resources` in `config/lara-admin.php`, and **Products** appears in the menu at `/console/products`.

Things you can set or override:

| Method or property | Default | Purpose |
|---|---|---|
| `$model` | required | The Eloquent model. |
| `$icon` | `'database'` | Menu icon. |
| `label()` | `Products` | Menu and page title. |
| `singular()` | `Product` | Used in "New product" and messages. |
| `uriKey()` | `products` | The address: `/console/products`. |
| `title($model)` | the first non-password field | How one record is named in lists and messages. |
| `actions()` | `[new DeleteAction]` | Bulk actions for ticked rows. See [List actions](#list-actions). |

The model's fields must be mass-assignable (`$fillable` or the `#[Fillable]` attribute), because the panel saves with `fill()`.

---

## Field reference

| Field | Input | Notes |
|---|---|---|
| `Field::text('name')` | text box | |
| `Field::email('email')` | email box | |
| `Field::number('price')` | number box | |
| `Field::boolean('active')` | checkbox | Shown as Yes/No. Can be filtered. |
| `Field::textarea('notes')` | text area | Hidden from lists. |
| `Field::password()` | password box | Never sent to the browser. Hidden from lists, detail pages and exports. |
| `Field::select('status')->options(['draft' => 'Draft', 'live' => 'Live'])` | dropdown | Only the listed values are accepted. Can be filtered. |
| `Field::date('published_on')` | date picker | |
| `Field::image('photo')` | image upload | JPG, PNG, GIF or WebP, up to 5 MB. The first image field is the row's picture in lists. |
| `Field::file('manual')->types(['pdf'])` | file upload | Up to 10 MB. `types()` limits the extensions. |
| `Field::belongsTo('category_id', CategoryResource::class)` | dropdown of related records | Can be filtered. |
| `Field::belongsToMany('tags', TagResource::class)` | multi-select | Saved to the pivot table. See [Relationships](#relationships). |

Every field also takes:

| Method | Example | What it does |
|---|---|---|
| `rules(array\|Closure)` | `->rules(['required', 'max:255'])` | Laravel validation rules. Pass a closure to get the record being edited (`null` when creating), for example to ignore it in a unique rule. |
| `placeholder(string)` | `->placeholder('Jane Doe')` | Example text in the empty input. |
| `hideFromIndex()` | | Leave it out of the list. |
| `canSee(Closure)` | `->canSee(fn ($user) => $user->role === 'admin')` | Who can see and change it. Hidden fields are left out everywhere, and values sent for them are ignored. |
| `options(array)` | | Choices for a select. |
| `types(array)` | | Allowed extensions for a file. |
| `Field::make('name', 'text', 'Label')` | | Any field with your own label. Every field also takes a label as its last argument: `Field::text('sku', 'Stock code')`. |

A unique email that ignores the user being edited:

```php
Field::email('email')->rules(fn ($editing) => ['required', 'email', Rule::unique('users')->ignore($editing)]),
```

**In lists:**
- Search looks in text, email and long-text fields.
- Every column can be sorted except relationship fields.
- Yes/no, select and belongs-to fields become filters.

**Uploads** are stored on the `disk` from the config, in a folder named after the resource. Replacing a file deletes the old one. Deleting a record deletes its files, unless the model uses soft deletes, so restoring it brings them back.

---

## Relationships

### Belongs to (one)

A post has one category:

```php
// app/Models/Post.php
public function category(): BelongsTo
{
    return $this->belongsTo(PostCategory::class);
}
```
```php
// PostResource::fields()
Field::belongsTo('category_id', PostCategoryResource::class),
```

The form shows a dropdown of the categories, using each one's title, and the list shows the category's title.

### Has many

A category has many posts. In the builder, add a row with the type **Has many** and pick the resource. The other table must already have the foreign key (for example a `post_category_id` belongs-to column on posts). The builder adds the method to the model:

```php
public function posts(): HasMany
{
    return $this->hasMany(Post::class);
}
```

### Belongs to many (many-to-many)

Posts can have many categories, and each category many posts.

**With the builder:** on Post, add a row with the type **Belongs to many** and pick **Post Categories**. It writes:
- a pivot table `post_post_category`: the two model names, singular, in alphabetical order, holding `post_id` and `post_category_id`;
- a `postCategories()` method on the model;
- a multi-select on the form.

To link from the other side too, edit Post Category and add **Belongs to many** → **Posts**. It reuses the same table and needs no migration. Run the first side's migration before adding the second.

**By hand:**

```php
// migration
Schema::create('post_post_category', function (Blueprint $table) {
    $table->foreignId('post_id')->constrained()->cascadeOnDelete();
    $table->foreignId('post_category_id')->constrained()->cascadeOnDelete();
    $table->primary(['post_id', 'post_category_id']);
});
```
```php
// app/Models/Post.php
public function postCategories(): BelongsToMany
{
    return $this->belongsToMany(PostCategory::class);
}
```
```php
// PostResource::fields()
Field::belongsToMany('postCategories', PostCategoryResource::class),
```

The field's name must be the relationship method's name. If your pivot table has another name, pass it as the second argument: `belongsToMany(PostCategory::class, 'post_category_assigns')`.

**How saving works:**
- The form lists every related record; hold Ctrl (⌘ on a Mac) to pick more than one.
- On save, the record is saved first, then its links are set with `sync()`, all in one database transaction. If anything fails, nothing is saved.
- Picking nothing removes every link.
- IDs that don't exist are rejected.
- The detail page shows the linked records' titles.

In code:

```php
$post->postCategories()->sync([1, 3]);           // exactly these
$post->postCategories()->attach(2);              // add one
$post->postCategories()->detach(1);              // remove one
$post->postCategories()->syncWithoutDetaching([5]);
```

**Limits:**
- Pivot tables can't have extra columns.
- Every related record is loaded into the dropdown, which gets slow past a few hundred.
- If the related model uses soft deletes, saving removes links to records in the trash.

---

## List actions

Tick rows in a list to run an action on them. **Delete** is there by default. Add your own:

```php
namespace App\Admin\Actions;

use Illuminate\Database\Eloquent\Collection;
use LaraAdmin\Action;

class MarkAsPaid extends Action
{
    /** The policy or role ability checked on every ticked record first. */
    public string $ability = 'update';

    /** true asks "Are you sure?" first. */
    public bool $destructive = false;

    public function handle(Collection $models): ?string
    {
        $models->each->update(['paid' => true]);

        return 'Marked as paid.'; // or null for the default message
    }
}
```
```php
// in your resource
public function actions(): array
{
    return [new DeleteAction, new MarkAsPaid];
}
```

`DeleteAction` is `LaraAdmin\Actions\DeleteAction`. The button is named after the class (**Mark As Paid**); override `name()` to change it.

---

## Who can do what: admins, roles and policies

Three checks, in this order:

1. **Admin gate.** Only users allowed by `access-lara-admin` (`is_admin` by default) can open the panel at all.
2. **Roles.** Optional limits per role, from `config/lara-admin.php`.
3. **Policies.** If a model has a Laravel policy, it applies on top.

### Roles

```php
'roles' => [
    'admin'  => ['*'],
    'editor' => ['viewAny', 'view', 'create', 'update'],
    'viewer' => ['viewAny', 'view'],
],
'role_column' => 'role',
```

The abilities are `viewAny` (see the list), `view`, `create`, `update` and `delete`. You can also give:

| Entry | Means |
|---|---|
| `'*'` | everything, everywhere |
| `'update'` | update on every page |
| `'posts.*'` | everything on the Posts page only |
| `'posts.delete'` | delete on the Posts page only |
| `'build-resources'` | use the Resource builder |

A user whose role is empty is not limited. A role that isn't listed can do nothing. Set `'roles' => []` to turn roles off.

Pages a user can't see are left out of the menu, and buttons they can't use are hidden.

### Policies

If `App\Policies\PostPolicy` exists, or a model names its policy with `#[UsePolicy]`, the panel checks it for every page and button, using the same abilities: `viewAny`, `view`, `create`, `update`, `delete`. The builder's **Policy** option writes one that allows everything, for you to tighten.

---

## Frontends

All four frontends show the same pages, fed by the same PHP, so you can switch at any time:

```bash
php artisan admin:install --frontend=vue
```

| Frontend | What you need |
|---|---|
| `blade` | Nothing extra. Pages load fully on each click. |
| `livewire` | `livewire/livewire`. Lists and forms update without reloading. |
| `vue` | `inertiajs/inertia-laravel`, plus `@inertiajs/vue3`, `vue` and `@vitejs/plugin-vue` from npm. |
| `react` | `inertiajs/inertia-laravel`, plus `@inertiajs/react`, `react`, `react-dom` and `@vitejs/plugin-react` from npm. |

### Vue and React

The pages are copied into your app at `resources/js/admin`, because your app's Vite builds them. The panel's bundle is kept apart from your app's own:

```bash
npm run admin:build
```
```bash
npm run admin:dev
```

`admin:build` writes to `public/build/lara-admin`; `admin:dev` runs Vite with hot reload while you edit. Run `admin:build` again after changing the pages or updating the package.

To refresh your copy of the pages from a newer version of the package:

```bash
php artisan vendor:publish --tag=lara-admin-pages --force
```

This overwrites your changes to those pages.

---

## Full-screen pages

Pages listed in `full_screen` open without the menu, top bar and footer, with a **Back to {app name}** link at the top instead:

```php
'full_screen' => ['users', 'builder'],
```

Off by default (`[]`), so Users and the Resource builder always show in the menu. List a resource by its address (`users`, `posts`) or use `builder` for the Resource builder. This covers each page's list, create, edit and detail views. Use `[]` to keep the menu everywhere.

The panel's home skips full-screen pages, so **Back** always lands somewhere with the menu.

---

## Changing the look

- **Light and dark mode:** the moon/sun button in the top bar switches between them, and the choice is remembered. The panel follows the system setting until someone picks.
- **Views:** to change the HTML, copy the views into your app:

  ```bash
  php artisan vendor:publish --tag=lara-admin-views
  ```

  They go to `resources/views/vendor/lara-admin`, and your copies win. Copy only what you need to change and delete the rest, so the others keep following the package.
- **Stylesheet:** the package serves it at `/console/assets/admin.css`. To change colours or fonts, add your own stylesheet after it in a published `partials/head.blade.php`. The colours are CSS variables such as `--la-primary`, so you can override them in one place.
- **Name:** the panel shows `APP_NAME`.

---

## Commands

| Command | What it does |
|---|---|
| `php artisan admin:install` | Sets up the panel. Options: `--frontend=blade\|livewire\|vue\|react`, `--name="Project name"`, `--no-builder`. Safe to run again. |
| `php artisan admin:resource {Model}` | Writes an admin page for an existing model from its table. `--force` overwrites. Local and testing only. |
| `php artisan admin:build {Model}` | Writes a builder resource's files again from `database/lara-admin/{Model}.json`. `--dry-run` lists them only, `--migrate` also runs the migration, `--force` also replaces hand-edited files. Local and testing only. |

Files you can copy into your app with `php artisan vendor:publish --tag=…`:

| Tag | Copies |
|---|---|
| `lara-admin-config` | `config/lara-admin.php` |
| `lara-admin-migrations` | the `is_admin`, `role` and `avatar` migrations |
| `lara-admin-pages` | the Vue and React pages, to `resources/js/admin` |
| `lara-admin-views` | the Blade views, to `resources/views/vendor/lara-admin` |

---

## Routes

The package registers all its routes; you add nothing to `routes/web.php`. With the default `path`:

| Address | Page |
|---|---|
| `/console/login` | sign in |
| `/console` | Overview, or the first page when the Overview is off |
| `/console/{resource}` | list, for example `/console/users` |
| `/console/{resource}/create` | new record |
| `/console/{resource}/{id}` | detail |
| `/console/{resource}/{id}/edit` | edit |
| `/console/{resource}/export` | CSV download of the list, with its search and filters |
| `/console/builder` | Resource builder (local only, when turned on) |
| `/console/assets/admin.css` | the stylesheet |

Route names start with `lara-admin.`, for example `route('lara-admin.index', 'users')`. See them all with:

```bash
php artisan route:list --name=lara-admin
```

A resource can't use the address `builder`, `login`, `logout` or `assets`.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| **403 after signing in** | The user isn't an admin. Set `is_admin` to true, or change the `access-lara-admin` gate. |
| **"Your role does not allow this."** | The user's role lacks that ability. See [Roles](#roles). |
| **No Resource builder in the menu** | Check `APP_ENV=local`, `LARA_ADMIN_BUILDER=true`, and that the user's role allows `build-resources`. Run `php artisan config:clear` if the config is cached. |
| **A new page doesn't show in the menu** | Its class must be listed in `resources`, its table must exist, and the user's role and policy must allow `viewAny`. |
| **Images don't show** | Run `php artisan storage:link`, and check `APP_URL` matches the address you use. |
| **Vue/React: "Unable to locate file in Vite manifest"** | Run `npm run admin:build`. |
| **Vue/React: changes don't show** | Run `npm run admin:build` again, or keep `npm run admin:dev` running. |
| **A form ignores a field** | The model must allow it to be mass-assigned (`$fillable` or `#[Fillable]`). |
| **The builder says a file was "edited"** | You or a formatter changed a file it made. It keeps your version; tick **Replace this file** in the preview, or use `--force`, to take the builder's. |
| **The panel is at the wrong address** | Change `path` in the config, then run `php artisan route:clear`. |

---

## Updating and removing

### Updating

- **From a folder:** changes show up at once.
- **From Git:** run `composer update hardiksolanki/laravel-component-builder`.

Then, for Vue or React, refresh the pages if they changed and rebuild:

```bash
php artisan vendor:publish --tag=lara-admin-pages --force
```
```bash
npm run admin:build
```

### Removing

```bash
composer remove hardiksolanki/laravel-component-builder
```

Then delete what the installer copied, if you no longer want it:
- `config/lara-admin.php`
- `resources/js/admin`
- `vite.lara-admin.config.js`
- the `admin:dev` and `admin:build` scripts in `package.json`
- `LARA_ADMIN_FRONTEND` and `LARA_ADMIN_BUILDER` in `.env`

Resources and models the builder made are your app's own code and stay.

To drop the `users` columns too, roll back those three migrations before deleting them. They remove `is_admin`, `role` and `avatar`, along with that data.
