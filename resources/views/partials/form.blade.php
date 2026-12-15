{{-- Shared by the Blade page and the Livewire component. --}}
@php($noun = strtolower($resource['singular']))
<div class="la-heading">
    <div>
        <h1>{{ $heading }}</h1>
        <p class="la-breadcrumb">@if (config('lara-admin.dashboard'))<a href="{{ route('lara-admin.dashboard') }}">Overview</a> / @endif<a href="{{ $resource['url'] }}">{{ $resource['label'] }}</a> / {{ $editing ? 'Edit' : 'New' }}</p>
    </div>
</div>

<section class="la-card">
    <div class="la-card-header">
        <div>
            <h2 class="la-card-title">{{ $editing ? $resource['singular'].' details' : 'New '.$noun }}</h2>
            <p class="la-card-subtitle">{{ $editing ? 'Update the fields, then save your changes.' : 'Fill in the fields, then create the '.$noun.'.' }}</p>
        </div>
    </div>
    <form class="la-card-body" @if ($live) wire:submit="save" @else method="POST" action="{{ $action }}" enctype="multipart/form-data" @endif novalidate>
        @unless ($live)
            @csrf
            @if ($method === 'PUT') @method('PUT') @endif
        @endunless

        <div class="la-form">
            @foreach ($fields as $field)
                @include('lara-admin::partials.field', ['field' => $field, 'live' => $live])
            @endforeach
        </div>

        <div class="la-form-acts" style="margin-top:24px">
            <button class="la-btn" type="submit" @if ($live) wire:loading.attr="disabled" @endif>{{ $editing ? 'Save changes' : 'Create '.$noun }}</button>
            <a class="la-btn la-btn--soft" href="{{ $resource['url'] }}">Cancel</a>
        </div>
    </form>
</section>
