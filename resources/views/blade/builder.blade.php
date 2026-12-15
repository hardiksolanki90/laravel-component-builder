@extends('lara-admin::layout')
@section('content')
@php
    $blankRow = ['type' => 'text', 'on_index' => true, 'on_form' => true];
    // After a failed preview the form refills from what was sent; after a good one, from the previewed definition.
    $form = old('fields') ? old() : ($definition ?? ['timestamps' => true, 'fields' => [$blankRow]]);
    $rows = ($form['fields'] ?? []) ?: [$blankRow];
    $statusLabels = [
        'create' => ['New', 'la-badge--success'],
        'unchanged' => ['Unchanged', 'la-badge--soft'],
        'overwrite' => ['Will be updated', 'la-badge--success'],
        'edited' => ['Changed by hand', 'la-badge--danger'],
        'conflict' => ['Already exists', 'la-badge--danger'],
    ];
@endphp
<div class="la-heading">
    <div>
        <h1>{{ $title }}</h1>
        <p class="la-breadcrumb">Developer / <a href="{{ $indexUrl }}">Resource builder</a> / {{ $editing ?? 'New resource' }}</p>
    </div>
    @if ($editing)<a class="la-btn la-btn--soft" href="{{ $newUrl }}"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>@endif
</div>


<form class="la-builder la-builder-layout" method="POST" action="{{ $previewUrl }}" novalidate data-la-builder>
    @csrf
    @if ($editing)<input type="hidden" name="editing" value="{{ $editing }}">@endif

    <div class="la-builder-main">
        <section class="la-card">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">Name and menu</h2>
                    <p class="la-card-subtitle">{{ $editing ? 'A table that exists gets a new migration for the change.' : 'Nothing is written until you preview the files and confirm.' }}</p>
                </div>
            </div>
            <div class="la-card-body la-form">
                @unless ($editing)
                    <div class="la-field la-form-full">
                        <div class="la-float">
                            <input class="la-input la-builder-component" id="b-component" name="component" value="{{ $form['component'] ?? '' }}" placeholder="Blog post" autocomplete="off" aria-describedby="b-component-hint">
                            <label for="b-component">Component name</label>
                        </div>
                        <p class="la-hint" id="b-component-hint">Say it the way you would: Blog post. Fills in the model and table names.</p>
                    </div>
                @endunless
                @foreach ([
                    ['model', 'Model name', 'Post', 'Singular, in StudlyCase: Post, BlogPost.'],
                    ['table', 'Table name', 'Worked out from the model name', 'Leave empty for the usual plural: posts.'],
                    ['icon', 'Menu icon', 'database', 'Click to choose an icon, or type a Tabler icon name.'],
                    ['label', 'Menu label', 'Worked out from the model name', 'Leave empty for the plural: Posts.'],
                ] as [$key, $label, $placeholder, $hint])
                    <div class="la-field">
                        <div class="la-float">
                            <input class="la-input" id="b-{{ $key }}" name="{{ $key }}" value="{{ $form[$key] ?? '' }}" placeholder="{{ $placeholder }}" autocomplete="off" @readonly($editing && in_array($key, ['model', 'table'], true))
                                   @if ($errors->has($key)) aria-invalid="true" @endif aria-describedby="b-{{ $key }}-hint">
                            <label for="b-{{ $key }}">{{ $label }}</label>
                            @if ($key === 'icon')<i class="ti ti-{{ ($form['icon'] ?? '') ?: 'database' }} la-icon-preview" aria-hidden="true" data-la-icon-preview></i>@endif
                        </div>
                        <p class="la-hint" id="b-{{ $key }}-hint">{{ $hint }}</p>
                        @error($key)<p class="la-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </section>

        <section class="la-card">
            <div class="la-card-header">
                <div>
                    <h2 class="la-card-title">Columns</h2>
                    <p class="la-card-subtitle">The first column you add names each record in lists and messages. To link another resource, choose Has many or Belongs to many as the type.</p>
                </div>
            </div>
            <div class="la-card-body">
                @error('fields')<p class="la-error">{{ $message }}</p>@enderror
                @error('has_many')<p class="la-error">{{ $message }}</p>@enderror
                @error('belongs_to_many')<p class="la-error">{{ $message }}</p>@enderror
                <div class="la-schema">
                    <div class="la-schema-head" aria-hidden="true"><span></span><span>Column</span><span>Type</span><span>Required</span></div>
                    <div class="la-schema-row is-fixed">
                        <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-key"></i></span>
                        <span class="la-schema-fixed-name">id</span>
                        <span class="la-schema-note">Number, added for you</span>
                    </div>
                    <div class="la-schema-rows" data-la-rows data-next="{{ max(array_map('intval', array_keys($rows))) + 1 }}">
                        @foreach ($rows as $i => $f)
                            @include('lara-admin::partials.builder-field', ['i' => $i, 'f' => $f])
                        @endforeach
                    </div>
                    <button class="la-schema-add" type="button" data-la-add-row><i class="ti ti-plus" aria-hidden="true"></i>Add column</button>
                    <label class="la-schema-row is-fixed is-optional">
                        <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-clock"></i></span>
                        <span class="la-schema-fixed-name">created_at, updated_at</span>
                        <span class="la-schema-note">When each record was added and last changed</span>
                        <span class="la-check"><input type="checkbox" name="timestamps" value="1" @checked($form['timestamps'] ?? false)> Include</span>
                    </label>
                    <label class="la-schema-row is-fixed is-optional">
                        <span class="la-schema-icon" aria-hidden="true"><i class="ti ti-trash-x"></i></span>
                        <span class="la-schema-fixed-name">deleted_at</span>
                        <span class="la-schema-note">Deleted records are kept and can be restored</span>
                        <span class="la-check"><input type="checkbox" name="soft_deletes" value="1" @checked($form['soft_deletes'] ?? false)> Include</span>
                    </label>
                </div>
                <template data-la-row-template>@include('lara-admin::partials.builder-field', ['i' => '__i__', 'f' => $blankRow + ['id' => '__id__']])</template>
            </div>
        </section>
    </div>

    <aside class="la-card la-builder-aside">
        <div class="la-card-header">
            <div>
                <h2 class="la-card-title">Files</h2>
                <p class="la-card-subtitle">Written when you confirm the preview.</p>
            </div>
        </div>
        <div class="la-card-body">
            <ul class="la-builder-files-list">
                <li class="la-builder-file is-fixed">
                    <i class="ti ti-circle-check" aria-hidden="true"></i>
                    <span><strong>Migration</strong><code data-la-path="database/migrations/…_{table}_table.php"></code></span>
                </li>
                <li class="la-builder-file is-fixed">
                    <i class="ti ti-circle-check" aria-hidden="true"></i>
                    <span><strong>Model</strong><code data-la-path="app/Models/{model}.php"></code></span>
                </li>
                <li class="la-builder-file is-fixed">
                    <i class="ti ti-circle-check" aria-hidden="true"></i>
                    <span><strong>Panel resource</strong><code data-la-path="app/Http/Resources/Admin/{model}Resource.php"></code></span>
                </li>
                <li class="la-builder-file">
                    <input type="checkbox" id="b-factory" name="factory" value="1" @checked($form['factory'] ?? false)>
                    <label for="b-factory"><strong>Factory</strong><code data-la-path="database/factories/{model}Factory.php"></code><span class="la-hint">Fake records for tests.</span></label>
                </li>
                <li class="la-builder-file">
                    <input type="checkbox" id="b-seeder" name="seeder" value="1" @checked($form['seeder'] ?? false) data-la-seeder>
                    <label for="b-seeder"><strong>Seeder</strong><code data-la-path="database/seeders/{model}Seeder.php"></code><span class="la-hint">Adds 10 sample records. Needs the factory.</span></label>
                </li>
                <li class="la-builder-file">
                    <input type="checkbox" id="b-policy" name="policy" value="1" @checked($form['policy'] ?? false)>
                    <label for="b-policy"><strong>Policy</strong><code data-la-path="app/Policies/{model}Policy.php"></code><span class="la-hint">Allows everything until you tighten it.</span></label>
                </li>
                <li class="la-builder-file">
                    <input type="checkbox" id="b-api" name="api" value="1" @checked($form['api'] ?? false)>
                    <label for="b-api"><strong>JSON API</strong><code data-la-path="app/Http/Controllers/{model}Controller.php"></code><span class="la-hint">With two form requests and an API resource.</span></label>
                </li>
                <li class="la-builder-file">
                    <input type="checkbox" id="b-test" name="test" value="1" @checked($form['test'] ?? false)>
                    <label for="b-test"><strong>Feature test</strong><code data-la-path="tests/Feature/{model}ResourceTest.php"></code><span class="la-hint">Opens the panel pages for this resource.</span></label>
                </li>
            </ul>
            <button class="la-btn la-builder-submit" type="submit">{{ $editing ? 'Preview changes' : 'Preview files' }}</button>
        </div>
    </aside>
</form>

@if ($preview)
<section class="la-card la-builder-section" id="preview">
    <div class="la-card-header">
        <div>
            <h2 class="la-card-title">Preview</h2>
            <p class="la-card-subtitle">Open a file to read it. Files changed by hand, or not made by the builder, are kept unless you tick them.</p>
        </div>
    </div>
    <form class="la-card-body" method="POST" action="{{ $storeUrl }}">
        @csrf
        <input type="hidden" name="plan" value="{{ $planHash }}">
        <ul class="la-builder-files">
            @foreach ($preview as $file)
                <li>
                    <details>
                        <summary><span class="la-badge {{ $statusLabels[$file['status']][1] }}">{{ $statusLabels[$file['status']][0] }}</span> <code>{{ $file['path'] }}</code></summary>
                        <pre class="la-builder-code"><code>{{ $file['diff'] ?? $file['contents'] }}</code></pre>
                    </details>
                    @if (in_array($file['status'], ['edited', 'conflict'], true))
                        <label class="la-check la-builder-overwrite"><input type="checkbox" name="overwrite[]" value="{{ $file['path'] }}"> Replace this file</label>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($sql)
            <h3 class="la-builder-heading">SQL the migration will run</h3>
            <pre class="la-builder-code"><code>{{ $sql }}</code></pre>
        @endif
        <div class="la-builder-confirm">
            <div class="la-field">
                <div class="la-float">
                    <input class="la-input" type="password" id="b-password" name="password" placeholder="Your password" autocomplete="current-password" required @error('password') aria-invalid="true" @enderror>
                    <label for="b-password">Your password</label>
                </div>
                @error('password')<p class="la-error">{{ $message }}</p>@enderror
            </div>
            <button class="la-btn" type="submit">Write files</button>
        </div>
    </form>
</section>
@endif

@if ($deleteUrl)
<section class="la-card la-builder-section">
    <div class="la-card-header">
        <div>
            <h2 class="la-card-title">Delete {{ $editing }}</h2>
            <p class="la-card-subtitle">Takes it out of the menu and removes the files the builder made. Files changed by hand are kept.</p>
        </div>
    </div>
    <form class="la-card-body" method="POST" action="{{ $deleteUrl }}">
        @csrf
        @method('DELETE')
        <label class="la-check"><input type="checkbox" name="drop_table" value="1"> Also remove the table and every record in it</label>
        <div class="la-builder-confirm">
            <div class="la-field">
                <div class="la-float">
                    <input class="la-input" type="password" id="b-delete-password" name="password" placeholder="Your password" autocomplete="current-password" required>
                    <label for="b-delete-password">Your password</label>
                </div>
            </div>
            <button class="la-btn la-btn--danger" type="submit">Delete {{ $editing }}</button>
        </div>
    </form>
</section>
@endif

<script>
(function () {
    var form = document.querySelector('[data-la-builder]');
    var rows = form.querySelector('[data-la-rows]');
    var template = form.querySelector('[data-la-row-template]');
    var component = form.querySelector('#b-component');

    // "Blog posts" → { model: 'BlogPost', table: 'blog_posts' }. ponytail: English plurals by rule; irregular ones (person, child) need fixing by hand.
    function namesFor(component) {
        var words = component.replace(/([a-z0-9])([A-Z])/g, '$1 $2').toLowerCase().split(/[^a-z0-9]+/).filter(Boolean);
        if (!words.length) return { model: '', table: '' };
        var last = words.pop();
        var one = /(ss|us|is)$/.test(last) ? last : /ies$/.test(last) ? last.slice(0, -3) + 'y' : /(ch|sh|x|ss)es$/.test(last) ? last.slice(0, -2) : last.replace(/s$/, '');
        var many = one.replace(/([^aeiou])y$/, '$1ie').replace(/(s|x|z|ch|sh)$/, '$1e') + 's';
        return { model: words.concat(one).map(function (w) { return w[0].toUpperCase() + w.slice(1); }).join(''), table: words.concat(many).join('_') };
    }

    var icon = form.querySelector('#b-icon');
    var preview = form.querySelector('[data-la-icon-preview]');
    function showIcon() { preview.className = 'ti ti-' + (icon.value.trim() || 'database') + ' la-icon-preview'; }
    icon.addEventListener('input', showIcon);
    icon.addEventListener('click', function () {
        laPickIcon(icon.value).then(function (name) { if (name) { icon.value = name; showIcon(); } });
    });

    // The file paths in the Files list follow the model and table names.
    var model = form.querySelector('#b-model');
    var table = form.querySelector('#b-table');
    function showPaths() {
        var guess = namesFor(model.value);
        var names = { model: model.value.trim() || 'Post', table: table.value.trim() || guess.table || 'posts' };
        form.querySelectorAll('[data-la-path]').forEach(function (el) {
            el.textContent = el.dataset.laPath.replace(/\{(model|table)\}/g, function (m, key) { return names[key]; });
        });
    }
    if (component) {
        component.addEventListener('input', function () {
            var names = namesFor(component.value);
            model.value = names.model;
            table.value = names.table;
            showPaths();
        });
    }
    model.addEventListener('input', showPaths);
    table.addEventListener('input', showPaths);
    showPaths();

    // The seeder fills the table through the factory, so it needs one.
    var factory = form.querySelector('#b-factory');
    var seeder = form.querySelector('[data-la-seeder]');
    function syncSeeder() { seeder.disabled = ! factory.checked; if (! factory.checked) { seeder.checked = false; } }
    factory.addEventListener('change', syncSeeder);
    syncSeeder();

    // Shows only the inputs that apply to the row's type. Types with a setting to fill in open the settings.
    var typeIcons = @json($typeIcons);
    function sync(row, typeChanged) {
        var type = row.querySelector('[data-la-type]').value;
        row.querySelectorAll('[data-show]').forEach(function (el) { el.hidden = el.dataset.show.split(' ').indexOf(type) < 0; });
        row.querySelector('[data-la-type-icon]').className = 'ti ti-' + typeIcons[type];
        if (typeChanged && ['select', 'belongsTo', 'hasMany', 'belongsToMany'].indexOf(type) >= 0) { toggle(row, true); }
    }
    function toggle(row, open) {
        var button = row.querySelector('[data-la-settings]');
        open = open === undefined ? button.getAttribute('aria-expanded') !== 'true' : open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        row.querySelector('.la-schema-settings').hidden = ! open;
    }

    rows.querySelectorAll('[data-la-row]').forEach(function (row) { sync(row, false); });
    rows.addEventListener('change', function (e) {
        if (e.target.matches('[data-la-type]')) { sync(e.target.closest('[data-la-row]'), true); }
    });
    rows.addEventListener('click', function (e) {
        var remove = e.target.closest('[data-la-remove]');
        if (remove && rows.children.length > 1) { remove.closest('[data-la-row]').remove(); }
        if (e.target.closest('[data-la-settings]')) { toggle(e.target.closest('[data-la-row]')); }
    });
    form.querySelector('[data-la-add-row]').addEventListener('click', function () {
        var i = Number(rows.dataset.next);
        rows.dataset.next = i + 1;
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__i__/g, i).replace('__id__', Math.random().toString(36).slice(2, 10)));
        sync(rows.lastElementChild, false);
        rows.lastElementChild.querySelector('input:not([type=hidden])').focus();
    });
})();
</script>
@endsection
