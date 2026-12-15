<?php

namespace LaraAdmin\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use LaraAdmin\Panel;
use LaraAdmin\ResourceGenerator;
use RuntimeException;

/**
 * The Resource builder page: fill in the form, preview the files, enter your password to write them,
 * then enter it again to run the migration, which adds the resource to the menu.
 */
class BuilderController implements HasMiddleware
{
    /** The draft between pages: its definition, the model being edited (null for a new one), and whether it was previewed. */
    private const SESSION_KEY = 'lara-admin.builder';

    public function __construct(private ResourceGenerator $generator) {}

    /** Checked on every request too, so turning the flag off works even when routes were cached with it on. */
    public static function middleware(): array
    {
        return [new Middleware(fn (Request $request, Closure $next) => Panel::builderEnabled() ? $next($request) : abort(404))];
    }

    /** The built resources, with their migrate and edit links. */
    public function index()
    {
        return Panel::render('BuilderIndex', [
            'saved' => array_map(fn ($item) => $item + [
                'migrateUrl' => route('lara-admin.builder.migrate', $item['model']),
                'editUrl' => route('lara-admin.builder.edit', $item['model']),
            ], $this->generator->saved()),
            'newUrl' => route('lara-admin.builder.show', ['fresh' => 1]),
        ], 'Resource builder');
    }

    public function show(Request $request)
    {
        if ($request->boolean('fresh')) {
            $request->session()->forget(self::SESSION_KEY);
        }

        $draft = $request->session()->get(self::SESSION_KEY, []);
        $editing = $draft['editing'] ?? null;
        $files = ($draft['previewed'] ?? false) ? $this->generator->render($draft['definition'], $editing ? $this->saved($editing) : null) : [];
        $plan = $files ? $this->generator->plan($files) : [];

        return Panel::render('Builder', [
            'definition' => isset($draft['definition']) ? $this->generator->toForm($draft['definition']) : null,
            'editing' => $editing,
            'preview' => array_map(fn ($f) => [
                'path' => $f['path'],
                'status' => $plan[$f['path']],
                'contents' => $f['contents'],
                'diff' => in_array($plan[$f['path']], ['overwrite', 'edited', 'conflict'], true) ? $this->generator->diff($f) : null,
            ], $files),
            'sql' => $files ? $this->generator->sql($files) : null,
            'planHash' => $files ? $this->generator->planHash($files) : null,
            'types' => [...ResourceGenerator::TYPES, ...array_keys(ResourceGenerator::RELATION_TYPES)],
            'typeIcons' => ResourceGenerator::TYPE_ICONS,
            'formats' => ResourceGenerator::FORMATS,
            'resources' => collect(config('lara-admin.resources', []))->map(fn ($class) => ['value' => $class, 'label' => $class::label()])->values()->all(),
            'previewUrl' => route('lara-admin.builder.preview'),
            'storeUrl' => route('lara-admin.builder.store'),
            'indexUrl' => route('lara-admin.builder.index'),
            'newUrl' => route('lara-admin.builder.show', ['fresh' => 1]),
            'deleteUrl' => $editing ? route('lara-admin.builder.destroy', $editing) : null,
        ], $editing ? "Edit {$editing}" : 'New resource');
    }

    /** Opens a saved resource in the form. */
    public function edit(Request $request, string $model): RedirectResponse
    {
        $request->session()->put(self::SESSION_KEY, ['definition' => $this->saved($model), 'editing' => $model, 'previewed' => false]);

        return redirect()->route('lara-admin.builder.show');
    }

    public function preview(Request $request): RedirectResponse
    {
        // The migration names come from the saved definition, never from the form.
        $input = $request->except(['_token', 'migration', 'alters', 'editing']);
        $editing = $request->filled('editing') ? (string) $request->input('editing') : null;
        $definition = $this->generator->fromForm($input, fn ($input) => $editing ? $this->generator->edit($editing, $input) : $this->generator->validate($input));
        $request->session()->put(self::SESSION_KEY, ['definition' => $definition, 'editing' => $editing, 'previewed' => true]);

        return redirect()->route('lara-admin.builder.show')->withFragment('preview');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'plan' => ['required', 'string'],
            'overwrite' => ['array'],
            'overwrite.*' => ['string'],
        ]);
        $draft = $request->session()->get(self::SESSION_KEY);

        if (! ($draft['previewed'] ?? false)) {
            return back()->with('warning', 'Preview the resource first.');
        }

        // Checked again: a table or file may have appeared since the preview.
        $editing = $draft['editing'];
        $definition = $this->generator->validate($draft['definition'], new: $editing === null);
        $files = $this->generator->render($definition, $editing ? $this->saved($editing) : null);

        if (! hash_equals($this->generator->planHash($files), (string) $request->input('plan'))) {
            return back()->with('warning', 'Files changed since the preview. Check the preview again, then write the files.');
        }

        try {
            $result = $this->generator->write($files, $request->input('overwrite', []));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $request->session()->forget(self::SESSION_KEY);
        $pending = $this->generator->pending($definition);
        $next = match (true) {
            $pending === [] => '',
            $this->generator->runnable($definition) => $editing ? ' Run its migration to update the table.' : ' Run its migration to add it to the menu.',
            default => ' Review database/migrations/'.end($pending).'.php, then run php artisan migrate: it changes or removes columns.',
        };
        $message = "{$definition['model']}: ".count($result['written']).' file(s) written.'.$next
            .($definition['api'] ? ' Add its API routes yourself: '.$this->generator->apiRoute($definition) : '');

        return redirect()->route('lara-admin.builder.index')->with(
            $result['kept'] ? 'warning' : 'success',
            $result['kept'] ? $message.' Kept as they were: '.implode(', ', $result['kept']).'.' : $message,
        );
    }

    public function migrate(Request $request, string $model): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $definition = $this->saved($model);

        if ($error = $this->generator->migrate($definition)) {
            return back()->with('error', "The migration did not run: {$error}");
        }

        if (! $this->generator->activate($definition)) {
            return back()->with('warning', "The table is ready. Add {$this->generator->resourceClass($definition)}::class to the 'resources' list in config/lara-admin.php to show it in the menu.");
        }

        return redirect()->route('lara-admin.index', $this->generator->uriKey($model))
            ->with('success', "{$model} is ready and in the menu.");
    }

    public function destroy(Request $request, string $model): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password'], 'drop_table' => ['boolean']]);
        // The file name was checked by load(); the model inside the file is not trusted.
        $definition = ['model' => $model] + ($this->generator->load($model) ?? abort(404));

        try {
            $result = $this->generator->delete($definition, $request->boolean('drop_table'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $request->session()->forget(self::SESSION_KEY);
        $message = "{$model} deleted: ".count($result['deleted']).' file(s) removed.';

        if ($result['dropMigration']) {
            $message .= " Its table is still there: review database/migrations/{$result['dropMigration']}.php, then run php artisan migrate to drop it.";
        }

        if ($result['kept']) {
            $message .= ' Kept because they were changed by hand: '.implode(', ', $result['kept']).'.';
        }

        return redirect()->route('lara-admin.builder.index')->with($result['dropMigration'] || $result['kept'] ? 'warning' : 'success', $message);
    }

    /** A saved definition, checked like the form's input. */
    private function saved(string $model): array
    {
        return $this->generator->validate($this->generator->load($model) ?? abort(404), new: false);
    }
}
