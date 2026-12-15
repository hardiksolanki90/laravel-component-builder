<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('lara-admin::partials.head')
    <title>Sign in – {{ config('app.name') }}</title>
</head>
<body class="la">
<main class="la-auth">
    <button class="la-icon-btn la-theme-toggle la-auth-theme" type="button" data-la-theme aria-label="Switch between light and dark mode"><i class="ti ti-moon" aria-hidden="true"></i><i class="ti ti-sun" aria-hidden="true"></i></button>
    <section class="la-card la-auth-card">
        <a class="la-logo" href="{{ route('lara-admin.login') }}">
            <span class="la-logo-mark" aria-hidden="true">{{ mb_substr(config('app.name'), 0, 1) }}</span>
            <span class="la-logo-text">{{ config('app.name') }}</span>
        </a>
        <h1>Welcome to {{ config('app.name') }}</h1>
        <p class="la-auth-sub">Sign in to your account to manage your records.</p>

        <form class="la-auth-form" method="POST" action="{{ route('lara-admin.login.store') }}">
            @csrf
            <div>
                <div class="la-float">
                    <input class="la-input" type="email" id="email" name="email" value="{{ old('email') }}" placeholder="john@example.com"
                           autocomplete="username" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    <label for="email">Email</label>
                </div>
                @error('email')<p class="la-error" id="email-error">{{ $message }}</p>@enderror
            </div>
            <div class="la-float">
                <input class="la-input" type="password" id="password" name="password" placeholder="············" autocomplete="current-password" required>
                <label for="password">Password</label>
            </div>
            <label class="la-check"><input type="checkbox" name="remember" value="1"> Remember me</label>
            <button class="la-btn la-btn--block" type="submit">Sign in</button>
        </form>
    </section>
</main>
<script>@json(\LaraAdmin\Panel::toasts()).forEach(function (t) { laToast(t.type, t.message); });</script>
</body>
</html>
