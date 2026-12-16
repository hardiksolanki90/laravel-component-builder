<?php

namespace LaraAdmin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaraAdmin\ResourceGenerator;

class MakeResourceCommand extends Command
{
    protected $signature = 'admin:resource
        {model : Model name (Post) or class (App\Models\Post)}
        {--force : Overwrite the resource class if it exists}';

    protected $description = 'Create a lara-admin resource for a model, with fields guessed from its table';

    /** Columns that are never edited in a form. */
    private const SKIPPED = ['created_at', 'updated_at', 'deleted_at', 'remember_token', 'email_verified_at'];

    public function handle(): int
    {
        // Same rule as the web builder: this command writes files from a live table, so it never runs in production.
        if (! app()->environment('local', 'testing')) {
            $this->components->error('admin:resource only runs in the local and testing environments.');

            return self::FAILURE;
        }

        $model = str_contains($this->argument('model'), '\\')
            ? ltrim($this->argument('model'), '\\')
            : 'App\\Models\\'.Str::studly($this->argument('model'));

        if (! is_subclass_of($model, Model::class)) {
            $this->components->error("Model {$model} not found. Create it first: php artisan make:model ".class_basename($model).' -m');

            return self::FAILURE;
        }

        $table = (new $model)->getTable();

        if (! Schema::hasTable($table)) {
            $this->components->error("Table {$table} does not exist yet. Run php artisan migrate first.");

            return self::FAILURE;
        }

        $class = class_basename($model).'Resource';
        $path = app_path("Http/Resources/Admin/{$class}.php");

        if (File::exists($path) && ! $this->option('force')) {
            $this->components->error("{$path} already exists. Use --force to overwrite it.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $this->build($model, $class, $table));
        $this->components->info("Created app/Http/Resources/Admin/{$class}.php");
        $this->register("App\\Http\\Resources\\Admin\\{$class}");

        return self::SUCCESS;
    }

    private function build(string $model, string $class, string $table): string
    {
        $keyName = (new $model)->getKeyName();
        $unique = collect(Schema::getIndexes($table))->filter(fn ($i) => $i['unique'] && ! $i['primary'] && count($i['columns']) === 1)
            ->pluck('columns.0')->all();
        $uses = [$model, 'LaraAdmin\\Field', 'LaraAdmin\\Resource'];

        $fields = collect(Schema::getColumns($table))
            ->reject(fn ($c) => $c['auto_increment'] || $c['name'] === $keyName || in_array($c['name'], self::SKIPPED, true))
            ->map(function (array $c) use ($table, $unique, &$uses) {
                [$field, $rules] = $this->guess($c);

                if (in_array($c['name'], $unique, true)) {
                    $uses[] = 'Illuminate\\Validation\\Rule';
                    $list = implode(', ', array_map(fn ($r) => "'{$r}'", $rules));

                    return "            {$field}->rules(fn (\$editing) => [{$list}".($list ? ', ' : '')."Rule::unique('{$table}', '{$c['name']}')->ignore(\$editing)]),";
                }

                return '            '.$field.($rules ? "->rules(['".implode("', '", $rules)."'])" : '').',';
            })
            ->implode("\n");

        $uses = collect($uses)->unique()->sort()->map(fn ($u) => "use {$u};")->implode("\n");
        $modelName = class_basename($model);

        return <<<PHP
        <?php

        namespace App\Http\Resources\Admin;

        {$uses}

        class {$class} extends Resource
        {
            public static string \$model = {$modelName}::class;

            /** Tabler icon name, without the "ti-" prefix: https://tabler.io/icons */
            public static string \$icon = 'database';

            /** Guessed from the {$table} table by admin:resource; adjust labels, rules and order as you like. */
            public function fields(): array
            {
                return [
        {$fields}
                ];
            }
        }

        PHP;
    }

    /**
     * The field for one column, and its rules: required when the column is NOT NULL without a default.
     *
     * @param  array{name: string, type_name: string, type: string, nullable: bool, default: mixed}  $c
     * @return array{0: string, 1: list<string>}
     */
    private function guess(array $c): array
    {
        $name = $c['name'];
        $type = strtolower($c['type_name']);
        $required = ! $c['nullable'] && $c['default'] === null ? ['required'] : [];
        // A configured resource first (the package's Users page among them), else one in the app's admin folder.
        $short = Str::studly(Str::beforeLast($name, '_id')).'Resource';
        $relatedResource = collect(config('lara-admin.resources', []))->first(fn ($class) => class_basename($class) === $short)
            ?? (class_exists($class = 'App\\Http\\Resources\\Admin\\'.$short) ? $class : null);

        $field = match (true) {
            $name === 'password' => "Field::password('{$name}')",
            $name === 'email' || str_ends_with($name, '_email') => "Field::email('{$name}')",
            str_ends_with($name, '_id') && $relatedResource !== null => "Field::belongsTo('{$name}', \\{$relatedResource}::class)",
            in_array($type, ['bool', 'boolean'], true) || $c['type'] === 'tinyint(1)' => "Field::boolean('{$name}')",
            in_array($type, ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'numeric', 'float', 'double', 'real'], true) => "Field::number('{$name}')",
            $type === 'date' => "Field::date('{$name}')",
            in_array($type, ['text', 'mediumtext', 'longtext'], true) => "Field::textarea('{$name}')",
            (bool) preg_match('/(image|avatar|photo|logo|picture)$/', $name) => "Field::image('{$name}')",
            default => "Field::text('{$name}')",
        };

        if (str_starts_with($field, 'Field::boolean')) {
            return [$field, []];
        }

        if (str_starts_with($field, 'Field::password')) {
            return [$field, ['min:8']];
        }

        // ponytail: varchar(n) gives max:n; SQLite reports no length, so nothing is added there.
        $max = preg_match('/^varchar\((\d+)\)$/', $c['type'], $m) && str_starts_with($field, 'Field::text') ? ['max:'.$m[1]] : [];

        return [$field, [...$required, ...$max]];
    }

    /** Adds the class to config/lara-admin.php's resources, or says how to. */
    private function register(string $resource): void
    {
        if (ResourceGenerator::register($resource)) {
            $this->components->info("Added {$resource} to config/lara-admin.php");

            return;
        }

        $this->components->warn("Add {$resource}::class to the 'resources' list in config/lara-admin.php to show it in the menu.");
    }
}
