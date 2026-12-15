@php($shell = \LaraAdmin\Panel::shared())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('lara-admin::partials.head')
    <title>{{ $title ?? 'Admin' }} – {{ $shell['app'] }}</title>
</head>
<body class="la">
@unless ($shell['fullScreen'])
<aside class="la-menu" aria-label="Main menu">
    <div class="la-menu-brand">
        <a class="la-logo" href="{{ $shell['dashboardUrl'] }}">
            <span class="la-logo-mark" aria-hidden="true">{{ mb_substr($shell['app'], 0, 1) }}</span>
            <span class="la-logo-text">{{ $shell['app'] }}</span>
        </a>
        <button class="la-icon-btn la-menu-close" type="button" data-la-menu aria-label="Close menu"><i class="ti ti-x"></i></button>
    </div>
    <nav class="la-menu-inner">
        @if ($shell['showDashboard'])
        <a class="la-menu-link" href="{{ $shell['dashboardUrl'] }}" @if ($shell['onDashboard']) aria-current="page" @endif>
            <i class="ti ti-smart-home" aria-hidden="true"></i><span>Overview</span>
        </a>
        @endif
        @if ($shell['nav'])
            <p class="la-menu-header">Resources</p>
            @foreach ($shell['nav'] as $item)
                <a class="la-menu-link" href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif>
                    <i class="ti ti-{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        @endif
        @if ($shell['builder'])
            <p class="la-menu-header">Developer</p>
            <a class="la-menu-link" href="{{ $shell['builder']['url'] }}" @if ($shell['builder']['active']) aria-current="page" @endif>
                <i class="ti ti-hammer" aria-hidden="true"></i><span>Resource builder</span>
            </a>
        @endif
    </nav>
</aside>
<div class="la-overlay" data-la-menu></div>
@endunless

<div @class(['la-page', 'la-page--full' => $shell['fullScreen']])>
    @unless ($shell['fullScreen'])
    <div class="la-navbar-wrap">
        <header class="la-navbar">
            <button class="la-icon-btn la-menu-toggle" type="button" data-la-menu aria-label="Open menu"><i class="ti ti-menu-2"></i></button>
            @if ($shell['search']['url'])
                <form class="la-search" method="GET" action="{{ $shell['search']['url'] }}" role="search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" name="search" value="{{ $shell['search']['value'] }}" placeholder="{{ $shell['search']['placeholder'] }} [CTRL + K]" aria-label="{{ $shell['search']['placeholder'] }}">
                </form>
            @else
                <div class="la-search"></div>
            @endif
            <button class="la-icon-btn la-theme-toggle" type="button" data-la-theme aria-label="Switch between light and dark mode"><i class="ti ti-moon" aria-hidden="true"></i><i class="ti ti-sun" aria-hidden="true"></i></button>
            @if ($shell['user'])
                <details class="la-user">
                    <summary aria-label="Account menu"><span class="la-avatar">{{ $shell['user']['initials'] }}</span><span class="la-online"></span></summary>
                    <div class="la-dropdown">
                        <div class="la-dropdown-user">
                            <span class="la-avatar">{{ $shell['user']['initials'] }}</span>
                            <div style="min-width:0"><strong>{{ $shell['user']['name'] }}</strong><small>{{ $shell['user']['email'] }}</small></div>
                        </div>
                        <form method="POST" action="{{ $shell['logoutUrl'] }}">@csrf
                            <button class="la-dropdown-item" type="submit"><i class="ti ti-logout" aria-hidden="true"></i>Log out</button>
                        </form>
                    </div>
                </details>
            @endif
        </header>
    </div>
    @endunless

    <main class="la-content" id="main">
        @if ($shell['fullScreen'])
            <a class="la-full-exit" href="{{ $shell['dashboardUrl'] }}"><i class="ti ti-arrow-left" aria-hidden="true"></i>Back to {{ $shell['app'] }}</a>
        @endif
        @yield('content')
    </main>
    @unless ($shell['fullScreen'])<footer class="la-footer">© {{ date('Y') }} {{ $shell['app'] }}</footer>@endunless
</div>
<script>@json($shell['toasts']).forEach(function (t) { laToast(t.type, t.message); });</script>
</body>
</html>
