@extends('lara-admin::layout')
@section('content')
    <div class="la-heading">
        <div>
            <h1>{{ $heading }}</h1>
            <p class="la-breadcrumb">@if (config('lara-admin.dashboard'))<a href="{{ route('lara-admin.dashboard') }}">Overview</a> / @endif<a href="{{ $resource['url'] }}">{{ $resource['label'] }}</a> / {{ $heading }}</p>
        </div>
        <div class="la-table-tools">
            @if ($deleteUrl)
                <form method="POST" action="{{ $deleteUrl }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="Delete {{ $heading }}? This can't be undone.">
                    @csrf @method('DELETE')
                    <button class="la-btn la-btn--danger" type="submit"><i class="ti ti-trash" aria-hidden="true"></i>Delete</button>
                </form>
            @endif
            @if ($editUrl)<a class="la-btn" href="{{ $editUrl }}"><i class="ti ti-pencil" aria-hidden="true"></i>Edit</a>@endif
        </div>
    </div>

    <section class="la-card">
        <div class="la-card-header"><div><h2 class="la-card-title">{{ $resource['singular'] }} details</h2></div></div>
        <dl class="la-details">
            @foreach ($fields as $f)
                <div><dt>{{ $f['label'] }}</dt><dd>
                    @if ($f['type'] === 'image' && $f['url'])<img class="la-detail-image" src="{{ $f['url'] }}" alt="{{ $f['label'] }}">
                    @elseif ($f['type'] === 'file' && $f['url'])<a href="{{ $f['url'] }}" target="_blank" rel="noopener"><i class="ti ti-download" aria-hidden="true"></i> {{ $f['value'] }}</a>
                    @else{{ $f['value'] }}@endif
                </dd></div>
            @endforeach
        </dl>
    </section>
@endsection
