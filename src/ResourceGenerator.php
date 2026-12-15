<?php

namespace LaraAdmin;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use ParseError;
use RuntimeException;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;
use Throwable;

/**
 * Turns a resource definition (model, table, fields) into a model, a create-table migration and an
 * admin Resource. Shared by the Resource builder page and `php artisan admin:build`. The definition
 * is saved as database/lara-admin/{Model}.json, so it can be committed and built again.
 *
 * Everything that reaches the generated PHP is either matched by a strict pattern, picked from a
 * fixed list, or written with var_export(): user text is never pasted into code as-is.
 */
class ResourceGenerator
{
    public const TYPES = ['text', 'email', 'number', 'boolean', 'textarea', 'password', 'select', 'date', 'image', 'file', 'belongsTo'];

    /** A Tabler icon per field type, for the builder's column list. */
    public const TYPE_ICONS = ['text' => 'letter-t', 'email' => 'at', 'number' => '123', 'boolean' => 'toggle-left', 'textarea' => 'align-left', 'password' => 'lock', 'select' => 'list', 'date' => 'calendar', 'image' => 'photo', 'file' => 'paperclip', 'belongsTo' => 'link', 'hasMany' => 'hierarchy-2', 'belongsToMany' => 'arrows-exchange'];

    /** Row types in the builder's column list that add a relationship instead of a column, and the definition list each one fills. */
    public const RELATION_TYPES = ['hasMany' => 'has_many', 'belongsToMany' => 'belongs_to_many'];

    public const FORMATS = ['url', 'alpha_dash', 'alpha_num', 'lowercase', 'uppercase'];

    public const MODEL_PATTERN = '/^[A-Z][A-Za-z0-9]{0,63}$/';

    private const NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** PHP keywords, type names, and the class names the generated files import. Compared in lower case. */
    private const RESERVED_CLASSES = [
        '__halt_compiler', 'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
        'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach',
        'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'final', 'finally', 'fn', 'for', 'foreach', 'function',
        'global', 'goto', 'if', 'implements', 'include', 'include_once', 'instanceof', 'insteadof', 'interface', 'isset', 'list',
        'match', 'namespace', 'new', 'or', 'print', 'private', 'protected', 'public', 'readonly', 'require', 'require_once',
        'return', 'static', 'switch', 'throw', 'trait', 'try', 'unset', 'use', 'var', 'while', 'xor', 'yield',
        'int', 'float', 'bool', 'string', 'true', 'false', 'null', 'void', 'iterable', 'object', 'mixed', 'never', 'self',
        'parent', 'resource', 'numeric',
        'model', 'field', 'panel', 'action', 'rule', 'fillable', 'hidden', 'table', 'softdeletes', 'belongsto',
    ];

    /** Columns the migration adds itself, and Eloquent properties a column would clash with. */
    private const RESERVED_COLUMNS = [
        'id', 'created_at', 'updated_at', 'deleted_at', 'attributes', 'exists', 'casts', 'fillable', 'guarded', 'hidden',
        'visible', 'table', 'connection', 'relations', 'original', 'changes', 'timestamps', 'incrementing', 'with', 'appends',
        'touches', 'observables', 'query', 'pivot',
    ];

    /** Paths a resource key can't take, because the panel already uses them. */
    private const RESERVED_KEYS = ['builder', 'login', 'logout', 'assets'];

    /** Field types that take a length, a unique index, or any index. */
    private const LENGTH_TYPES = ['text', 'email', 'select'];

    private const UNIQUE_TYPES = ['text', 'email', 'number'];

    private const INDEX_TYPES = ['text', 'email', 'number', 'select', 'date', 'boolean'];

    private const DEFAULT_TYPES = ['text', 'email', 'number', 'boolean', 'select'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'model' => ['required', 'string', 'regex:'.self::MODEL_PATTERN],
            'table' => ['nullable', 'string', 'regex:'.self::NAME_PATTERN],
            'icon' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,40}$/'],
            'label' => ['nullable', 'string', 'max:60'],
            'timestamps' => ['boolean'],
            'soft_deletes' => ['boolean'],
            'factory' => ['boolean'],
            'seeder' => ['boolean'],
            'policy' => ['boolean'],
            'api' => ['boolean'],
            'test' => ['boolean'],
            'has_many' => ['array'],
            'has_many.*' => ['required', 'string', 'distinct', Rule::in(config('lara-admin.resources', []))],
            'belongs_to_many' => ['array'],
            'belongs_to_many.*' => ['required', 'string', 'distinct', Rule::in(config('lara-admin.resources', []))],
            'migration' => ['nullable', 'string', 'regex:/^\d{4}_\d{2}_\d{2}_\d{6}_create_[a-z][a-z0-9_]{0,63}_table$/'],
            'alters' => ['array'],
            'alters.*.name' => ['required', 'string', 'regex:/^\d{4}_\d{2}_\d{2}_\d{6}_change_fields_in_[a-z][a-z0-9_]{0,63}_table$/'],
            'alters.*.additive' => ['boolean'],
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            'fields.*.id' => ['nullable', 'string', 'regex:/^[a-z0-9]{1,16}$/', 'distinct'],
            'fields.*.name' => ['required', 'string', 'regex:'.self::NAME_PATTERN, 'distinct'],
            'fields.*.type' => ['required', Rule::in(self::TYPES)],
            'fields.*.length' => ['nullable', 'integer', 'between:1,255'],
            'fields.*.kind' => ['nullable', Rule::in(['integer', 'bigInteger', 'decimal'])],
            'fields.*.nullable' => ['boolean'],
            'fields.*.default' => ['nullable', 'string', 'max:255'],
            'fields.*.unique' => ['boolean'],
            'fields.*.index' => ['boolean'],
            'fields.*.min' => ['nullable', 'integer', 'between:0,1000000000'],
            'fields.*.max' => ['nullable', 'integer', 'between:0,1000000000'],
            'fields.*.format' => ['nullable', Rule::in(self::FORMATS)],
            'fields.*.options' => ['nullable', 'string', 'max:2000'],
            'fields.*.resource' => ['nullable', Rule::in(config('lara-admin.resources', []))],
            'fields.*.on_delete' => ['nullable', Rule::in(['null', 'cascade', 'restrict'])],
            'fields.*.on_index' => ['boolean'],
            'fields.*.on_form' => ['boolean'],
        ];
    }

    /**
     * Runs $check (validate or edit) on the builder form's input, where relationship rows sit among the
     * column rows. They are moved to has_many and belongs_to_many first, and errors are pointed back at the row.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $check
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function fromForm(array $input, Closure $check): array
    {
        $rows = ['fields' => [], 'has_many' => [], 'belongs_to_many' => []];
        $fields = [];
        $input['has_many'] = $input['belongs_to_many'] = [];

        foreach ((array) ($input['fields'] ?? []) as $key => $f) {
            $list = self::RELATION_TYPES[$f['type'] ?? ''] ?? 'fields';
            $rows[$list][] = $key;

            if ($list === 'fields') {
                $fields[] = $f;
            } else {
                $input[$list][] = $f['resource'] ?? null;
            }
        }

        $input['fields'] = $fields;

        try {
            return $check($input);
        } catch (ValidationException $e) {
            $errors = [];

            foreach ($e->errors() as $key => $messages) {
                [$list, $n, $rest] = explode('.', $key, 3) + [null, null, null];

                if ($n !== null && isset($rows[$list][$n])) {
                    $key = "fields.{$rows[$list][$n]}.".($list === 'fields' ? $rest : 'resource');
                }

                $errors[$key] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * A saved definition as the builder form shows it: has-many and belongs-to-many as rows after the columns.
     *
     * @return array<string, mixed>
     */
    public function toForm(array $definition): array
    {
        foreach (self::RELATION_TYPES as $type => $list) {
            foreach ($definition[$list] ?? [] as $resource) {
                $definition['fields'][] = ['id' => substr(md5($type.$resource), 0, 8), 'type' => $type, 'resource' => $resource];
            }
        }

        return $definition;
    }

    /**
     * Validates a definition and returns it in its saved shape. A new resource must not exist yet:
     * no saved definition, no table, and no configured resource with the same URL.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, bool $new = true): array
    {
        $validator = Validator::make($input, $this->rules(), [
            'model.regex' => 'Use a singular name in StudlyCase, starting with a capital letter: Post, BlogPost.',
            'table.regex' => 'Use lower-case letters, numbers and underscores, starting with a letter.',
            'fields.*.name.regex' => 'Use lower-case letters, numbers and underscores, starting with a letter.',
            'fields.*.name.distinct' => 'Each field needs its own name.',
            'has_many.*.required' => 'Choose a resource.',
            'belongs_to_many.*.required' => 'Choose a resource.',
            'has_many.*.in' => 'Choose a resource from the list.',
            'belongs_to_many.*.in' => 'Choose a resource from the list.',
            'has_many.*.distinct' => 'Each resource can be linked only once as has many.',
            'belongs_to_many.*.distinct' => 'Each resource can be linked only once as belongs to many.',
        ], ['model' => 'model name', 'fields' => 'fields']);

        $validator->after(function (ValidatorInstance $v) use ($new) {
            if ($v->errors()->isEmpty()) {
                $this->check($v, $this->normalize($v->getData()), $new);
            }
        });

        return $this->normalize($validator->validate());
    }

    /**
     * Every file for a definition, the saved definition last. The create migration is left out once it
     * has run: a migration that ran is history. When editing, $previous is the saved definition, and a
     * new alter migration is rendered from the difference.
     *
     * @return list<array{path: string, abs: string, contents: string}>
     */
    public function render(array $def, ?array $previous = null): array
    {
        $files = [];

        if (! $this->migrated($def)) {
            $files[] = ['path' => "database/migrations/{$def['migration']}.php", 'abs' => database_path("migrations/{$def['migration']}.php"), 'contents' => $this->migration($def)];
        }

        $alter = end($def['alters']);

        if ($previous && $alter && ! file_exists(database_path("migrations/{$alter['name']}.php"))) {
            $files[] = ['path' => "database/migrations/{$alter['name']}.php", 'abs' => database_path("migrations/{$alter['name']}.php"), 'contents' => $this->alterMigration($previous, $def)];
        }

        $files[] = ['path' => "app/Models/{$def['model']}.php", 'abs' => app_path("Models/{$def['model']}.php"), 'contents' => $this->model($def)];
        // The panel's class sits beside the API resources, in Admin/ so the two can share a name.
        $files[] = ['path' => "app/Http/Resources/Admin/{$def['model']}Resource.php", 'abs' => app_path("Http/Resources/Admin/{$def['model']}Resource.php"), 'contents' => $this->resource($def)];

        if ($def['factory']) {
            $files[] = ['path' => "database/factories/{$def['model']}Factory.php", 'abs' => database_path("factories/{$def['model']}Factory.php"), 'contents' => $this->factory($def)];
        }

        if ($def['seeder']) {
            $files[] = ['path' => "database/seeders/{$def['model']}Seeder.php", 'abs' => database_path("seeders/{$def['model']}Seeder.php"), 'contents' => $this->seeder($def)];
        }

        $m = $def['model'];
        $extra = [
            ...($def['policy'] ? ["app/Policies/{$m}Policy.php" => $this->policy($def)] : []),
            ...($def['api'] ? [
                "app/Http/Controllers/{$m}Controller.php" => $this->controller($def),
                "app/Http/Requests/Store{$m}Request.php" => $this->request($def, update: false),
                "app/Http/Requests/Update{$m}Request.php" => $this->request($def, update: true),
                "app/Http/Resources/{$m}Resource.php" => $this->jsonResource($def),
            ] : []),
            ...($def['test'] ? ["tests/Feature/{$m}ResourceTest.php" => $this->test($def)] : []),
        ];

        foreach ($extra as $path => $contents) {
            $files[] = ['path' => $path, 'abs' => $this->absolutePath($path), 'contents' => $contents];
        }

        // Files rendered earlier (migrations that ran, say) stay in the manifest, in place, while they still exist.
        $hashes = collect($files)->mapWithKeys(fn ($f) => [$f['path'] => 'sha256:'.hash('sha256', $f['contents'])])->all();
        $earlier = array_filter($this->load($def['model'])['generated'] ?? [], fn ($hash, $path) => isset($hashes[$path]) || is_file($this->absolutePath($path) ?? ''), ARRAY_FILTER_USE_BOTH);
        $generated = [...$earlier, ...$hashes];
        $saved = ['version' => 1, ...$def, 'generated' => $generated];
        $files[] = ['path' => "database/lara-admin/{$def['model']}.json", 'abs' => $this->definitionPath($def['model']), 'contents' => json_encode($saved, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"];

        return $files;
    }

    /**
     * Validates an edit of a saved resource. The model and table stay as they are. When the table
     * already exists (or its create migration was changed by hand), a schema change gets a new
     * alter migration; before that, the create migration is simply rewritten.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function edit(string $model, array $input): array
    {
        $raw = $this->load($model) ?? throw ValidationException::withMessages(['model' => 'That resource is no longer saved.']);
        $old = $this->validate($raw, new: false);
        $input = ['model' => $old['model'], 'table' => $old['table'], 'migration' => $old['migration'], 'alters' => $old['alters']] + $input;
        $new = $this->validate($input, new: false);

        $errors = [];
        $oldFields = collect($old['fields'])->keyBy('id');

        foreach ($new['fields'] as $i => $f) {
            $before = $oldFields->get($f['id']);

            // ponytail: re-pointing a foreign key in place is fiddly per database; remove the field and add a new one instead.
            if ($before && ($before['type'] === 'belongsTo' || $f['type'] === 'belongsTo')
                && [$before['type'], $before['resource'], $before['on_delete']] !== [$f['type'], $f['resource'], $f['on_delete']]) {
                $errors["fields.{$i}.type"] = 'To change a belongs-to link, remove the field and add a new one.';
            }
        }

        foreach (array_diff($new['belongs_to_many'], $old['belongs_to_many']) as $resource) {
            $pivot = $this->pivot($new, $resource)['table'];

            if (! $this->inverse($new, $resource) && Schema::hasTable($pivot)) {
                $errors['belongs_to_many'] = "The {$pivot} table already exists.";
            } elseif ($this->inverse($new, $resource) && ! Schema::hasTable($pivot)) {
                $errors['belongs_to_many'] = "Run {$resource::label()}'s migration first: it creates the {$pivot} table.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $createPath = "database/migrations/{$old['migration']}.php";
        $createEdited = is_file($abs = database_path("migrations/{$old['migration']}.php"))
            && ($raw['generated'][$createPath] ?? null) !== 'sha256:'.hash_file('sha256', $abs);
        $changes = $this->changes($old, $new);

        if ($changes['any'] && ($this->migrated($old) || $createEdited)) {
            $new['alters'][] = ['name' => now()->format('Y_m_d_His')."_change_fields_in_{$new['table']}_table", 'additive' => $changes['additive']];
        }

        return $new;
    }

    /**
     * What writing would do to each file:
     *  - create: it doesn't exist yet;
     *  - unchanged: it already has these contents;
     *  - overwrite: the builder wrote it and nobody has changed it since, so it's safe to replace;
     *  - edited: the builder wrote it, but it was changed by hand since; kept unless you tick it;
     *  - conflict: someone else's file; kept unless you tick it.
     * The saved definition itself is always the builder's to replace.
     *
     * @param  list<array{path: string, abs: string, contents: string}>  $files
     * @return array<string, 'create'|'unchanged'|'overwrite'|'edited'|'conflict'>
     */
    public function plan(array $files): array
    {
        $definition = end($files);
        $manifest = $definition ? ($this->load(basename($definition['path'], '.json'))['generated'] ?? []) : [];

        return collect($files)->mapWithKeys(function ($f) use ($manifest, $definition) {
            if (is_link($f['abs'])) {
                return [$f['path'] => 'conflict'];
            }

            if (! file_exists($f['abs'])) {
                return [$f['path'] => 'create'];
            }

            $current = File::get($f['abs']);

            return [$f['path'] => match (true) {
                $current === $f['contents'] => 'unchanged',
                $f['path'] === $definition['path'], ($manifest[$f['path']] ?? null) === 'sha256:'.hash('sha256', $current) => 'overwrite',
                isset($manifest[$f['path']]) => 'edited',
                default => 'conflict',
            }];
        })->all();
    }

    /**
     * A fingerprint of what writing would do: the new contents and what's on disk now.
     * The preview carries it, so files that change after the preview stop the write.
     */
    public function planHash(array $files): string
    {
        return hash('sha256', collect($files)->map(fn ($f) => $f['path'].':'.hash('sha256', $f['contents']).':'.(is_file($f['abs']) ? hash_file('sha256', $f['abs']) : '-'))->implode("\n"));
    }

    /** What would change in a file that exists, as a unified diff; null when there is nothing to compare. */
    public function diff(array $file): ?string
    {
        // ponytail: sebastian/diff comes with PHPUnit, a dev dependency; without it the preview shows the whole new file.
        if (! is_file($file['abs']) || ! class_exists(Differ::class)) {
            return null;
        }

        return (new Differ(new UnifiedDiffOutputBuilder("--- current\n+++ new\n")))->diff(File::get($file['abs']), $file['contents']);
    }

    /**
     * The SQL the new migration would run, from `migrate --pretend` on a temporary copy.
     * Null when there is no new migration.
     */
    public function sql(array $files): ?string
    {
        $migration = collect($files)->first(fn ($f) => str_starts_with($f['path'], 'database/migrations/'));

        if ($migration === null) {
            return null;
        }

        // A folder per version of the file: the migrator caches each path it has loaded.
        $dir = storage_path('framework/lara-admin-preview/'.hash('sha256', $migration['contents']));
        $path = $dir.'/'.basename($migration['path']);
        $contents = $migration['contents'];

        try {
            File::ensureDirectoryExists($dir);
            File::put($path, $contents);
            Artisan::call('migrate', ['--path' => [$path], '--realpath' => true, '--pretend' => true]);
            $output = Artisan::output();
        } catch (Throwable $e) {
            return 'The SQL could not be worked out: '.$e->getMessage();
        } finally {
            File::deleteDirectory($dir);
        }

        $queries = collect(preg_split('/\R/', $output))->filter(fn ($line) => str_contains($line, '⇂'))->map(fn ($line) => trim(Str::after($line, '⇂')).';');

        return $queries->isNotEmpty() ? $queries->implode("\n") : trim($output);
    }

    /**
     * Writes under one lock: new files, files the builder can safely replace, and the edited or
     * someone-else's files listed in $overwrite. Checks the PHP parses, never writes through a
     * symlink, and puts everything back if one write fails.
     *
     * @param  list<array{path: string, abs: string, contents: string}>  $files
     * @param  list<string>  $overwrite  paths of edited or conflicting files to replace anyway
     * @return array{written: list<string>, kept: list<string>}
     *
     * @throws RuntimeException
     */
    public function write(array $files, array $overwrite = []): array
    {
        $lock = Cache::lock('lara-admin-builder', 120);

        if (! $lock->get()) {
            throw new RuntimeException('Another resource is being generated. Try again in a minute.');
        }

        try {
            $plan = $this->plan($files);
            $writes = array_values(array_filter($files, fn ($f) => in_array($plan[$f['path']], ['create', 'overwrite'], true)
                || (in_array($plan[$f['path']], ['edited', 'conflict'], true) && in_array($f['path'], $overwrite, true))));

            foreach ($writes as $file) {
                $this->assertWritable($file);
            }

            $before = [];

            try {
                foreach ($writes as $file) {
                    $before[$file['abs']] = is_file($file['abs']) ? File::get($file['abs']) : null;
                    File::replace($file['abs'], $file['contents']);

                    if (function_exists('opcache_invalidate')) {
                        opcache_invalidate($file['abs'], true);
                    }
                }
            } catch (Throwable $e) {
                foreach ($before as $abs => $contents) {
                    $contents === null ? File::delete($abs) : File::put($abs, $contents);
                }

                throw $e;
            }

            $kept = array_keys(array_filter($plan, fn ($status, $path) => in_array($status, ['edited', 'conflict'], true) && ! in_array($path, $overwrite, true), ARRAY_FILTER_USE_BOTH));
            Log::info('lara-admin.builder: wrote files', ['user' => auth()->id(), 'kept' => $kept, 'files' => collect($writes)->mapWithKeys(fn ($f) => [$f['path'] => hash('sha256', $f['contents'])])->all()]);

            return ['written' => array_column($writes, 'path'), 'kept' => $kept];
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs this definition's pending migrations, never the app's other ones. Migrations that change or
     * remove columns are left to you: review them, then run `php artisan migrate`.
     *
     * @return string|null null when they all ran, otherwise what went wrong
     */
    public function migrate(array $def): ?string
    {
        $pending = $this->pending($def);

        if ($pending === []) {
            return null;
        }

        if (! $this->runnable($def)) {
            return 'database/migrations/'.collect($def['alters'])->whereIn('name', $pending)->where('additive', false)->first()['name'].'.php changes or removes columns, so it is not run from here. Review it, then run php artisan migrate.';
        }

        try {
            Artisan::call('migrate', ['--path' => array_map(fn ($name) => database_path("migrations/{$name}.php"), $pending), '--realpath' => true, '--isolated' => true]);
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            $output = $e->getMessage();
        }

        // --isolated exits 0 without migrating when another run holds the lock, so check the migrations table instead.
        $left = $this->pending($def);
        Log::info('lara-admin.builder: migrate', ['user' => auth()->id(), 'migrations' => $pending, 'not_run' => $left]);

        return $left === [] ? null : ($output !== '' ? $output : 'The migration did not run.');
    }

    /** Whether the create migration has run. */
    public function migrated(array $def): bool
    {
        return ! in_array($def['migration'], $this->pending($def), true);
    }

    /** @return list<string> this definition's migrations that haven't run, oldest first */
    public function pending(array $def): array
    {
        $repository = app('migration.repository');
        $ran = $repository->repositoryExists() ? $repository->getRan() : [];

        return array_values(array_diff([$def['migration'], ...array_column($def['alters'] ?? [], 'name')], $ran));
    }

    /** Whether the page may run the pending migrations: only the create migration and additive changes. */
    public function runnable(array $def): bool
    {
        return collect($def['alters'] ?? [])->whereIn('name', $this->pending($def))->every(fn ($a) => $a['additive']);
    }

    /**
     * Removes a resource: out of the menu first, then the files the builder made and nobody changed.
     * With $dropTable, the table goes too: rolled back when its migrations are the latest batch,
     * otherwise through a new drop migration for you to review and run. Without it, the table and
     * the migrations that ran stay. Migrations that never ran are always removed.
     *
     * @return array{deleted: list<string>, kept: list<string>, dropMigration: ?string}
     */
    public function delete(array $def, bool $dropTable): array
    {
        $lock = Cache::lock('lara-admin-builder', 120);

        if (! $lock->get()) {
            throw new RuntimeException('Another resource is being generated. Try again in a minute.');
        }

        try {
            $class = $this->resourceClass($def);
            self::unregister($class);
            config(['lara-admin.resources' => array_values(array_diff(config('lara-admin.resources', []), [$class]))]);

            // The definition may be stale or edited by hand, so only well-formed migration names become paths.
            $def['alters'] = array_values(array_filter((array) ($def['alters'] ?? []), fn ($a) => is_array($a) && preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+$/', (string) ($a['name'] ?? ''))));
            $migrations = array_values(array_filter([(string) ($def['migration'] ?? ''), ...array_column($def['alters'], 'name')], fn ($name) => (bool) preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+$/', $name)));
            $ran = array_values(array_diff($migrations, $this->pending(['migration' => $migrations[0] ?? '', 'alters' => $def['alters']])));
            $dropMigration = null;

            if ($dropTable && $ran !== [] && preg_match(self::NAME_PATTERN, (string) ($def['table'] ?? ''))) {
                try {
                    // Refused when destructive commands are prohibited, and only touches the latest batch.
                    Artisan::call('migrate:rollback', ['--path' => array_map(fn ($name) => database_path("migrations/{$name}.php"), $ran), '--realpath' => true]);
                } catch (Throwable) {
                }

                $ran = array_values(array_diff($migrations, $this->pending(['migration' => $migrations[0] ?? '', 'alters' => $def['alters']])));

                if ($ran !== []) {
                    $dropMigration = now()->format('Y_m_d_His')."_drop_{$def['table']}_table";
                    $file = ['path' => "database/migrations/{$dropMigration}.php", 'abs' => database_path("migrations/{$dropMigration}.php"), 'contents' => $this->dropMigration($def)];
                    $this->assertWritable($file);
                    File::put($file['abs'], $file['contents']);
                }
            }

            $deleted = [];
            $kept = [];

            foreach ($this->load($def['model'])['generated'] ?? [] as $path => $hash) {
                $abs = $this->absolutePath($path);
                $isRanMigration = collect($ran)->contains(fn ($name) => $path === "database/migrations/{$name}.php");

                if ($abs === null || $isRanMigration || ! is_file($abs) || is_link($abs)) {
                    continue;
                }

                if ($hash === 'sha256:'.hash_file('sha256', $abs)) {
                    File::delete($abs);
                    $deleted[] = $path;
                } else {
                    $kept[] = $path;
                }
            }

            File::delete($this->definitionPath($def['model']));
            Log::info('lara-admin.builder: delete', ['user' => auth()->id(), 'model' => $def['model'], 'deleted' => $deleted, 'kept' => $kept, 'drop_migration' => $dropMigration]);

            return ['deleted' => $deleted, 'kept' => $kept, 'dropMigration' => $dropMigration];
        } finally {
            $lock->release();
        }
    }

    /**
     * Adds the Resource to config/lara-admin.php once its table exists. Earlier would break the panel:
     * every page builds every configured resource, and the first one is the home page.
     */
    public function activate(array $def): bool
    {
        $class = $this->resourceClass($def);

        if (! Schema::hasTable($def['table']) || ! self::register($class)) {
            return false;
        }

        config(['lara-admin.resources' => array_values(array_unique([...config('lara-admin.resources', []), $class]))]);

        return true;
    }

    /** Adds a class to the 'resources' list in config/lara-admin.php. False when the list can't be found. */
    public static function register(string $resource): bool
    {
        // Checked on the loaded config, so an imported `UserResource::class` counts too.
        if (in_array($resource, config('lara-admin.resources', []), true)) {
            return true;
        }

        $config = config_path('lara-admin.php');
        $contents = File::exists($config) ? File::get($config) : '';

        // ponytail: stops at the first "]", so a resources list holding arrays isn't understood; the caller then says to add it by hand.
        $updated = preg_replace_callback("/('resources'\\s*=>\\s*\\[)(.*?)(\\])/s", function (array $m) use ($resource) {
            $items = array_filter(array_map('trim', explode(',', $m[2])));
            $items[] = $resource.'::class';

            return $m[1]."\n        ".implode(",\n        ", $items).",\n    ".$m[3];
        }, $contents, 1, $count);

        if ($count !== 1) {
            return false;
        }

        self::putConfig($config, $updated);

        return true;
    }

    /**
     * Writes config/lara-admin.php and drops PHP's cached copy, so the very next request
     * (the redirect to the new resource) reads the new list instead of a 404.
     */
    private static function putConfig(string $path, string $contents): void
    {
        File::put($path, $contents);

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /** Takes a class out of the 'resources' list in config/lara-admin.php. False when the list can't be found. */
    public static function unregister(string $resource): bool
    {
        $config = config_path('lara-admin.php');
        $contents = File::exists($config) ? File::get($config) : '';
        $short = class_basename($resource);

        if (! str_contains($contents, "{$short}::class")) {
            return true;
        }

        $contents = str_replace("use {$resource};\n", '', $contents);

        $updated = preg_replace_callback("/('resources'\\s*=>\\s*\\[)(.*?)(\\])/s", function (array $m) use ($resource, $short) {
            $items = array_filter(array_map('trim', explode(',', $m[2])), fn ($item) => ! in_array($item, ['', "{$resource}::class", "\\{$resource}::class", "{$short}::class"], true));

            return $items ? $m[1]."\n        ".implode(",\n        ", $items).",\n    ".$m[3] : $m[1].$m[3];
        }, $contents, 1, $count);

        if ($count !== 1) {
            return false;
        }

        self::putConfig($config, $updated);

        return true;
    }

    /** The saved definition for a model, or null. The name is checked before it becomes a path. */
    public function load(string $model): ?array
    {
        if (! preg_match(self::MODEL_PATTERN, $model) || ! File::exists($path = $this->definitionPath($model))) {
            return null;
        }

        return json_decode(File::get($path), true) ?: null;
    }

    /**
     * Saved definitions for the builder page, newest first.
     *
     * @return list<array{model: string, table: string, migrated: bool, pending: int, runnable: bool, live: bool, url: ?string}>
     */
    public function saved(): array
    {
        return collect(File::glob(database_path('lara-admin/*.json')))
            ->sortByDesc(fn ($path) => File::lastModified($path))
            ->map(fn ($path) => $this->load(basename($path, '.json')))
            ->filter(fn ($def) => is_array($def) && isset($def['model'], $def['table'], $def['migration']))
            ->map(function (array $def) {
                $live = in_array($this->resourceClass($def), config('lara-admin.resources', []), true);

                $def['alters'] ??= [];

                return [
                    'model' => $def['model'],
                    'table' => $def['table'],
                    'migrated' => $this->migrated($def),
                    'pending' => count($this->pending($def)),
                    'runnable' => $this->runnable($def),
                    'live' => $live,
                    'url' => $live ? route('lara-admin.index', $this->uriKey($def['model'])) : null,
                ];
            })
            ->values()->all();
    }

    public function resourceClass(array $def): string
    {
        return 'App\\Http\\Resources\\Admin\\'.$def['model'].'Resource';
    }

    public function uriKey(string $model): string
    {
        return Str::kebab(Str::plural($model));
    }

    /** The route line to paste for the API controller; the builder never edits route files. */
    public function apiRoute(array $def): string
    {
        return "Route::apiResource('{$this->uriKey($def['model'])}', \\App\\Http\\Controllers\\{$def['model']}Controller::class);";
    }

    private function definitionPath(string $model): string
    {
        return database_path("lara-admin/{$model}.json");
    }

    /** The saved shape: defaults filled in, and options that don't apply to a field's type dropped. */
    private function normalize(array $data): array
    {
        $model = (string) ($data['model'] ?? '');
        $table = ($data['table'] ?? '') !== '' && isset($data['table']) ? $data['table'] : Str::snake(Str::pluralStudly($model));

        return [
            'model' => $model,
            'table' => $table,
            'icon' => ($data['icon'] ?? '') ?: 'database',
            'label' => ($data['label'] ?? '') !== '' && isset($data['label']) ? $data['label'] : null,
            'timestamps' => (bool) ($data['timestamps'] ?? false),
            'soft_deletes' => (bool) ($data['soft_deletes'] ?? false),
            'factory' => (bool) ($data['factory'] ?? false),
            // A seeder fills the table through the factory, so it needs one.
            'seeder' => (bool) ($data['factory'] ?? false) && (bool) ($data['seeder'] ?? false),
            'policy' => (bool) ($data['policy'] ?? false),
            'api' => (bool) ($data['api'] ?? false),
            'test' => (bool) ($data['test'] ?? false),
            // Resource classes. Has-many needs nothing in this table; belongs-to-many adds a pivot table.
            'has_many' => array_values(array_unique(array_map('strval', (array) ($data['has_many'] ?? [])))),
            'belongs_to_many' => array_values(array_unique(array_map('strval', (array) ($data['belongs_to_many'] ?? [])))),
            'migration' => ($data['migration'] ?? null) ?: now()->format('Y_m_d_His')."_create_{$table}_table",
            // Later changes to the table, oldest first. "additive" ones only add columns, so the page may run them.
            'alters' => array_values(array_map(fn ($a) => ['name' => (string) $a['name'], 'additive' => (bool) ($a['additive'] ?? false)], (array) ($data['alters'] ?? []))),
            'fields' => array_values(array_map(function ($f) {
                $type = $f['type'] ?? 'text';
                $onDelete = $type === 'belongsTo' ? (($f['on_delete'] ?? null) ?: 'null') : null;

                return [
                    // Stable across edits, so a renamed field isn't mistaken for a removed one and a new one.
                    // Fields saved before ids existed get one from their name.
                    'id' => ($f['id'] ?? null) ?: substr(md5((string) ($f['name'] ?? '')), 0, 8),
                    'name' => (string) ($f['name'] ?? ''),
                    'type' => $type,
                    'length' => in_array($type, self::LENGTH_TYPES, true) ? ((int) ($f['length'] ?? 0) ?: 255) : null,
                    'kind' => $type === 'number' ? (($f['kind'] ?? null) ?: 'integer') : null,
                    // Uploads start empty, and "set null on delete" needs a column that can be null.
                    'nullable' => in_array($type, ['image', 'file'], true) || $onDelete === 'null' || (bool) ($f['nullable'] ?? false),
                    'default' => in_array($type, self::DEFAULT_TYPES, true) && ($f['default'] ?? '') !== '' && isset($f['default']) ? (string) $f['default'] : null,
                    'unique' => in_array($type, self::UNIQUE_TYPES, true) && (bool) ($f['unique'] ?? false),
                    'index' => in_array($type, self::INDEX_TYPES, true) && (bool) ($f['index'] ?? false),
                    'min' => in_array($type, ['text', 'textarea', 'number'], true) && isset($f['min']) && $f['min'] !== '' ? (int) $f['min'] : null,
                    'max' => in_array($type, ['text', 'textarea', 'number'], true) && isset($f['max']) && $f['max'] !== '' ? (int) $f['max'] : null,
                    'format' => $type === 'text' ? (($f['format'] ?? null) ?: null) : null,
                    'options' => $type === 'select' ? trim((string) ($f['options'] ?? '')) : null,
                    'resource' => $type === 'belongsTo' ? (($f['resource'] ?? null) ?: null) : null,
                    'on_delete' => $onDelete,
                    'on_index' => (bool) ($f['on_index'] ?? false),
                    'on_form' => (bool) ($f['on_form'] ?? false),
                ];
            }, (array) ($data['fields'] ?? []))),
        ];
    }

    /** Checks the patterns can't: reserved names, clashes, and values that must match their field. */
    private function check(ValidatorInstance $v, array $def, bool $new): void
    {
        if (in_array(strtolower($def['model']), self::RESERVED_CLASSES, true)) {
            $v->errors()->add('model', "{$def['model']} is a reserved word in PHP or the panel. Choose another name.");
        }

        if (in_array($this->uriKey($def['model']), self::RESERVED_KEYS, true)) {
            $v->errors()->add('model', 'The panel already uses that address. Choose another name.');
        }

        if (! str_ends_with($def['migration'], "_create_{$def['table']}_table")) {
            $v->errors()->add('migration', 'The migration name must match the table.');
        }

        if ($new) {
            if (File::exists($this->definitionPath($def['model']))) {
                $v->errors()->add('model', "{$def['model']} was already built. Open it from Built resources to change it.");
            } elseif (collect(config('lara-admin.resources', []))->contains(fn ($c) => $c::uriKey() === $this->uriKey($def['model']))) {
                $v->errors()->add('model', 'The panel already has a resource at that address.');
            }

            if (Schema::hasTable($def['table'])) {
                $v->errors()->add('table', "The {$def['table']} table already exists. Use php artisan admin:resource for existing tables.");
            }

            foreach ($def['belongs_to_many'] as $resource) {
                if (Schema::hasTable($pivot = $this->pivot($def, $resource)['table'])) {
                    $v->errors()->add('belongs_to_many', "The {$pivot} table already exists.");
                }
            }
        }

        $methods = collect($def['fields'])->where('type', 'belongsTo')->map(fn ($f) => Str::camel(Str::beforeLast($f['name'], '_id')));

        foreach (['has_many' => 'Has many', 'belongs_to_many' => 'Belongs to many'] as $key => $label) {
            foreach ($def[$key] as $resource) {
                $related = $resource::$model;
                $method = $this->relationMethod($resource);

                if ($methods->contains($method) || method_exists(Model::class, $method)) {
                    $v->errors()->add($key, "{$label} {$resource::label()} would add a {$method}() method, which is already taken.");
                }

                $methods->push($method);

                if ($key === 'has_many' && ! Schema::hasColumn((new $related)->getTable(), $fk = Str::snake($def['model']).'_id')) {
                    $v->errors()->add($key, "{$resource::label()} needs a {$fk} column first: add a belongs-to field to it.");
                }

                if ($key === 'belongs_to_many' && ltrim($related, '\\') === "App\\Models\\{$def['model']}") {
                    $v->errors()->add($key, 'A resource cannot belong to many of itself here.');
                }
            }
        }

        foreach ($def['fields'] as $i => $f) {
            $key = "fields.{$i}";
            $relation = Str::camel(Str::beforeLast($f['name'], '_id'));

            if (in_array($f['name'], self::RESERVED_COLUMNS, true)) {
                $v->errors()->add("{$key}.name", "{$f['name']} is reserved. Choose another name.");
            }

            if ($f['type'] === 'belongsTo') {
                if (! str_ends_with($f['name'], '_id')) {
                    $v->errors()->add("{$key}.name", 'A belongs-to field is named after the related record, ending in _id: category_id.');
                } elseif (method_exists(Model::class, $relation) || in_array(strtolower($relation), self::RESERVED_CLASSES, true)) {
                    $v->errors()->add("{$key}.name", "The relation would be called {$relation}(), which Eloquent already uses. Choose another name.");
                }

                if ($f['resource'] === null) {
                    $v->errors()->add("{$key}.resource", 'Choose the resource it belongs to.');
                }
            }

            if ($f['type'] === 'select' && $this->options($f) === []) {
                $v->errors()->add("{$key}.options", 'Add at least one option, one per line.');
            }

            if ($f['default'] !== null) {
                $badDefault = match ($f['type']) {
                    'number' => ! is_numeric($f['default']) ? 'The default must be a number.' : null,
                    'boolean' => ! in_array($f['default'], ['0', '1'], true) ? 'The default must be 0 or 1.' : null,
                    'select' => ! array_key_exists($f['default'], $this->options($f)) ? 'The default must be one of the option values.' : null,
                    default => null,
                };

                if ($badDefault) {
                    $v->errors()->add("{$key}.default", $badDefault);
                }
            }

            if ($f['min'] !== null && $f['max'] !== null && $f['min'] > $f['max']) {
                $v->errors()->add("{$key}.max", 'The maximum must be at least the minimum.');
            }
        }
    }

    /**
     * Select options from "value=Label" lines. A line with no "=" uses its value as the label.
     *
     * @return array<string, string>
     */
    private function options(array $f): array
    {
        return collect(preg_split('/\R/', (string) $f['options']))
            ->map(fn ($line) => trim($line))->filter(fn ($line) => $line !== '' && trim(Str::before($line, '=')) !== '')
            ->mapWithKeys(fn ($line) => [trim(Str::before($line, '=')) => str_contains($line, '=') && trim(Str::after($line, '=')) !== '' ? trim(Str::after($line, '=')) : Str::headline(trim($line))])
            ->all();
    }

    /** @throws RuntimeException when the code doesn't parse or the target is a symlink */
    private function assertWritable(array $file): void
    {
        if (str_ends_with($file['path'], '.php')) {
            try {
                token_get_all($file['contents'], TOKEN_PARSE);
            } catch (ParseError $e) {
                throw new RuntimeException("{$file['path']} would not be valid PHP: {$e->getMessage()}", previous: $e);
            }
        }

        $dir = dirname($file['abs']);
        File::ensureDirectoryExists($dir);

        // ponytail: checks the file and its folder only; every generated file sits directly in its base folder.
        if (is_link($file['abs']) || is_link($dir)) {
            throw new RuntimeException("{$file['path']} or its folder is a symlink, so it was not written.");
        }
    }

    /** A manifest path back to a file, only inside the folders the builder writes to. */
    private function absolutePath(string $path): ?string
    {
        // app/LaraAdmin stays allowed so resources built before the move can still be deleted.
        if (! preg_match('#^(app/(Models|LaraAdmin|Policies|Http/(Controllers|Requests|Resources|Resources/Admin))|database/(migrations|factories|seeders)|tests/Feature)/[A-Za-z0-9_]+\.php$#', $path)) {
            return null;
        }

        // tests/ sits beside app/, so it follows app_path() (and a test's sandbox) rather than base_path().
        return match (strtok($path, '/')) {
            'app' => app_path(substr($path, 4)),
            'database' => database_path(substr($path, 9)),
            default => dirname(app_path()).'/'.$path,
        };
    }

    /**
     * What an edit changes in the table, matching fields by id.
     *
     * @return array{added: list<array>, removed: list<array>, renamed: list<array{0: array, 1: array}>, changed: list<array{0: array, 1: array}>, indexes: list<array{0: array, 1: array}>, timestamps: ?bool, softDeletes: ?bool, any: bool, additive: bool}
     */
    private function changes(array $old, array $new): array
    {
        $before = collect($old['fields'])->keyBy('id');
        $after = collect($new['fields'])->keyBy('id');
        $column = fn ($f) => [$f['type'], $f['length'], $f['kind'], $f['nullable'], $f['default']];
        $pairs = $after->intersectByKeys($before)->map(fn ($f, $id) => [$before[$id], $f])->values();

        $c = [
            'added' => $after->diffKeys($before)->values()->all(),
            'removed' => $before->diffKeys($after)->values()->all(),
            'renamed' => $pairs->filter(fn ($p) => $p[0]['name'] !== $p[1]['name'])->values()->all(),
            'changed' => $pairs->filter(fn ($p) => $column($p[0]) !== $column($p[1]))->values()->all(),
            'indexes' => $pairs->filter(fn ($p) => [$p[0]['unique'], $p[0]['index']] !== [$p[1]['unique'], $p[1]['index']])->values()->all(),
            'timestamps' => $old['timestamps'] === $new['timestamps'] ? null : $new['timestamps'],
            'softDeletes' => $old['soft_deletes'] === $new['soft_deletes'] ? null : $new['soft_deletes'],
            // A pivot the other side lists too is shared: it is neither created nor dropped from here.
            'pivotsAdded' => array_values(array_filter(array_diff($new['belongs_to_many'] ?? [], $old['belongs_to_many'] ?? []), fn ($r) => ! $this->inverse($new, $r))),
            'pivotsRemoved' => array_values(array_filter(array_diff($old['belongs_to_many'] ?? [], $new['belongs_to_many'] ?? []), fn ($r) => ! $this->inverse($old, $r))),
        ];

        $c['table'] = $c['added'] || $c['removed'] || $c['renamed'] || $c['changed'] || $c['indexes'] || $c['timestamps'] !== null || $c['softDeletes'] !== null;
        $c['any'] = $c['table'] || $c['pivotsAdded'] || $c['pivotsRemoved'];
        $c['additive'] = ! $c['removed'] && ! $c['renamed'] && ! $c['changed'] && ! $c['indexes'] && $c['timestamps'] !== false && $c['softDeletes'] !== false && ! $c['pivotsRemoved'];

        return $c;
    }

    /**
     * The migration for an edit. up() drops, renames, changes, then adds; down() undoes it from the
     * old definition. A changed column is restated in full with change(), which keeps nothing unsaid.
     */
    private function alterMigration(array $old, array $new): string
    {
        $c = $this->changes($old, $new);
        $e = fn ($v) => var_export($v, true);
        $up = [];
        $down = [];

        foreach ($c['removed'] as $f) {
            array_push($up, ...$this->dropColumn($f));
        }

        foreach ($c['renamed'] as [$was, $now]) {
            $up[] = "\$table->renameColumn({$e($was['name'])}, {$e($now['name'])});";
        }

        foreach ($c['indexes'] as [$was, $now]) {
            array_push($up, ...$this->indexChange($was, $now, $now['name']));
        }

        foreach ($c['changed'] as [$was, $now]) {
            $up[] = '$table->'.$this->column($now, $new, change: true).';';
        }

        foreach ($c['added'] as $f) {
            // ponytail: a column added to a table that may hold rows needs a default or NULL (SQLite insists), so a
            // required field without a default is nullable in the database; the form still requires it.
            $fitsExistingRows = $f['nullable'] || $f['default'] !== null || $f['type'] === 'boolean';
            $up[] = '$table->'.$this->column($fitsExistingRows ? $f : ['nullable' => true] + $f, $new).';';
        }

        if ($c['timestamps'] !== null) {
            $up[] = $c['timestamps'] ? '$table->timestamps();' : '$table->dropTimestamps();';
            $down[] = $c['timestamps'] ? '$table->dropTimestamps();' : '$table->timestamps();';
        }

        if ($c['softDeletes'] !== null) {
            $up[] = $c['softDeletes'] ? '$table->softDeletes();' : '$table->dropSoftDeletes();';
            $down[] = $c['softDeletes'] ? '$table->dropSoftDeletes();' : '$table->softDeletes();';
        }

        foreach ($c['added'] as $f) {
            array_push($down, ...$this->dropColumn($f));
        }

        foreach ($c['changed'] as [$was, $now]) {
            $down[] = '$table->'.$this->column(['name' => $now['name']] + $was, $old, change: true).';';
        }

        foreach ($c['indexes'] as [$was, $now]) {
            array_push($down, ...$this->indexChange($now, $was, $now['name']));
        }

        foreach ($c['renamed'] as [$was, $now]) {
            $down[] = "\$table->renameColumn({$e($now['name'])}, {$e($was['name'])});";
        }

        foreach ($c['removed'] as $f) {
            $down[] = '$table->'.$this->column($f, $old).';';
        }

        $table = $e($new['table']);
        $block = fn (array $lines) => $c['table'] ? ["        Schema::table({$table}, function (Blueprint \$table) {\n".implode("\n", array_map(fn ($line) => "            {$line}", $lines))."\n        });"] : [];
        $upBody = implode("\n\n", [
            ...array_map(fn ($r) => '        Schema::dropIfExists('.$e($this->pivot($old, $r)['table']).');', $c['pivotsRemoved']),
            ...$block($up),
            ...array_map(fn ($r) => $this->pivot($new, $r)['create'], $c['pivotsAdded']),
        ]);
        $downBody = implode("\n\n", [
            ...array_map(fn ($r) => '        Schema::dropIfExists('.$e($this->pivot($new, $r)['table']).');', $c['pivotsAdded']),
            ...$block($down),
            ...array_map(fn ($r) => $this->pivot($old, $r)['create'], $c['pivotsRemoved']),
        ]);

        return <<<PHP
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            /**
             * Run the migrations.
             */
            public function up(): void
            {
        {$upBody}
            }

            /**
             * Reverse the migrations.
             */
            public function down(): void
            {
        {$downBody}
            }
        };

        PHP;
    }

    /** @return list<string> the lines that drop a column, its foreign key and index first */
    private function dropColumn(array $f): array
    {
        $name = var_export($f['name'], true);

        return [
            ...($f['type'] === 'belongsTo' ? ["\$table->dropForeign([{$name}]);"] : []),
            ...($f['unique'] ? ["\$table->dropUnique([{$name}]);"] : ($f['index'] ? ["\$table->dropIndex([{$name}]);"] : [])),
            "\$table->dropColumn({$name});",
        ];
    }

    /** @return list<string> the lines that turn one column's unique/index setting into another's */
    private function indexChange(array $from, array $to, string $column): array
    {
        $name = var_export($column, true);
        $lines = [];

        if ($from['unique'] && ! $to['unique']) {
            $lines[] = "\$table->dropUnique([{$name}]);";
        } elseif ($from['index'] && ! $from['unique'] && ! ($to['index'] && ! $to['unique'])) {
            $lines[] = "\$table->dropIndex([{$name}]);";
        }

        if ($to['unique'] && ! $from['unique']) {
            $lines[] = "\$table->unique({$name});";
        } elseif ($to['index'] && ! $to['unique'] && ! ($from['index'] && ! $from['unique'])) {
            $lines[] = "\$table->index({$name});";
        }

        return $lines;
    }

    private function dropMigration(array $def): string
    {
        $pivots = collect($def['belongs_to_many'] ?? [])->filter(fn ($r) => in_array($r, config('lara-admin.resources', []), true))
            ->map(fn ($r) => '        Schema::dropIfExists('.var_export($this->pivot($def, $r)['table'], true).");\n")->implode('');
        $table = var_export($def['table'], true);

        return <<<PHP
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Support\Facades\Schema;

        /*
         * Written by the Resource builder when its resource was deleted. Running it deletes the table
         * and every record in it. To bring the table back, roll this back and restore it from a backup.
         */
        return new class extends Migration
        {
            /**
             * Run the migrations.
             */
            public function up(): void
            {
        {$pivots}        Schema::dropIfExists({$table});
            }
        };

        PHP;
    }

    /**
     * The pivot table for a belongs-to-many, named and keyed the way Eloquent expects by default.
     *
     * @return array{table: string, create: string}
     */
    private function pivot(array $def, string $resource): array
    {
        $related = $resource::$model;
        $keys = [Str::snake($def['model']) => $def['table'], Str::snake(class_basename($related)) => (new $related)->getTable()];
        ksort($keys);
        $table = implode('_', array_keys($keys));
        $e = fn ($v) => var_export($v, true);
        $columns = collect($keys)->map(fn ($t, $segment) => "            \$table->foreignId({$e($segment.'_id')})->constrained({$e($t)})->cascadeOnDelete();")->implode("\n");
        $primary = collect(array_keys($keys))->map(fn ($segment) => $e($segment.'_id'))->implode(', ');

        return ['table' => $table, 'create' => "        Schema::create({$e($table)}, function (Blueprint \$table) {\n{$columns}\n            \$table->primary([{$primary}]);\n        });"];
    }

    /**
     * True when the related resource's saved definition lists this one as belongs-to-many too:
     * the reverse side of a link that already has its pivot table, so it shares that table.
     */
    private function inverse(array $def, string $resource): bool
    {
        $other = $this->load(class_basename($resource::$model)) ?? [];

        return in_array($this->resourceClass($def), $other['belongs_to_many'] ?? [], true);
    }

    /** posts() for a has-many or belongs-to-many of PostResource. */
    private function relationMethod(string $resource): string
    {
        return Str::camel(Str::plural(class_basename($resource::$model)));
    }

    private function migration(array $def): string
    {
        $columns = collect($def['fields'])->map(fn ($f) => '            $table->'.$this->column($f, $def).';')->all();
        $lines = implode("\n", ['            $table->id();', ...$columns, ...($def['timestamps'] ? ['            $table->timestamps();'] : []), ...($def['soft_deletes'] ? ['            $table->softDeletes();'] : [])]);
        $table = var_export($def['table'], true);
        $pivots = collect($def['belongs_to_many'])->map(fn ($r) => $this->pivot($def, $r));
        $createPivots = $pivots->map(fn ($p) => "\n\n".$p['create'])->implode('');
        $dropPivots = $pivots->map(fn ($p) => '        Schema::dropIfExists('.var_export($p['table'], true).");\n")->implode('');

        return <<<PHP
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            /**
             * Run the migrations.
             */
            public function up(): void
            {
                Schema::create({$table}, function (Blueprint \$table) {
        {$lines}
                });{$createPivots}
            }

            /**
             * Reverse the migrations.
             */
            public function down(): void
            {
        {$dropPivots}        Schema::dropIfExists({$table});
            }
        };

        PHP;
    }

    /** One Blueprint call: type, nullable, default, unique or index, then the foreign key. */
    private function column(array $f, array $def, bool $change = false): string
    {
        $name = var_export($f['name'], true);
        $length = $f['length'] !== null && $f['length'] !== 255 ? ", {$f['length']}" : '';

        $code = match ($f['type']) {
            'text', 'email', 'select' => "string({$name}{$length})",
            'number' => match ($f['kind']) {
                'decimal' => "decimal({$name}, 10, 2)",
                'bigInteger' => "bigInteger({$name})",
                default => "integer({$name})",
            },
            'boolean' => "boolean({$name})",
            'textarea' => "text({$name})",
            'date' => "date({$name})",
            'belongsTo' => "foreignId({$name})",
            default => "string({$name})",
        };

        if ($f['nullable']) {
            $code .= '->nullable()';
        }

        if ($f['type'] === 'boolean') {
            $code .= '->default('.var_export($f['default'] === '1', true).')';
        } elseif ($f['default'] !== null) {
            $code .= '->default('.var_export($this->typedDefault($f), true).')';
        }

        // change() leaves indexes alone, and foreign keys are never changed in place.
        if ($change) {
            return $code.'->change()';
        }

        if ($f['unique']) {
            $code .= '->unique()';
        } elseif ($f['index']) {
            $code .= '->index()';
        }

        if ($f['type'] === 'belongsTo') {
            $related = new ($f['resource']::$model);
            $code .= '->constrained('.var_export($related->getTable(), true).')'.match ($f['on_delete']) {
                'cascade' => '->cascadeOnDelete()',
                'restrict' => '->restrictOnDelete()',
                default => '->nullOnDelete()',
            };
        }

        return $code;
    }

    private function typedDefault(array $f): string|int|float
    {
        if ($f['type'] !== 'number') {
            return $f['default'];
        }

        return $f['kind'] === 'decimal' ? (float) $f['default'] : (int) $f['default'];
    }

    private function model(array $def): string
    {
        $m = $def['model'];
        $e = fn ($v) => var_export($v, true);
        $fields = collect($def['fields']);
        $uses = ['Illuminate\\Database\\Eloquent\\Attributes\\Fillable', 'Illuminate\\Database\\Eloquent\\Model'];
        $attributes = ['#[Fillable(['.$fields->map(fn ($f) => $e($f['name']))->implode(', ').'])]'];
        $passwords = $fields->where('type', 'password');

        if ($passwords->isNotEmpty()) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\Attributes\\Hidden';
            $attributes[] = '#[Hidden(['.$passwords->map(fn ($f) => $e($f['name']))->implode(', ').'])]';
        }

        $customTable = $def['table'] !== Str::snake(Str::pluralStudly($m));

        if ($customTable || ! $def['timestamps']) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\Attributes\\Table';
            $args = [...($customTable ? [$e($def['table'])] : []), ...($def['timestamps'] ? [] : ['timestamps: false'])];
            $attributes[] = '#[Table('.implode(', ', $args).')]';
        }

        if ($def['policy']) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\Attributes\\UsePolicy';
            $uses[] = "App\\Policies\\{$m}Policy";
            $attributes[] = "#[UsePolicy({$m}Policy::class)]";
        }

        $body = [];
        $traits = [];

        if ($def['factory']) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\Factories\\HasFactory';
            $uses[] = "Database\\Factories\\{$m}Factory";
            $traits[] = 'HasFactory';
        }

        if ($def['soft_deletes']) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\SoftDeletes';
            $traits[] = 'SoftDeletes';
        }

        if ($traits) {
            $body[] = ($def['factory'] ? "    /** @use HasFactory<{$m}Factory> */\n" : '').'    use '.implode(', ', $traits).';';
        }

        $casts = $fields->mapWithKeys(fn ($f) => [$f['name'] => match ($f['type']) {
            'number' => $f['kind'] === 'decimal' ? 'decimal:2' : 'integer',
            'boolean' => 'boolean',
            'date' => 'date',
            'password' => 'hashed',
            default => null,
        }])->filter();

        if ($casts->isNotEmpty()) {
            $list = $casts->map(fn ($cast, $name) => "            {$e($name)} => {$e($cast)},")->implode("\n");
            $body[] = <<<PHP
                /**
                 * Get the attributes that should be cast.
                 *
                 * @return array<string, string>
                 */
                protected function casts(): array
                {
                    return [
            {$list}
                    ];
                }
            PHP;
        }

        foreach ($fields->where('type', 'belongsTo') as $f) {
            $uses[] = 'Illuminate\\Database\\Eloquent\\Relations\\BelongsTo';
            $related = $this->short($f['resource']::$model, 'App\\Models', $uses);
            $method = Str::camel(Str::beforeLast($f['name'], '_id'));
            $body[] = <<<PHP
                /** @return BelongsTo<{$related}, \$this> */
                public function {$method}(): BelongsTo
                {
                    return \$this->belongsTo({$related}::class, {$e($f['name'])});
                }
            PHP;
        }

        foreach (['has_many' => ['HasMany', 'hasMany'], 'belongs_to_many' => ['BelongsToMany', 'belongsToMany']] as $key => [$type, $call]) {
            foreach ($def[$key] as $resource) {
                $uses[] = "Illuminate\\Database\\Eloquent\\Relations\\{$type}";
                $related = $this->short($resource::$model, 'App\\Models', $uses);
                $body[] = <<<PHP
                    /** @return {$type}<{$related}, \$this> */
                    public function {$this->relationMethod($resource)}(): {$type}
                    {
                        return \$this->{$call}({$related}::class);
                    }
                PHP;
            }
        }

        $uses = collect($uses)->unique()->sort()->map(fn ($u) => "use {$u};")->implode("\n");
        $attributes = implode("\n", $attributes);
        $body = $body ? implode("\n\n", $body) : '    //';

        return <<<PHP
        <?php

        namespace App\Models;

        {$uses}

        {$attributes}
        class {$m} extends Model
        {
        {$body}
        }

        PHP;
    }

    private function factory(array $def): string
    {
        $m = $def['model'];
        $e = fn ($v) => var_export($v, true);

        $uses = ["App\\Models\\{$m}", 'Illuminate\\Database\\Eloquent\\Factories\\Factory'];
        $lines = collect($def['fields'])->map(function (array $f) use ($e, &$uses) {
            $fake = $f['unique'] ? 'fake()->unique()' : 'fake()';
            $low = $f['min'] ?? 0;
            $high = $f['max'] ?? 1000;

            $value = match ($f['type']) {
                'text' => match ($f['format']) {
                    'url' => "{$fake}->url()",
                    'alpha_dash' => "{$fake}->slug(2)",
                    'alpha_num' => "{$fake}->bothify('????####')",
                    'lowercase' => "{$fake}->word()",
                    'uppercase' => "strtoupper({$fake}->word())",
                    default => "{$fake}->text(".max(5, min($f['length'], $f['max'] ?? 50, 50)).')',
                },
                'email' => "{$fake}->safeEmail()",
                'number' => $f['kind'] === 'decimal' ? "{$fake}->randomFloat(2, {$low}, {$high})" : "{$fake}->numberBetween({$low}, {$high})",
                'boolean' => 'fake()->boolean()',
                'textarea' => 'fake()->paragraph()',
                'password' => "'password'",
                'select' => 'fake()->randomElement(['.collect(array_keys($this->options($f)))->map(fn ($k) => $e((string) $k))->implode(', ').'])',
                'date' => 'fake()->date()',
                // ponytail: a related model without a factory gets null, so a required link needs a value set by hand.
                'belongsTo' => method_exists($f['resource']::$model, 'factory') ? $this->short($f['resource']::$model, 'Database\\Factories', $uses).'::factory()' : 'null',
                default => 'null',
            };

            return "            {$e($f['name'])} => {$value},";
        })->implode("\n");
        $uses = collect($uses)->unique()->sort()->map(fn ($u) => "use {$u};")->implode("\n");

        return <<<PHP
        <?php

        namespace Database\Factories;

        {$uses}

        /**
         * @extends Factory<{$m}>
         */
        class {$m}Factory extends Factory
        {
            /**
             * Define the model's default state.
             *
             * @return array<string, mixed>
             */
            public function definition(): array
            {
                return [
        {$lines}
                ];
            }
        }

        PHP;
    }

    private function seeder(array $def): string
    {
        $m = $def['model'];

        return <<<PHP
        <?php

        namespace Database\Seeders;

        use App\Models\\{$m};
        use Illuminate\Database\Seeder;

        class {$m}Seeder extends Seeder
        {
            /**
             * Run the database seeds.
             */
            public function run(): void
            {
                {$m}::factory()->count(10)->create();
            }
        }

        PHP;
    }

    /**
     * A class's short name for generated code, adding its import when it lives outside $namespace.
     * Matches what Pint does, so the files stay as written and the builder doesn't see a hand edit.
     *
     * @param  list<string>  $uses
     */
    private function short(string $class, string $namespace, array &$uses): string
    {
        $class = ltrim($class, '\\');

        if (Str::beforeLast($class, '\\') !== $namespace) {
            $uses[] = $class;
        }

        return class_basename($class);
    }

    private function resource(array $def): string
    {
        $m = $def['model'];
        $e = fn ($v) => var_export($v, true);
        $uses = ["App\\Models\\{$m}", 'LaraAdmin\\Field', 'LaraAdmin\\Resource'];
        $lines = [];

        foreach (collect($def['fields'])->where('on_form', true) as $f) {
            [$line, $usesRule] = $this->field($f, $def['table']);
            $lines[] = "            {$line},";

            if ($f['type'] === 'belongsTo') {
                $this->short($f['resource'], 'App\\Http\\Resources\\Admin', $uses);
            }

            if ($usesRule) {
                $uses[] = 'Illuminate\\Validation\\Rule';
            }
        }

        // A multi-select on the form for each belongs-to-many, saved to the pivot table.
        foreach ($def['belongs_to_many'] as $resource) {
            $short = $this->short($resource, 'App\\Http\\Resources\\Admin', $uses);
            $lines[] = "            Field::belongsToMany({$e($this->relationMethod($resource))}, {$short}::class),";
        }

        $label = $def['label'] === null ? '' : <<<PHP


            public static function label(): string
            {
                return {$e($def['label'])};
            }
        PHP;

        $uses = collect($uses)->unique()->sort()->map(fn ($u) => "use {$u};")->implode("\n");
        $lines = implode("\n", $lines);

        return <<<PHP
        <?php

        namespace App\Http\Resources\Admin;

        {$uses}

        class {$m}Resource extends Resource
        {
            public static string \$model = {$m}::class;

            /** Tabler icon name, without the "ti-" prefix: https://tabler.io/icons */
            public static string \$icon = {$e($def['icon'])};{$label}

            public function fields(): array
            {
                return [
        {$lines}
                ];
            }
        }

        PHP;
    }

    /**
     * One Field line, with the rules its column needs. Rules the Field adds itself
     * (boolean, date, select options, uploads, exists) are not repeated.
     *
     * @return array{0: string, 1: bool} the code, and whether it uses Rule
     */
    private function field(array $f, string $table): array
    {
        $e = fn ($v) => var_export($v, true);
        $name = $e($f['name']);

        if ($f['type'] === 'password') {
            return ["Field::password({$name})->rules(fn (\$editing) => [\$editing ? 'nullable' : 'required', 'min:8'])", false];
        }

        $code = match ($f['type']) {
            'select' => "Field::select({$name})->options([".collect($this->options($f))->map(fn ($label, $value) => $e((string) $value).' => '.$e($label))->implode(', ').'])',
            'belongsTo' => "Field::belongsTo({$name}, ".class_basename($f['resource']).'::class)',
            default => "Field::{$f['type']}({$name})",
        };

        $rules = match ($f['type']) {
            'text', 'email', 'number', 'textarea' => $this->columnRules($f),
            'select', 'date', 'belongsTo' => $f['nullable'] ? [] : ["'required'"],
            default => [],
        };

        if ($f['unique']) {
            $rules[] = 'Rule::unique('.$e($table).", {$name})->ignore(\$editing)";
            $code .= '->rules(fn ($editing) => ['.implode(', ', $rules).'])';
        } elseif ($rules) {
            $code .= '->rules(['.implode(', ', $rules).'])';
        }

        if (! $f['on_index']) {
            $code .= '->hideFromIndex()';
        }

        return [$code, $f['unique']];
    }

    /** @return list<string> rule code for text, email, number and textarea columns */
    private function columnRules(array $f): array
    {
        $required = $f['nullable'] ? "'nullable'" : "'required'";
        $min = $f['min'] !== null ? ["'min:{$f['min']}'"] : [];
        $max = $f['max'] !== null ? ["'max:{$f['max']}'"] : [];

        return match ($f['type']) {
            'text' => [$required, "'string'", "'max:".min($f['length'], $f['max'] ?? $f['length'])."'", ...$min, ...($f['format'] ? [var_export($f['format'], true)] : [])],
            'email' => [$required, "'email'", "'max:{$f['length']}'"],
            'number' => [$required, $f['kind'] === 'decimal' ? "'numeric'" : "'integer'", ...$min, ...$max],
            'textarea' => [$required, "'string'", ...$min, ...$max],
        };
    }

    private function policy(array $def): string
    {
        $m = $def['model'];
        $var = Str::camel($m);
        $methods = collect([
            'viewAny' => ['Determine whether the user can view any models.', ''],
            'view' => ['Determine whether the user can view the model.', ", {$m} \${$var}"],
            'create' => ['Determine whether the user can create models.', ''],
            'update' => ['Determine whether the user can update the model.', ", {$m} \${$var}"],
            'delete' => ['Determine whether the user can delete the model.', ", {$m} \${$var}"],
            'restore' => ['Determine whether the user can restore the model.', ", {$m} \${$var}"],
            'forceDelete' => ['Determine whether the user can permanently delete the model.', ", {$m} \${$var}"],
        ])->map(fn ($method, $name) => <<<PHP
                /**
                 * {$method[0]}
                 */
                public function {$name}(User \$user{$method[1]}): bool
                {
                    return true;
                }
            PHP)->implode("\n\n");

        return <<<PHP
        <?php

        namespace App\Policies;

        use App\Models\\{$m};
        use App\Models\User;

        /**
         * Allows everything, so the panel's roles decide. Tighten a method to limit it further.
         */
        class {$m}Policy
        {
        {$methods}
        }

        PHP;
    }

    private function controller(array $def): string
    {
        $m = $def['model'];
        $var = Str::camel($m);

        return <<<PHP
        <?php

        namespace App\Http\Controllers;

        use App\Http\Requests\Store{$m}Request;
        use App\Http\Requests\Update{$m}Request;
        use App\Http\Resources\\{$m}Resource;
        use App\Models\\{$m};
        use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
        use Illuminate\Http\Response;

        /**
         * A JSON API for {$m}. Add its routes yourself, with whatever auth middleware they need:
         * {$this->apiRoute($def)}
         */
        class {$m}Controller extends Controller
        {
            /**
             * Display a listing of the resource.
             */
            public function index(): AnonymousResourceCollection
            {
                return {$m}Resource::collection({$m}::query()->latest('id')->paginate());
            }

            /**
             * Store a newly created resource in storage.
             */
            public function store(Store{$m}Request \$request): {$m}Resource
            {
                return new {$m}Resource({$m}::create(\$request->validated()));
            }

            /**
             * Display the specified resource.
             */
            public function show({$m} \${$var}): {$m}Resource
            {
                return new {$m}Resource(\${$var});
            }

            /**
             * Update the specified resource in storage.
             */
            public function update(Update{$m}Request \$request, {$m} \${$var}): {$m}Resource
            {
                \${$var}->update(\$request->validated());

                return new {$m}Resource(\${$var});
            }

            /**
             * Remove the specified resource from storage.
             */
            public function destroy({$m} \${$var}): Response
            {
                \${$var}->delete();

                return response()->noContent();
            }
        }

        PHP;
    }

    private function request(array $def, bool $update): string
    {
        $m = $def['model'];
        $e = fn ($v) => var_export($v, true);
        $class = ($update ? 'Update' : 'Store')."{$m}Request";
        $usesRule = false;
        $lines = [];

        // ponytail: uploads are left out of the API; the panel stores them. Add file rules here to accept them.
        foreach (collect($def['fields'])->whereNotIn('type', ['image', 'file']) as $f) {
            $required = $f['nullable'] ? "'nullable'" : "'required'";
            $rules = match ($f['type']) {
                'boolean' => ["'boolean'"],
                'date' => [$required, "'date'"],
                'select' => [$required, 'Rule::in(['.collect(array_keys($this->options($f)))->map(fn ($k) => $e((string) $k))->implode(', ').'])'],
                'belongsTo' => [$required, "'integer'", 'Rule::exists('.$e((new ($f['resource']::$model))->getTable()).", 'id')"],
                'password' => [$update ? "'sometimes'" : "'required'", "'string'", "'min:8'"],
                default => $this->columnRules($f),
            };

            if ($f['unique']) {
                $rules[] = 'Rule::unique('.$e($def['table']).', '.$e($f['name']).')'.($update ? "->ignore(\$this->route({$e(Str::snake($m))}))" : '');
            }

            $usesRule = $usesRule || $f['unique'] || in_array($f['type'], ['select', 'belongsTo'], true);
            $lines[] = "            {$e($f['name'])} => [".implode(', ', $rules).'],';
        }

        $uses = implode("\n", ['use Illuminate\\Foundation\\Http\\FormRequest;', ...($usesRule ? ['use Illuminate\\Validation\\Rule;'] : [])]);
        $lines = implode("\n", $lines);

        return <<<PHP
        <?php

        namespace App\Http\Requests;

        {$uses}

        class {$class} extends FormRequest
        {
            /**
             * Determine if the user is authorized to make this request. Guard the routes with auth middleware.
             */
            public function authorize(): bool
            {
                return true;
            }

            /**
             * Get the validation rules that apply to the request.
             *
             * @return array<string, array<mixed>>
             */
            public function rules(): array
            {
                return [
        {$lines}
                ];
            }
        }

        PHP;
    }

    private function jsonResource(array $def): string
    {
        $m = $def['model'];
        $e = fn ($v) => var_export($v, true);
        $lines = ["            'id' => \$this->id,"];

        foreach (collect($def['fields'])->where('type', '!=', 'password') as $f) {
            $lines[] = "            {$e($f['name'])} => \$this->{$f['name']},";
        }

        $relations = [
            ...collect($def['fields'])->where('type', 'belongsTo')->map(fn ($f) => Str::camel(Str::beforeLast($f['name'], '_id'))),
            ...array_map(fn ($r) => $this->relationMethod($r), [...$def['has_many'], ...$def['belongs_to_many']]),
        ];

        foreach ($relations as $relation) {
            $lines[] = "            {$e($relation)} => \$this->whenLoaded({$e($relation)}),";
        }

        if ($def['timestamps']) {
            $lines[] = "            'created_at' => \$this->created_at,";
            $lines[] = "            'updated_at' => \$this->updated_at,";
        }

        $lines = implode("\n", $lines);

        return <<<PHP
        <?php

        namespace App\Http\Resources;

        use App\Models\\{$m};
        use Illuminate\Http\Request;
        use Illuminate\Http\Resources\Json\JsonResource;

        /** @mixin {$m} */
        class {$m}Resource extends JsonResource
        {
            /**
             * Transform the resource into an array.
             *
             * @return array<string, mixed>
             */
            public function toArray(Request \$request): array
            {
                return [
        {$lines}
                ];
            }
        }

        PHP;
    }

    private function test(array $def): string
    {
        $m = $def['model'];
        $key = $this->uriKey($m);
        $var = Str::camel($m);
        // A record only when the factory can fill every required link by itself.
        $canFactory = $def['factory'] && collect($def['fields'])->where('type', 'belongsTo')
            ->every(fn ($f) => $f['nullable'] || method_exists($f['resource']::$model, 'factory'));
        $record = $canFactory ? <<<PHP


                \${$var} = {$m}::factory()->create();
                \$this->get(route('lara-admin.show', ['{$key}', \${$var}->id]))->assertOk();
                \$this->get(route('lara-admin.edit', ['{$key}', \${$var}->id]))->assertOk();
        PHP : '';
        $useModel = $canFactory ? "use App\\Models\\{$m};\n" : '';

        return <<<PHP
        <?php

        namespace Tests\Feature;

        {$useModel}use App\Models\User;
        use Illuminate\Foundation\Testing\RefreshDatabase;
        use Illuminate\Support\Facades\Gate;
        use Tests\TestCase;

        class {$m}ResourceTest extends TestCase
        {
            use RefreshDatabase;

            public function test_the_panel_lists_and_creates_{$def['table']}(): void
            {
                // Any signed-in user may open the panel here; test your own gate and roles separately.
                Gate::define('access-lara-admin', fn () => true);
                \$this->actingAs(User::factory()->create());

                \$this->get(route('lara-admin.index', '{$key}'))->assertOk();
                \$this->get(route('lara-admin.create', '{$key}'))->assertOk();{$record}
            }
        }

        PHP;
    }
}
