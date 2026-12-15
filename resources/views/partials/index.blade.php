{{-- Shared by the Blade page and the Livewire component; $live switches search, filters, sorting, selection and paging to Livewire. --}}
@php
    use Illuminate\Support\Str;
    $noun = Str::lower($resource['singular']);
    $nouns = Str::lower($resource['label']);
    $hasActions = count($actions) > 0 && count($rows) > 0;
    $bulkForm = 'la-bulk-'.$resource['key'];
    $ids = array_map('strval', array_column($rows, 'id'));
    $allSelected = $live && $ids !== [] && array_diff($ids, $selected) === [];
@endphp
<div class="la-heading">
    <div>
        <h1>{{ $resource['label'] }}</h1>
        <p class="la-breadcrumb">@if (config('lara-admin.dashboard'))<a href="{{ route('lara-admin.dashboard') }}">Overview</a> / @endif{{ number_format($pagination['total']) }} {{ Str::plural($noun, $pagination['total']) }}{{ $search !== '' ? ' matching “'.$search.'”' : '' }}</p>
    </div>
    <div class="la-table-tools">
        @if ($live)
            @foreach ($filters as $f)
                <select class="la-table-search la-filter" wire:model.live="filterValues.{{ $f['name'] }}" aria-label="Filter by {{ Str::lower($f['label']) }}">
                    <option value="">{{ $f['label'] }}: All</option>
                    @foreach ($f['options'] as $o)<option value="{{ $o['value'] }}">{{ $o['label'] }}</option>@endforeach
                </select>
            @endforeach
            <input class="la-table-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search {{ $nouns }}" aria-label="Search {{ $nouns }}">
        @else
            {{-- One form, so searching keeps the filters and sort, and filtering keeps the search. --}}
            <form class="la-table-tools" method="GET" role="search">
                @if ($sort)<input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}">@endif
                @if (request()->filled('per_page'))<input type="hidden" name="per_page" value="{{ $pagination['perPage'] }}">@endif
                @foreach ($filters as $f)
                    <select class="la-table-search la-filter" name="filters[{{ $f['name'] }}]" onchange="this.form.submit()" aria-label="Filter by {{ Str::lower($f['label']) }}">
                        <option value="">{{ $f['label'] }}: All</option>
                        @foreach ($f['options'] as $o)<option value="{{ $o['value'] }}" @selected($f['value'] === $o['value'])>{{ $o['label'] }}</option>@endforeach
                    </select>
                @endforeach
                <input class="la-table-search" type="search" name="search" value="{{ $search }}" placeholder="Search {{ $nouns }}" aria-label="Search {{ $nouns }}">
            </form>
        @endif
        <a class="la-btn la-btn--tonal" href="{{ $exportUrl }}" download><i class="ti ti-download" aria-hidden="true"></i>Export</a>
        @if ($resource['createUrl'])
            <a class="la-btn" href="{{ $resource['createUrl'] }}"><i class="ti ti-plus" aria-hidden="true"></i>New {{ $noun }}</a>
        @endif
    </div>
</div>


<section class="la-card">
    @if ($hasActions)
        @if ($live)
            @if ($selected !== [])
                <div class="la-bulk">
                    <span><strong>{{ count($selected) }}</strong> selected</span>
                    <select class="la-table-search la-filter" wire:model="action" aria-label="Action">
                        @foreach ($actions as $a)<option value="{{ $a['key'] }}">{{ $a['name'] }}</option>@endforeach
                    </select>
                    <button class="la-btn" type="button" wire:click="runAction" wire:confirm="Run this action on {{ count($selected) }} {{ Str::plural($noun, count($selected)) }}?">Run</button>
                    <a class="la-btn la-btn--tonal" href="{{ $exportSelectedUrl }}?{{ http_build_query(['ids' => array_values($selected)]) }}" download><i class="ti ti-download" aria-hidden="true"></i>Export selected</a>
                    @error('ids')<span class="la-error">{{ $message }}</span>@enderror
                </div>
            @endif
        @else
            <form id="{{ $bulkForm }}" class="la-bulk" method="POST" action="{{ $actionUrl }}" data-la-bulk hidden
                  onsubmit="var o = this.elements.action.selectedOptions[0]; return ! o.dataset.confirm || confirm(o.dataset.confirm.replace(':n', this.querySelector('[data-la-count]').textContent))">
                @csrf
                <span><strong data-la-count>0</strong> selected</span>
                <select class="la-table-search la-filter" name="action" aria-label="Action">
                    @foreach ($actions as $a)
                        <option value="{{ $a['key'] }}" @if ($a['destructive']) data-confirm="{{ $a['name'] }} :n {{ $nouns }}? This can't be undone." @endif>{{ $a['name'] }}</option>
                    @endforeach
                </select>
                <button class="la-btn" type="submit">Run</button>
                <button class="la-btn la-btn--tonal" type="button" data-la-export="{{ $exportSelectedUrl }}"><i class="ti ti-download" aria-hidden="true"></i>Export selected</button>
            </form>
        @endif
    @endif
    @error('ids')@unless ($live)<div class="la-bulk"><span class="la-error">{{ $message }}</span></div>@endunless @enderror

    <div class="la-table-wrap">
        <table class="la-table">
            <thead>
            <tr>
                @if ($hasActions)
                    <th class="la-cell-check" scope="col">
                        @if ($live)
                            <input type="checkbox" aria-label="Select all on this page" @checked($allSelected) wire:click="$set('selected', {{ Js::from($allSelected ? [] : $ids) }})">
                        @else
                            <input type="checkbox" aria-label="Select all on this page" data-la-select-all>
                        @endif
                    </th>
                @endif
                <th class="la-cell-id" scope="col">ID</th>
                @foreach ($columns as $c)
                    <th scope="col" @if ($c['sorted']) aria-sort="{{ $c['sorted'] === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        @if ($c['sortable'])
                            @php($icon = ['asc' => 'ti-arrow-up', 'desc' => 'ti-arrow-down'][$c['sorted']] ?? 'ti-arrows-sort')
                            @if ($live)
                                <button class="la-sort" type="button" wire:click="sortBy('{{ $c['name'] }}')">{{ $c['label'] }}<i class="ti {{ $icon }}" aria-hidden="true"></i></button>
                            @else
                                <a class="la-sort" href="{{ $c['sortUrl'] }}">{{ $c['label'] }}<i class="ti {{ $icon }}" aria-hidden="true"></i></a>
                            @endif
                        @else
                            {{ $c['label'] }}
                        @endif
                    </th>
                @endforeach
                <th class="la-cell-acts" scope="col">Actions</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr wire:key="row-{{ $row['id'] }}">
                    @if ($hasActions)
                        <td class="la-cell-check">
                            @if ($live)
                                <input type="checkbox" value="{{ $row['id'] }}" wire:model.live="selected" aria-label="Select {{ $row['title'] }}">
                            @else
                                <input type="checkbox" name="ids[]" value="{{ $row['id'] }}" form="{{ $bulkForm }}" data-la-select aria-label="Select {{ $row['title'] }}">
                            @endif
                        </td>
                    @endif
                    <td class="la-cell-id">#{{ $row['id'] }}</td>
                    @foreach ($columns as $c)
                        @if ($loop->first)
                            <td><div class="la-cell-main">@if ($row['avatar'])<img class="la-avatar la-avatar--sm" src="{{ $row['avatar'] }}" alt="">@else<span class="la-avatar la-avatar--sm">{{ $row['initials'] }}</span>@endif
                                @if ($row['showUrl'])<a href="{{ $row['showUrl'] }}"><strong>{{ $row['cells'][$c['name']] }}</strong></a>@else<strong>{{ $row['cells'][$c['name']] }}</strong>@endif
                            </div></td>
                        @else
                            <td>{{ $row['cells'][$c['name']] }}</td>
                        @endif
                    @endforeach
                    <td class="la-cell-acts">
                        @if ($row['showUrl'])<a class="la-icon-btn" href="{{ $row['showUrl'] }}" aria-label="View {{ $row['title'] }}"><i class="ti ti-eye"></i></a>@endif
                        @if ($row['editUrl'])<a class="la-icon-btn" href="{{ $row['editUrl'] }}" aria-label="Edit {{ $row['title'] }}"><i class="ti ti-pencil"></i></a>@endif
                        @if ($row['deleteUrl'])
                            @if ($live)
                                <button class="la-icon-btn la-icon-btn--danger" type="button" wire:click="delete('{{ $row['id'] }}')"
                                        wire:confirm="Delete {{ $row['title'] }}? This can't be undone." aria-label="Delete {{ $row['title'] }}"><i class="ti ti-trash"></i></button>
                            @else
                                <form method="POST" action="{{ $row['deleteUrl'] }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="Delete {{ $row['title'] }}? This can't be undone.">
                                    @csrf @method('DELETE')
                                    <button class="la-icon-btn la-icon-btn--danger" type="submit" aria-label="Delete {{ $row['title'] }}"><i class="ti ti-trash"></i></button>
                                </form>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="la-empty" colspan="{{ count($columns) + 2 + ($hasActions ? 1 : 0) }}">
                    @if ($search !== '' || collect($filters)->contains(fn ($f) => $f['value'] !== ''))
                        No {{ $nouns }} match. Try a different search or filter.
                    @else
                        No {{ $nouns }} yet. @if ($resource['createUrl'])<a href="{{ $resource['createUrl'] }}">Add the first one</a>.@endif
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="la-pager">
        <span>Showing {{ $pagination['from'] ?? 0 }} to {{ $pagination['to'] ?? 0 }} of {{ number_format($pagination['total']) }} entries</span>
        <div class="la-pager-controls">
            <label class="la-per-page">Rows per page
                @if ($live)
                    <select class="la-table-search la-filter" wire:model.live="perPage">
                        @foreach ($pagination['perPageOptions'] as $o)<option value="{{ $o['value'] }}" @selected($o['value'] === $pagination['perPage'])>{{ $o['value'] }}</option>@endforeach
                    </select>
                @else
                    <select class="la-table-search la-filter" onchange="location.href = this.value">
                        @foreach ($pagination['perPageOptions'] as $o)<option value="{{ $o['url'] }}" @selected($o['value'] === $pagination['perPage'])>{{ $o['value'] }}</option>@endforeach
                    </select>
                @endif
            </label>
            <nav aria-label="Pages">
                @if ($live)
                    <button class="la-page-btn" type="button" wire:click="previousPage" @disabled($pagination['page'] === 1) aria-label="Previous page"><i class="ti ti-chevron-left"></i></button>
                @elseif ($pagination['prev'])
                    <a class="la-page-btn" href="{{ $pagination['prev'] }}" aria-label="Previous page"><i class="ti ti-chevron-left"></i></a>
                @else
                    <span class="la-page-btn" aria-disabled="true"><i class="ti ti-chevron-left"></i></span>
                @endif
                @foreach ($pagination['links'] as $link)
                    @if ($link['page'] === null)
                        <span class="la-page-gap" aria-hidden="true">…</span>
                    @elseif ($link['active'])
                        <span class="la-page-btn la-page-btn--current" aria-current="page">{{ $link['page'] }}</span>
                    @elseif ($live)
                        <button class="la-page-btn" type="button" wire:click="gotoPage({{ $link['page'] }})" aria-label="Page {{ $link['page'] }}">{{ $link['page'] }}</button>
                    @else
                        <a class="la-page-btn" href="{{ $link['url'] }}" aria-label="Page {{ $link['page'] }}">{{ $link['page'] }}</a>
                    @endif
                @endforeach
                @if ($live)
                    <button class="la-page-btn" type="button" wire:click="nextPage" @disabled($pagination['page'] === $pagination['last']) aria-label="Next page"><i class="ti ti-chevron-right"></i></button>
                @elseif ($pagination['next'])
                    <a class="la-page-btn" href="{{ $pagination['next'] }}" aria-label="Next page"><i class="ti ti-chevron-right"></i></a>
                @else
                    <span class="la-page-btn" aria-disabled="true"><i class="ti ti-chevron-right"></i></span>
                @endif
            </nav>
        </div>
    </div>
</section>
