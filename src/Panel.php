<?php

namespace LaraAdmin;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Vite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everything the four frontends share: which resources exist, who may touch them,
 * the plain-array props every page renders from, and how records are saved.
 */
class Panel
{
    public const FRONTENDS = ['blade', 'livewire', 'vue', 'react'];

    public static function frontend(): string
    {
        $f = config('lara-admin.frontend', 'blade');

        return in_array($f, self::FRONTENDS, true) ? $f : 'blade';
    }

    /** The Resource builder: on in config, and never outside local development (or the test suite). */
    public static function builderEnabled(): bool
    {
        return config('lara-admin.builder') && app()->environment('local', 'testing');
    }

    public static function usesInertia(): bool
    {
        return in_array(self::frontend(), ['vue', 'react'], true);
    }

    public static function resource(string $key): Resource
    {
        $class = collect(config('lara-admin.resources', []))->first(fn ($c) => $c::uriKey() === $key);

        return $class ? new $class : abort(404);
    }

    /** The user's role must allow it (see config 'roles'), then the model's policy if it has one. */
    public static function allows(string $ability, Model|string $subject): bool
    {
        return self::roleAllows($ability, $subject) && (! Gate::getPolicyFor($subject) || Gate::allows($ability, $subject));
    }

    public static function authorize(string $ability, Model|string $subject): void
    {
        abort_unless(self::roleAllows($ability, $subject), 403, 'Your role does not allow this.');

        if (Gate::getPolicyFor($subject)) {
            Gate::authorize($ability, $subject);
        }
    }

    /**
     * Checks config('lara-admin.roles') for the signed-in user's role. Each role lists abilities
     * (viewAny, view, create, update, delete) for every resource, "users.delete" for one resource,
     * "users.*" for all of one resource, or "*" for everything.
     * No roles configured, or a user with no role: not limited. A role that isn't listed: nothing allowed.
     */
    public static function roleAllows(string $ability, Model|string $subject): bool
    {
        $roles = config('lara-admin.roles', []);
        $role = auth()->user()?->{config('lara-admin.role_column', 'role')};

        if ($roles === [] || $role === null || $role === '') {
            return true;
        }

        $class = is_string($subject) ? $subject : $subject::class;
        $resource = collect(config('lara-admin.resources', []))->first(fn ($c) => $c::$model === $class);
        $key = $resource ? $resource::uriKey() : null;

        return array_intersect($roles[$role] ?? [], ['*', $ability, "{$key}.*", "{$key}.{$ability}"]) !== [];
    }

    /** @return resource[] the resources the current user may list */
    public static function visible(): array
    {
        return collect(config('lara-admin.resources', []))
            ->map(fn ($c) => new $c)
            ->filter(fn (Resource $r) => self::allows('viewAny', $r::$model))
            ->values()->all();
    }

    /** True for pages listed in config 'full_screen' (a resource key, or "builder"): they open without the menu and top bar. */
    public static function fullScreen(?string $section = null): bool
    {
        $section ??= request()->routeIs('lara-admin.builder.*') ? 'builder' : request()->route('resource');

        return in_array($section, config('lara-admin.full_screen', []), true);
    }

    // ponytail: one COUNT query per resource on every page; cache it if the menu gets slow.
    public static function shared(): array
    {
        $active = request()->route('resource');
        $visible = self::visible();
        $searchIn = collect($visible)->first(fn (Resource $r) => $r::uriKey() === $active) ?? ($visible[0] ?? null);
        $user = auth()->user();

        return [
            'app' => config('app.name'),
            'dashboardUrl' => route('lara-admin.dashboard'),
            'onDashboard' => request()->routeIs('lara-admin.dashboard'),
            // Full-screen pages leave out the menu and top bar; "Back" goes to the panel home, which is never full screen.
            'fullScreen' => self::fullScreen(),
            'showDashboard' => (bool) config('lara-admin.dashboard'),
            'nav' => array_map(fn (Resource $r) => [
                'key' => $r::uriKey(),
                'label' => $r::label(),
                'icon' => $r::$icon,
                'url' => route('lara-admin.index', $r::uriKey()),
                'active' => $active === $r::uriKey(),
            ], $visible),
            'builder' => self::builderEnabled() && Gate::allows('use-lara-admin-builder') ? [
                'url' => route('lara-admin.builder.index'),
                'active' => request()->routeIs('lara-admin.builder.*'),
            ] : null,
            'search' => [
                'url' => $searchIn ? route('lara-admin.index', $searchIn::uriKey()) : null,
                'placeholder' => $searchIn ? 'Search '.Str::lower($searchIn::label()) : 'Search',
                'value' => (string) request('search', ''),
            ],
            'user' => $user ? ['name' => $user->name, 'email' => $user->email, 'initials' => self::initials((string) $user->name)] : null,
            'logoutUrl' => route('lara-admin.logout'),
            'csrf' => csrf_token(),
            'toasts' => self::toasts(),
        ];
    }

    /**
     * Messages for the toaster, read once from the session: "success", "warning" and "error" flashes,
     * plus an error toast whenever validation failed.
     *
     * @return list<array{type: string, message: string}>
     */
    public static function toasts(): array
    {
        $toasts = [];

        foreach (['success', 'warning', 'error'] as $type) {
            if (filled($message = session($type))) {
                $toasts[] = ['type' => $type, 'message' => (string) $message];
            }
        }

        $errors = session('errors');

        if ($errors instanceof ViewErrorBag && $errors->any()) {
            $toasts[] = ['type' => 'error', 'message' => self::errorMessage($errors->getBag('default'))];
        }

        return $toasts;
    }

    /** One line for a failed form: the error itself when there is one, else how many fields need fixing. */
    public static function errorMessage(MessageBag $errors): string
    {
        return $errors->count() === 1 ? $errors->first() : "Fix the {$errors->count()} fields marked in red.";
    }

    /**
     * The toast after a save: a warning when an edit changed nothing.
     *
     * @return array{0: string, 1: string} type and message
     */
    public static function savedToast(Resource $r, Model $model): array
    {
        return $model->wasRecentlyCreated || $model->wasChanged()
            ? ['success', $r::singular().' saved.']
            : ['warning', 'No changes to save.'];
    }

    public static function initials(string $name): string
    {
        return Str::upper(collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('')) ?: '?';
    }

    /**
     * Figures for the overview, built from each visible resource's created_at column.
     *
     * ponytail: loads created_at values for the last 14 days and month into PHP to stay database-agnostic;
     * switch to grouped SQL counts if a resource gets thousands of rows a day.
     */
    public static function dashboard(): array
    {
        $now = now();
        $weekStart = $now->copy()->startOfWeek(CarbonInterface::MONDAY);
        $lastWeekStart = $weekStart->copy()->subWeek();
        $monthStart = $now->copy()->startOfMonth();
        $sparkStart = $now->copy()->subDays(13)->startOfDay();
        $since = min($lastWeekStart, $monthStart, $sparkStart);

        $resources = [];
        $dates = [];
        $latest = [];

        foreach (self::visible() as $r) {
            $model = new ($r::$model);
            $created = [];

            if ($model->usesTimestamps()) {
                $column = $model->getCreatedAtColumn();
                $created = $r::$model::where($column, '>=', $since)->pluck($column)->map(fn ($d) => Carbon::parse($d))->all();
                $canEdit = fn (Model $m) => self::allows('update', $m) ? route('lara-admin.edit', [$r::uriKey(), $m->getKey()]) : null;

                foreach ($r::$model::latest($column)->limit(6)->get() as $m) {
                    $latest[] = [
                        'key' => $r::uriKey().'-'.$m->getKey(),
                        'title' => $r->title($m),
                        'resource' => $r::singular(),
                        'icon' => $r::$icon,
                        'at' => $m->{$column},
                        'date' => $m->{$column}?->format('j M Y'),
                        'url' => $canEdit($m),
                    ];
                }
            }

            $count = $r::$model::count();
            $resources[] = [
                'key' => $r::uriKey(),
                'label' => $r::label(),
                'singular' => Str::lower($r::singular()),
                'icon' => $r::$icon,
                'count' => $count,
                'week' => count(array_filter($created, fn ($d) => $d >= $weekStart)),
                'url' => route('lara-admin.index', $r::uriKey()),
                'createUrl' => self::allows('create', $r::$model) ? route('lara-admin.create', $r::uriKey()) : null,
            ];
            $dates = [...$dates, ...$created];
        }

        $countFrom = fn (CarbonInterface $from, ?CarbonInterface $to = null) => count(array_filter($dates, fn ($d) => $d >= $from && ($to === null || $d < $to)));
        $total = array_sum(array_column($resources, 'count'));
        $thisWeek = $countFrom($weekStart);
        $lastWeek = $countFrom($lastWeekStart, $weekStart);
        $month = $countFrom($monthStart);

        $days = [];
        foreach (range(0, 6) as $i) {
            $day = $weekStart->copy()->addDays($i);
            $days[] = ['label' => mb_substr($day->format('D'), 0, 2), 'count' => $countFrom($day, $day->copy()->addDay()), 'today' => $day->isToday()];
        }
        $peak = max(1, ...array_column($days, 'count'));
        foreach ($days as &$day) {
            $day['height'] = max(8, (int) round($day['count'] / $peak * 100));
        }
        unset($day);

        $spark = [];
        foreach (range(0, 13) as $i) {
            $day = $sparkStart->copy()->addDays($i);
            $spark[] = $countFrom($day, $day->copy()->addDay());
        }

        usort($latest, fn ($a, $b) => $b['at'] <=> $a['at']);
        $latest = array_map(fn ($row) => array_diff_key($row, ['at' => 0]), array_slice($latest, 0, 6));
        $monthShare = $total ? (int) round($month / $total * 100) : 0;

        return [
            'total' => $total,
            'resources' => $resources,
            'thisWeek' => $thisWeek,
            'lastWeek' => $lastWeek,
            'weekChange' => $lastWeek ? round(($thisWeek - $lastWeek) / $lastWeek * 100, 1) : null,
            'weekShare' => ($thisWeek + $lastWeek) ? (int) round($thisWeek / ($thisWeek + $lastWeek) * 100) : 50,
            'days' => $days,
            'month' => $month,
            'monthShare' => $monthShare,
            'gauge' => self::gaugeTicks($monthShare),
            'fortnight' => array_sum($spark),
            'spark' => self::sparkPaths($spark),
            'latest' => $latest,
        ];
    }

    /**
     * Ticks of a 270 degree gauge in a 200x200 box, the first $percent of them switched on.
     *
     * @return array<int, array{x1: float, y1: float, x2: float, y2: float, on: bool}>
     */
    public static function gaugeTicks(int $percent, int $ticks = 28): array
    {
        $on = (int) round($ticks * min(100, max(0, $percent)) / 100);
        $out = [];

        for ($i = 0; $i < $ticks; $i++) {
            $angle = deg2rad(135 + 270 * $i / ($ticks - 1));
            $out[] = [
                'x1' => round(100 + 74 * cos($angle), 2), 'y1' => round(100 + 74 * sin($angle), 2),
                'x2' => round(100 + 92 * cos($angle), 2), 'y2' => round(100 + 92 * sin($angle), 2),
                'on' => $i < $on,
            ];
        }

        return $out;
    }

    /**
     * Smooth line and filled area paths for a 300x100 sparkline.
     *
     * @param  int[]  $values
     * @return array{line: string, area: string}
     */
    public static function sparkPaths(array $values): array
    {
        $max = max(1, ...$values);
        $step = 300 / (count($values) - 1);
        $points = array_map(fn ($v, $i) => [$i * $step, 88 - $v / $max * 68], $values, array_keys($values));
        $line = sprintf('M%.1f %.1f', ...$points[0]);

        for ($i = 1; $i < count($points); $i++) {
            [$x0, $y0] = $points[$i - 1];
            [$x1, $y1] = $points[$i];
            $mid = ($x0 + $x1) / 2;
            $line .= sprintf(' C%.1f %.1f %.1f %.1f %.1f %.1f', $mid, $y0, $mid, $y1, $x1, $y1);
        }

        return ['line' => $line, 'area' => $line.' L300 100 L0 100 Z'];
    }

    public static function meta(Resource $r): array
    {
        return [
            'key' => $r::uriKey(),
            'label' => $r::label(),
            'singular' => $r::singular(),
            'url' => route('lara-admin.index', $r::uriKey()),
            'createUrl' => self::allows('create', $r::$model) ? route('lara-admin.create', $r::uriKey()) : null,
        ];
    }

    /**
     * The list page: one page of rows, searched, filtered and sorted.
     *
     * @param  array<string, string>  $filters  field name => chosen value
     */
    public static function index(Resource $r, string $search = '', ?string $sort = null, string $direction = 'asc', array $filters = [], ?int $perPage = null): array
    {
        ['query' => $query, 'fields' => $fields, 'sortable' => $sortable, 'sort' => $sort, 'direction' => $direction, 'search' => $search,
            'filterFields' => $filterFields, 'filterChoices' => $filterChoices, 'applied' => $applied] = self::listQuery($r, $search, $sort, $direction, $filters);

        $page = $query->paginate($perPage = self::perPage($perPage))->onEachSide(1)->withQueryString();

        $avatar = collect($r->visibleFields())->firstWhere('type', 'image');

        // One query per belongsTo column for the whole page, not one per row.
        $lookups = $fields->where('type', 'belongsTo')->mapWithKeys(fn (Field $f) => [
            $f->name => self::titles($f, $page->getCollection()->pluck($f->name)->all()),
        ])->all();

        return [
            'resource' => self::meta($r),
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'columns' => $fields->map(fn (Field $f) => [
                'name' => $f->name,
                'label' => $f->label,
                'type' => $f->type,
                'sortable' => $sortable->contains($f->name),
                'sorted' => $sort === $f->name ? $direction : null,
                // Clicking a sorted column flips its direction; a new column starts ascending.
                'sortUrl' => $sortable->contains($f->name) ? request()->fullUrlWithQuery([
                    'sort' => $f->name,
                    'direction' => $sort === $f->name && $direction === 'asc' ? 'desc' : 'asc',
                    'page' => null,
                ]) : null,
            ])->all(),
            'filters' => $filterFields->map(fn (Field $f) => [
                'name' => $f->name,
                'label' => $f->label,
                'value' => $applied[$f->name] ?? '',
                'options' => collect($filterChoices[$f->name])->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
            ])->all(),
            'actions' => array_map(fn (Action $a) => [
                'key' => $a->uriKey(),
                'name' => $a->name(),
                'destructive' => $a->destructive,
            ], self::actions($r)),
            'actionUrl' => route('lara-admin.action', $r::uriKey()),
            // The whole filtered list as CSV, and the bare URL that the ticked rows' ids[] are added to.
            'exportUrl' => route('lara-admin.export', array_filter([
                'resource' => $r::uriKey(),
                'search' => $search,
                'sort' => $sort,
                'direction' => $sort ? $direction : null,
                'filters' => $applied->all(),
            ])),
            'exportSelectedUrl' => route('lara-admin.export', $r::uriKey()),
            'rows' => $page->getCollection()->map(fn (Model $m) => [
                'id' => $m->getKey(),
                'title' => $r->title($m),
                'initials' => self::initials($r->title($m)),
                'avatar' => $avatar ? self::fileUrl($m->{$avatar->name}) : null,
                'cells' => $fields->mapWithKeys(fn (Field $f) => [$f->name => self::display($f, $m, $lookups[$f->name] ?? [])])->all(),
                'showUrl' => self::allows('view', $m) ? route('lara-admin.show', [$r::uriKey(), $m->getKey()]) : null,
                'editUrl' => self::allows('update', $m) ? route('lara-admin.edit', [$r::uriKey(), $m->getKey()]) : null,
                'deleteUrl' => self::allows('delete', $m) ? route('lara-admin.destroy', [$r::uriKey(), $m->getKey()]) : null,
            ])->all(),
            'pagination' => [
                'page' => $page->currentPage(),
                'last' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
                // Page numbers with "…" gaps: first, last and the pages around the current one.
                'links' => collect($page->linkCollection())->slice(1, -1)->map(fn (array $link) => [
                    'label' => $link['label'],
                    'page' => is_numeric($link['label']) ? (int) $link['label'] : null,
                    'url' => $link['url'],
                    'active' => $link['active'],
                ])->values()->all(),
                'perPage' => $perPage,
                'perPageOptions' => array_map(fn (int $n) => [
                    'value' => $n,
                    'url' => request()->fullUrlWithQuery(['per_page' => $n, 'page' => null]),
                ], self::perPageOptions()),
            ],
        ];
    }

    /**
     * The searched, filtered and sorted query behind the list and its CSV export.
     * Sort columns and filter values outside the resource's fields are dropped.
     *
     * @param  array<string, string>  $filters
     */
    private static function listQuery(Resource $r, string $search, ?string $sort, string $direction, array $filters): array
    {
        $fields = collect($r->visibleFields())->filter(fn (Field $f) => $f->showOnIndex)->values();
        $searchable = collect($r->visibleFields())->whereIn('type', ['text', 'email', 'textarea'])->pluck('name');
        $keyName = (new ($r::$model))->getKeyName();
        $search = trim($search);

        $sortable = $fields->reject(fn (Field $f) => in_array($f->type, ['belongsTo', 'belongsToMany'], true))->pluck('name');
        $sort = $sortable->contains($sort) ? $sort : null;
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        // Filters: yes/no, select and belongsTo fields.
        $filterFields = collect($r->visibleFields())->whereIn('type', ['boolean', 'select', 'belongsTo'])->values();
        $filterChoices = $filterFields->mapWithKeys(fn (Field $f) => [
            $f->name => $f->type === 'boolean' ? ['1' => 'Yes', '0' => 'No'] : $f->choices(),
        ]);
        $applied = $filterFields->mapWithKeys(fn (Field $f) => [$f->name => (string) ($filters[$f->name] ?? '')])
            ->filter(fn (string $v, string $name) => $v !== '' && array_key_exists($v, $filterChoices[$name]));

        // A many-to-many field shown in the list loads its links for the whole page in one query.
        $query = $r::$model::query()->with($fields->where('type', 'belongsToMany')->pluck('name')->all())
            ->when($search !== '' && $searchable->isNotEmpty(), fn (Builder $q) => $q->where(
                fn (Builder $q) => $searchable->each(fn ($column) => $q->orWhere($column, 'like', '%'.$search.'%'))
            ))
            ->tap(fn (Builder $q) => $applied->each(fn (string $v, string $name) => $q->where($name, $v)))
            ->when($sort, fn (Builder $q) => $q->orderBy($sort, $direction), fn (Builder $q) => $q->latest($keyName));

        return compact('query', 'fields', 'sortable', 'sort', 'direction', 'search', 'filterFields', 'filterChoices', 'applied');
    }

    /**
     * Streams the list as CSV: every visible field except passwords, with the same search, filters and sort.
     * With ids, only those records.
     *
     * @param  array<string, string>  $filters
     * @param  array<int, string|int>  $ids
     */
    public static function export(Resource $r, string $search = '', ?string $sort = null, string $direction = 'asc', array $filters = [], array $ids = []): StreamedResponse
    {
        $fields = collect($r->visibleFields())->reject(fn (Field $f) => $f->type === 'password')->values();
        $query = self::listQuery($r, $search, $sort, $direction, $filters)['query']->when($ids !== [], fn (Builder $q) => $q->whereKey($ids))
            ->with($fields->where('type', 'belongsToMany')->pluck('name')->all());

        return response()->streamDownload(function () use ($query, $fields) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}"); // BOM, so Excel reads the file as UTF-8
            fputcsv($out, ['ID', ...$fields->pluck('label')], escape: '');

            $query->lazy(500)->chunk(500)->each(function ($models) use ($out, $fields) {
                $lookups = $fields->where('type', 'belongsTo')->mapWithKeys(fn (Field $f) => [$f->name => self::titles($f, $models->pluck($f->name)->all())])->all();

                foreach ($models as $m) {
                    $cells = $fields->map(fn (Field $f) => blank($m->{$f->name}) && $f->type !== 'boolean' ? '' : self::display($f, $m, $lookups[$f->name] ?? []));
                    fputcsv($out, array_map(self::csvCell(...), [$m->getKey(), ...$cells]), escape: '');
                }
            });

            fclose($out);
        }, $r::uriKey().'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops spreadsheet apps from running a cell as a formula (CSV injection). */
    private static function csvCell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @return list<int> the "Rows per page" choices, always including the configured default */
    public static function perPageOptions(): array
    {
        $options = array_unique([10, 25, 50, 100, (int) config('lara-admin.per_page', 15)]);
        sort($options);

        return $options;
    }

    /** The asked-for page size when it is one of the choices, else the configured default. */
    public static function perPage(?int $perPage): int
    {
        return in_array($perPage, self::perPageOptions(), true) ? $perPage : (int) config('lara-admin.per_page', 15);
    }

    /** The detail page: every field except passwords, shown read-only. */
    public static function show(Resource $r, Model $model): array
    {
        $fields = collect($r->visibleFields())->reject(fn (Field $f) => $f->type === 'password');

        return [
            'resource' => self::meta($r),
            'heading' => $r->title($model),
            'fields' => $fields->map(fn (Field $f) => [
                'label' => $f->label,
                'type' => $f->type,
                'value' => self::display($f, $model, $f->type === 'belongsTo' ? self::titles($f, [$model->{$f->name}]) : []),
                'url' => in_array($f->type, ['file', 'image'], true) ? self::fileUrl($model->{$f->name}) : null,
            ])->values()->all(),
            'editUrl' => self::allows('update', $model) ? route('lara-admin.edit', [$r::uriKey(), $model->getKey()]) : null,
            'deleteUrl' => self::allows('delete', $model) ? route('lara-admin.destroy', [$r::uriKey(), $model->getKey()]) : null,
        ];
    }

    /**
     * Runs a list action on the ticked records, after checking the action's ability on each one.
     *
     * @param  array<int, string|int>  $ids
     */
    public static function runAction(Resource $r, string $key, array $ids): string
    {
        $action = collect(self::actions($r))->first(fn (Action $a) => $a->uriKey() === $key) ?? abort(404);
        $action->resource = $r;
        $models = $r::$model::query()->whereKey($ids)->get();

        if ($models->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'Select at least one record.']);
        }

        $models->each(fn (Model $m) => self::authorize($action->ability, $m));

        return $action->handle($models) ?? $action->name().' done on '.trans_choice('{1} 1 record|[2,*] :count records', $models->count()).'.';
    }

    /** @return Action[] the resource's actions that the user's role allows */
    private static function actions(Resource $r): array
    {
        return array_values(array_filter($r->actions(), fn (Action $a) => self::roleAllows($a->ability, $r::$model)));
    }

    /** Deletes a record and its uploaded files. Soft-deleted records keep their files, so a restore gets them back. */
    public static function delete(Resource $r, Model $model): void
    {
        $paths = collect($r->fields())->whereIn('type', ['file', 'image'])->map(fn (Field $f) => $model->{$f->name})->filter()->values()->all();
        $model->delete();

        if (! method_exists($model, 'trashed')) {
            Storage::disk(self::disk())->delete($paths);
        }
    }

    public static function disk(): string
    {
        return config('lara-admin.disk', 'public');
    }

    public static function fileUrl(?string $path): ?string
    {
        return filled($path) ? Storage::disk(self::disk())->url($path) : null;
    }

    /**
     * Titles of a belongsTo field's related records, by key.
     *
     * @param  array<int, mixed>  $ids
     * @return array<string|int, string>
     */
    private static function titles(Field $f, array $ids): array
    {
        $related = new $f->resource;
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => $id !== null && $id !== '')));

        return $ids === [] ? [] : $related::$model::query()->whereKey($ids)->get()
            ->mapWithKeys(fn (Model $m) => [$m->getKey() => $related->title($m)])->all();
    }

    public static function form(Resource $r, Model $model): array
    {
        $editing = $model->exists;

        return [
            'resource' => self::meta($r),
            'editing' => $editing,
            'heading' => $editing ? $r->title($model) : 'New '.Str::lower($r::singular()),
            'action' => $editing ? route('lara-admin.update', [$r::uriKey(), $model->getKey()]) : route('lara-admin.store', $r::uriKey()),
            'method' => $editing ? 'PUT' : 'POST',
            'fields' => array_map(fn (Field $f) => [
                'name' => $f->name,
                'label' => $f->label,
                'type' => $f->type,
                'value' => match ($f->type) {
                    'password' => '',
                    'boolean' => (bool) $model->{$f->name},
                    'date' => $model->{$f->name} ? Carbon::parse($model->{$f->name})->format('Y-m-d') : '',
                    // The input starts empty; the current file is shown beside it and kept unless a new one is chosen.
                    'file', 'image' => null,
                    // The linked records' keys, as strings to match the options.
                    'belongsToMany' => $editing ? $model->{$f->name}()->allRelatedIds()->map(fn ($id) => (string) $id)->all() : [],
                    default => (string) $model->{$f->name},
                },
                // A list, not a map, so the order survives JSON (numeric keys would be re-sorted by JS).
                'options' => in_array($f->type, ['select', 'belongsTo', 'belongsToMany'], true)
                    ? collect($f->choices())->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->values()->all()
                    : [],
                'file' => in_array($f->type, ['file', 'image'], true) && filled($model->{$f->name})
                    ? ['url' => self::fileUrl($model->{$f->name}), 'name' => basename($model->{$f->name})]
                    : null,
                'placeholder' => $f->placeholder ?? ($f->type === 'password' ? '············' : $f->label),
                'hint' => match (true) {
                    $f->type === 'password' && $editing => 'Leave blank to keep the current password.',
                    $f->type === 'image' => 'JPG, PNG, GIF or WebP, up to 5 MB.',
                    $f->type === 'file' => Str::upper(implode(', ', $f->types)).', up to 10 MB.',
                    $f->type === 'belongsToMany' => 'Hold Ctrl (or ⌘ on a Mac) to choose more than one.',
                    default => null,
                },
            ], $r->visibleFields()),
        ];
    }

    /** Validates and saves. Throws ValidationException with errors keyed by field name. */
    public static function save(Resource $r, Model $model, array $input): Model
    {
        $fields = collect($r->visibleFields());

        foreach ($fields->where('type', 'boolean') as $f) {
            $input[$f->name] = filter_var($input[$f->name] ?? false, FILTER_VALIDATE_BOOL);
        }

        // A multi-select with nothing chosen sends nothing at all: that means no links.
        foreach ($fields->where('type', 'belongsToMany') as $f) {
            $input[$f->name] = array_values(array_filter((array) ($input[$f->name] ?? []), fn ($id) => $id !== null && $id !== ''));
        }

        foreach ($fields->whereIn('type', ['select', 'date', 'belongsTo']) as $f) {
            if (($input[$f->name] ?? null) === '') {
                $input[$f->name] = null;
            }
        }

        // No new upload: keep the current file. Anything that isn't an upload is ignored.
        foreach ($fields->whereIn('type', ['file', 'image']) as $f) {
            if (! ($input[$f->name] ?? null) instanceof UploadedFile) {
                unset($input[$f->name]);
            }
        }

        $rules = $fields->mapWithKeys(fn (Field $f) => [$f->name => $f->resolveRules($model->exists ? $model : null)])->all();
        $data = Validator::make($input, $rules, [], $fields->mapWithKeys(fn (Field $f) => [$f->name => Str::lower($f->label)])->all())->validate();

        // Blank password on edit keeps the current one. Hashing is left to the model's 'hashed' cast.
        if ($model->exists) {
            foreach ($fields->where('type', 'password') as $f) {
                if (blank($data[$f->name] ?? null)) {
                    unset($data[$f->name]);
                }
            }
        }

        $replaced = [];

        foreach ($fields->whereIn('type', ['file', 'image']) as $f) {
            if (($data[$f->name] ?? null) instanceof UploadedFile) {
                $replaced[] = $model->getOriginal($f->name);
                $data[$f->name] = $data[$f->name]->store($r::uriKey(), self::disk());
            }
        }

        // Links go to the pivot table after the record is saved, so a new record has its key. All or nothing.
        $links = Arr::only($data, $fields->where('type', 'belongsToMany')->pluck('name')->all());

        DB::transaction(function () use ($model, $data, $links) {
            $model->fill(Arr::except($data, array_keys($links)))->save();

            foreach ($links as $relation => $ids) {
                $model->{$relation}()->sync($ids);
            }
        });

        // The old files go only once the record points at the new ones.
        Storage::disk(self::disk())->delete(array_values(array_filter($replaced)));

        return $model;
    }

    public static function deletedMessage(Resource $r, string $title): string
    {
        return "{$title} deleted.";
    }

    /** @param  array<string|int, string>  $lookup  related titles by key, for belongsTo */
    public static function display(Field $f, Model $m, array $lookup = []): string
    {
        $v = $m->{$f->name};

        return match (true) {
            $f->type === 'boolean' => $v ? 'Yes' : 'No',
            $f->type === 'belongsToMany' => $v->map(fn (Model $related) => (new $f->resource)->title($related))->implode(', ') ?: '—',
            $v === null || $v === '' => '—',
            $f->type === 'date' => Carbon::parse($v)->format('j M Y'),
            $f->type === 'select' => $f->options[$v] ?? (string) $v,
            $f->type === 'belongsTo' => $lookup[$v] ?? '#'.$v,
            in_array($f->type, ['file', 'image'], true) => basename((string) $v),
            default => (string) $v,
        };
    }

    /** Renders a page with the configured frontend. Livewire pages are mounted by the controller instead. */
    public static function render(string $page, array $props, string $title)
    {
        if (self::usesInertia()) {
            return Inertia::render($page, $props + ['title' => $title]);
        }

        return view('lara-admin::blade.'.Str::lower($page), $props + ['title' => $title]);
    }

    /** Stylesheet URL stamped with the file's modification time, so browsers never keep a stale copy. */
    public static function cssUrl(): string
    {
        return route('lara-admin.css', ['v' => filemtime(self::cssPath())]);
    }

    public static function cssPath(): string
    {
        return __DIR__.'/../resources/css/admin.css';
    }

    /** The Vite instance for the panel's own Vue/React bundle, kept apart from the app's build. */
    public static function vite(): Vite
    {
        return app(Vite::class)->useHotFile(public_path('lara-admin.hot'))->useBuildDirectory('build/lara-admin');
    }
}
