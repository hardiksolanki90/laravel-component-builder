<?php

namespace LaraAdmin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraAdmin\Panel;

class ResourceController extends Controller
{
    public function dashboard()
    {
        // The home page keeps the menu: the first resource that doesn't open full screen, if there is one.
        $visible = Panel::visible();
        $first = collect($visible)->first(fn ($r) => ! Panel::fullScreen($r::uriKey())) ?? ($visible[0] ?? null);
        if (! config('lara-admin.dashboard') && $first) {
            return redirect()->route('lara-admin.index', $first::uriKey());
        }

        return Panel::render('Dashboard', ['stats' => Panel::dashboard(), 'today' => now()->format('l j F Y')], 'Overview');
    }

    public function index(Request $request, string $resource)
    {
        $r = Panel::resource($resource);
        Panel::authorize('viewAny', $r::$model);

        if (Panel::frontend() === 'livewire') {
            return view('lara-admin::livewire.page', ['title' => $r::label(), 'component' => 'lara-admin.index', 'params' => ['resourceKey' => $resource]]);
        }

        return Panel::render('Index', Panel::index(
            $r,
            (string) $request->query('search', ''),
            $request->query('sort'),
            (string) $request->query('direction', 'asc'),
            (array) $request->query('filters', []),
            $request->integer('per_page') ?: null,
        ), $r::label());
    }

    public function export(Request $request, string $resource)
    {
        $r = Panel::resource($resource);
        Panel::authorize('viewAny', $r::$model);

        return Panel::export(
            $r,
            (string) $request->query('search', ''),
            $request->query('sort'),
            (string) $request->query('direction', 'asc'),
            (array) $request->query('filters', []),
            (array) $request->query('ids', []),
        );
    }

    public function show(string $resource, string $id)
    {
        $r = Panel::resource($resource);
        $model = $r::$model::findOrFail($id);
        Panel::authorize('view', $model);
        $props = Panel::show($r, $model);

        return Panel::render('Show', $props, $props['heading']);
    }

    public function action(Request $request, string $resource)
    {
        $r = Panel::resource($resource);
        $message = Panel::runAction($r, (string) $request->input('action'), (array) $request->input('ids', []));

        return redirect()->back(fallback: route('lara-admin.index', $resource))->with('success', $message);
    }

    public function create(string $resource)
    {
        return $this->form($resource, null);
    }

    public function edit(string $resource, string $id)
    {
        return $this->form($resource, $id);
    }

    private function form(string $resource, ?string $id)
    {
        $r = Panel::resource($resource);
        $model = $id ? $r::$model::findOrFail($id) : new ($r::$model);
        Panel::authorize($id ? 'update' : 'create', $id ? $model : $r::$model);
        $props = Panel::form($r, $model);

        if (Panel::frontend() === 'livewire') {
            return view('lara-admin::livewire.page', ['title' => $props['heading'], 'component' => 'lara-admin.form', 'params' => ['resourceKey' => $resource, 'recordId' => $id]]);
        }

        return Panel::render('Form', $props, $props['heading']);
    }

    public function store(Request $request, string $resource)
    {
        $r = Panel::resource($resource);
        Panel::authorize('create', $r::$model);
        [$type, $message] = Panel::savedToast($r, Panel::save($r, new ($r::$model), $request->all()));

        return redirect()->route('lara-admin.index', $resource)->with($type, $message);
    }

    public function update(Request $request, string $resource, string $id)
    {
        $r = Panel::resource($resource);
        $model = $r::$model::findOrFail($id);
        Panel::authorize('update', $model);
        [$type, $message] = Panel::savedToast($r, Panel::save($r, $model, $request->all()));

        return redirect()->route('lara-admin.index', $resource)->with($type, $message);
    }

    public function destroy(string $resource, string $id)
    {
        $r = Panel::resource($resource);
        $model = $r::$model::findOrFail($id);
        Panel::authorize('delete', $model);
        $title = $r->title($model);
        Panel::delete($r, $model);

        return redirect()->route('lara-admin.index', $resource)->with('success', Panel::deletedMessage($r, $title));
    }
}
