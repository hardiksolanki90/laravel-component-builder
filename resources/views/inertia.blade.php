<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('lara-admin::partials.head')
    @php($vite = \LaraAdmin\Panel::vite())
    @if (\LaraAdmin\Panel::frontend() === 'react')
        {{ $vite->reactRefresh() }}
        {{ $vite(['resources/js/admin/app.jsx']) }}
    @else
        {{ $vite(['resources/js/admin/app.js']) }}
    @endif
    @inertiaHead
</head>
<body class="la">
    @inertia
</body>
</html>
