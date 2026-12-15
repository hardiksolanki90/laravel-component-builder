@extends('lara-admin::layout')
@section('content')
<div class="la-heading">
    <div>
        <h1>Resource builder</h1>
        <p class="la-breadcrumb">Developer / Resource builder</p>
    </div>
    <a class="la-btn" href="{{ $newUrl }}"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>
</div>

@if ($saved)
<section class="la-card la-builder-section">
    <div class="la-card-header">
        <div>
            <h2 class="la-card-title">Built resources</h2>
            <p class="la-card-subtitle">Saved in database/lara-admin. Run a resource's migration to create its table and add it to the menu.</p>
        </div>
    </div>
    <div class="la-table-wrap">
        <table class="la-table">
            <thead><tr><th>Model</th><th>Table</th><th>Status</th><th class="la-cell-acts"><span class="la-sr">Actions</span></th></tr></thead>
            <tbody>
            @foreach ($saved as $item)
                <tr>
                    <td><strong>{{ $item['model'] }}</strong></td>
                    <td><code>{{ $item['table'] }}</code></td>
                    <td>
                        @if ($item['live'] && $item['pending'])<span class="la-badge la-badge--soft">Changes pending</span>
                        @elseif ($item['live'])<span class="la-badge la-badge--success">In the menu</span>
                        @elseif ($item['migrated'])<span class="la-badge la-badge--soft">Table ready</span>
                        @else<span class="la-badge la-badge--soft">Migration pending</span>@endif
                    </td>
                    <td class="la-cell-acts">
                        <div class="la-builder-inline">
                            <a class="la-btn la-btn--soft" href="{{ $item['editUrl'] }}">Edit</a>
                            @if ($item['pending'] && ! $item['runnable'])
                                <span class="la-hint">Review the new migration, then run php artisan migrate.</span>
                            @elseif ($item['pending'] || ! $item['live'])
                                <form class="la-builder-inline" method="POST" action="{{ $item['migrateUrl'] }}">
                                    @csrf
                                    <label class="la-sr" for="pw-{{ $item['model'] }}">Your password</label>
                                    <input class="la-table-search" type="password" id="pw-{{ $item['model'] }}" name="password" placeholder="Your password" autocomplete="current-password" required>
                                    <button class="la-btn la-btn--tonal" type="submit">{{ $item['pending'] ? 'Run migration' : 'Add to menu' }}</button>
                                </form>
                            @else
                                <a class="la-btn la-btn--tonal" href="{{ $item['url'] }}">Open</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@else
<section class="la-card la-empty">
    <h2 class="la-card-title">No resources built yet</h2>
    <p>Name a model and list its columns. The builder writes the migration, model and panel files for you.</p>
    <a class="la-btn" href="{{ $newUrl }}"><i class="ti ti-plus" aria-hidden="true"></i>New resource</a>
</section>
@endif
@endsection
