<?php

namespace LaraAdmin\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Livewire\Livewire;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class InstallCommand extends Command
{
    protected $signature = 'admin:install
        {--frontend= : blade|livewire|vue|react}
        {--name= : Project name shown in the panel (APP_NAME)}
        {--no-builder : Leave the Resource builder off}';

    protected $description = 'Install the lara-admin panel';

    private const FRONTENDS = [
        'blade' => 'Blade (default)',
        'livewire' => 'Livewire',
        'vue' => 'Vue (Inertia)',
        'react' => 'React (Inertia)',
    ];

    /** Composer package the frontend needs, checked by a class it provides. */
    private const SERVER = [
        'livewire' => ['livewire/livewire', Livewire::class],
        'vue' => ['inertiajs/inertia-laravel', Inertia::class],
        'react' => ['inertiajs/inertia-laravel', Inertia::class],
    ];

    private const NPM = [
        'vue' => ['@inertiajs/vue3', 'vue', '@vitejs/plugin-vue'],
        'react' => ['@inertiajs/react', 'react', 'react-dom', '@vitejs/plugin-react'],
    ];

    public function handle(): int
    {
        $frontend = $this->option('frontend')
            ?? ($this->input->isInteractive() ? select('Which frontend?', self::FRONTENDS, 'blade') : 'blade');

        if (! isset(self::FRONTENDS[$frontend])) {
            $this->components->error("Unknown frontend [{$frontend}]. Choose: ".implode(', ', array_keys(self::FRONTENDS)).'.');

            return self::FAILURE;
        }

        // Asked right after the frontend; a non-interactive run without --name keeps APP_NAME as it is.
        $name = $this->option('name')
            ?? ($this->input->isInteractive() ? text('Project name?', default: (string) config('app.name'), required: true) : null);
        $name = $name === null ? (string) config('app.name') : $this->setAppName(trim($name));

        $log = ['Frontend' => self::FRONTENDS[$frontend], 'Project name' => $name];

        // The builder writes PHP files, so it is only offered in local development. Default yes there.
        $builder = ! $this->option('no-builder') && $this->laravel->environment('local')
            && (! $this->input->isInteractive() || confirm('Enable the Resource builder? (local development only)', true));

        // Every question is asked here, before the slow steps, so a failed or long npm or migrate step can't skip
        // them. The admin is saved once the migrations have added the users columns.
        $admin = $this->input->isInteractive() && confirm('Create or promote an admin user now?', true) ? $this->askAdmin() : null;

        // Files that belong to the app: its config and the users columns. Existing copies are kept.
        $this->callSilently('vendor:publish', ['--tag' => ['lara-admin-config', 'lara-admin-migrations']]);
        $this->showMenuEverywhere();

        if (isset(self::SERVER[$frontend])) {
            [$package, $class] = self::SERVER[$frontend];
            if (class_exists($class)) {
                $log['Server package'] = "{$package} (already installed)";
            } else {
                $this->components->info("Installing {$package}");
                if (! $this->exec(['composer', 'require', $package])) {
                    return $this->stopped();
                }
                $log['Server package'] = "{$package} (installed)";
            }
        }

        if (isset(self::NPM[$frontend])) {
            $this->components->info('Installing npm packages: '.implode(', ', self::NPM[$frontend]));
            if (! $this->exec(['npm', 'install', '--save-dev', ...self::NPM[$frontend]])) {
                return $this->stopped();
            }

            // The Vue and React pages go to resources/js/admin, built by the app's Vite; only the Vite config differs.
            $this->callSilently('vendor:publish', ['--tag' => 'lara-admin-pages']);
            File::copy(resource_path("js/admin/vite.{$frontend}.config.js"), base_path('vite.lara-admin.config.js'));
            $this->addNpmScripts();

            $this->components->info('Building the admin bundle');
            if (! $this->exec(['npm', 'run', 'admin:build'])) {
                return $this->stopped();
            }

            $log['Pages'] = resource_path('js/admin');
            $log['Bundle'] = public_path('build/lara-admin');
            $log['Rebuild with'] = 'npm run admin:build (or admin:dev while editing)';
        }

        $log['Config'] = config_path('lara-admin.php');

        $this->setEnv('LARA_ADMIN_FRONTEND', $frontend);
        config(['lara-admin.frontend' => $frontend]);
        $this->callSilently('config:clear');
        $log['.env'] = "LARA_ADMIN_FRONTEND={$frontend}";

        $this->setEnv('LARA_ADMIN_BUILDER', $builder ? 'true' : 'false');
        config(['lara-admin.builder' => $builder]);
        $log['Resource builder'] = $builder ? 'on (LARA_ADMIN_BUILDER=true, local only)' : 'off';

        $this->components->info('Running migrations');
        if ($this->call('migrate') !== self::SUCCESS) {
            return $this->stopped();
        }

        // Image and file fields are served from the public disk.
        if (config('lara-admin.disk', 'public') === 'public' && ! file_exists(public_path('storage'))) {
            $this->callSilently('storage:link');
            $log['Uploads'] = 'linked public/storage';
        }

        $log['Admin'] = 'skipped';
        if ($admin !== null) {
            [$admin, $status, $plain] = $this->saveAdmin($admin);
            $log['Admin'] = "#{$admin->getKey()} {$admin->name} ({$status})";
            $log['Admin email'] = $admin->email;
            // Shown once, on request: it is only stored hashed, so it can't be shown again later.
            $log['Admin password'] = $plain ?? 'unchanged (stored hashed, cannot be shown)';
        }

        $log['Resources'] = implode(', ', config('lara-admin.resources', [])) ?: 'none yet';
        $log['Panel URL'] = url(config('lara-admin.path'));
        $log['Login URL'] = route('lara-admin.login');

        $this->components->info('lara-admin installed.');
        // Never print the password.
        $this->table(['Item', 'Value'], collect($log)->map(fn ($v, $k) => [$k, $v])->values()->all());

        return self::SUCCESS;
    }

    /** A step failed: its output is above. Nothing asked is lost by running the installer again. */
    private function stopped(): int
    {
        $this->components->error('Setup stopped. Fix the error above, then run php artisan admin:install again.');

        return self::FAILURE;
    }

    /** Runs a command in the app root, streaming its output. */
    private function exec(array $command): bool
    {
        $result = Process::path(base_path())->timeout(900)
            ->run($command, fn ($type, $out) => $this->output->write($out));

        if ($result->failed()) {
            $this->components->error('Failed: '.implode(' ', $command));

            return false;
        }

        return true;
    }

    /** Older copies of the config hid the menu on the Users page; the panel then had no sidebar at all. */
    private function showMenuEverywhere(): void
    {
        $path = config_path('lara-admin.php');
        $old = "'full_screen' => ['users', 'builder'],";

        if (File::exists($path) && str_contains($config = File::get($path), $old)) {
            File::put($path, str_replace($old, "'full_screen' => [],", $config));
        }
    }

    private function addNpmScripts(): void
    {
        $path = base_path('package.json');
        $json = json_decode(File::get($path), true);
        $json['scripts']['admin:dev'] = 'vite -c vite.lara-admin.config.js';
        $json['scripts']['admin:build'] = 'vite build -c vite.lara-admin.config.js';
        File::put($path, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    private function setAppName(string $name): string
    {
        $this->setEnv('APP_NAME', '"'.addcslashes($name, '"\\').'"');
        config(['app.name' => $name]);

        return $name;
    }

    private function setEnv(string $key, string $value): void
    {
        $path = $this->laravel->environmentFilePath();
        $env = File::exists($path) ? File::get($path) : '';
        $line = "{$key}={$value}";
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        // Callback, not a replacement string, so "$" or "\" in the value are kept literally.
        File::put($path, preg_match($pattern, $env) ? preg_replace_callback($pattern, fn () => $line, $env) : rtrim($env)."\n\n{$line}\n");
    }

    /**
     * The admin's details: an existing email is promoted (name kept, password changed only if asked), a new one
     * is created. Before the migrations have run there is no users table to look in, so the email counts as new.
     *
     * @return array{email: string, name: ?string, password: ?string, typed: bool}
     */
    private function askAdmin(): array
    {
        $model = config('auth.providers.users.model');
        $table = (new $model)->getTable();

        // An existing account is only promoted after a yes; "no" asks for another email.
        do {
            $email = text('Admin email', required: true, validate: ['email' => 'email']);
            $existing = Schema::hasTable($table) ? $model::where('email', $email)->first() : null;
        } while ($existing && ! confirm("{$email} already belongs to {$existing->name}. Make this user an admin?", true));

        $name = $existing ? null : text('Name', required: true);

        // An existing user keeps their password unless the developer asks to change it.
        $plain = null;
        $typed = false;
        if (! $existing || confirm("Set a new password for {$email}?", true)) {
            $entered = password(
                'Password (min 8)',
                validate: fn ($v) => $v !== '' && strlen($v) < 8 ? 'Use at least 8 characters.' : null,
                hint: 'Leave blank to use a generated default password.',
            );
            $typed = $entered !== '';
            $plain = $typed ? $entered : Str::random(16);
        }

        return ['email' => $email, 'name' => $name, 'password' => $plain, 'typed' => $typed];
    }

    /**
     * @param  array{email: string, name: ?string, password: ?string, typed: bool}  $details
     * @return array{0: Model, 1: string, 2: ?string}
     */
    private function saveAdmin(array $details): array
    {
        $model = config('auth.providers.users.model');
        $user = $model::firstOrNew(['email' => $details['email']]);
        $status = $user->exists ? 'promoted' : 'created';

        if (! $user->exists) {
            $user->name = $details['name'] ?? Str::before($details['email'], '@');
        }

        $plain = $details['password'];
        if ($plain !== null) {
            $user->password = Hash::make($plain);
            $status .= ($status === 'promoted' ? ', password changed' : '').($details['typed'] ? '' : ', default password');
        }

        $user->is_admin = true;
        $user->save();

        $email = $details['email'];
        $this->components->info($plain === null
            ? "{$email} is now an admin: email and password unchanged."
            : "{$email} is now an admin. Password: {$plain}");

        return [$user, $status, $plain];
    }
}
