<?php

namespace LaraAdmin\Console;

use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use LaraAdmin\ResourceGenerator;
use RuntimeException;

class BuildResourceCommand extends Command
{
    protected $signature = 'admin:build
        {model : Model name, as saved in database/lara-admin/{Model}.json}
        {--dry-run : List the files without writing them}
        {--migrate : Run the migration and add the resource to the menu}
        {--force : Also replace files that were edited by hand or not made by the builder}';

    protected $description = 'Generate a resource\'s model, migration and admin class from its saved Resource builder definition';

    public function handle(ResourceGenerator $generator): int
    {
        // Same rule as the web builder: this command edits schema and config, so it never runs in production.
        if (! app()->environment('local', 'testing')) {
            $this->components->error('admin:build only runs in the local and testing environments.');

            return self::FAILURE;
        }

        $model = (string) $this->argument('model');
        $raw = $generator->load($model);

        if ($raw === null) {
            $this->components->error("No definition at database/lara-admin/{$model}.json. Create one in the Resource builder first.");

            return self::FAILURE;
        }

        try {
            // A definition file can arrive in a pull request, so it gets the same checks as the form.
            $def = $generator->validate($raw, new: false);
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $files = $generator->render($def);
        $plan = $generator->plan($files);
        $this->table(['File', 'Status'], collect($plan)->map(fn ($status, $path) => [$path, $status])->values()->all());

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        try {
            $result = $generator->write($files, $this->option('force') ? array_keys($plan) : []);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info($result['written'] ? 'Wrote '.count($result['written']).' file(s).' : 'Every file is up to date.');

        if ($result['kept']) {
            $this->components->warn('Kept as they were, because they were changed by hand or not made by the builder: '.implode(', ', $result['kept']).'. Use --force to replace them.');
        }

        if ($def['api']) {
            $this->components->info('Add its API routes yourself:');
            $this->line('  '.$generator->apiRoute($def));
        }

        if (! $this->option('migrate')) {
            if ($generator->pending($def) !== []) {
                $this->components->info("Run php artisan admin:build {$model} --migrate to create the table and add it to the menu.");
            }

            return self::SUCCESS;
        }

        if ($error = $generator->migrate($def)) {
            $this->components->error($error);

            return self::FAILURE;
        }

        if (! $generator->activate($def)) {
            $this->components->warn("Add {$generator->resourceClass($def)}::class to the 'resources' list in config/lara-admin.php to show it in the menu.");

            return self::SUCCESS;
        }

        $this->components->info("{$model} is in the menu.");

        return self::SUCCESS;
    }
}
