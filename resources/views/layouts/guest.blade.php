{{-- Signed-out pages: the university header and footer, no sidebar or user menu. <x-layouts.guest :title>. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#330066">
    <title>{{ $title }} · EXTRACK</title>
    @include('partials.favicons')
    @include('partials.theme')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="shell shell-guest">
<a class="skip-link" href="#main">Skip to content</a>
<div class="page-progress" data-page-progress aria-hidden="true"></div>

<header class="shell-header">
    <div class="header-start">
        <a href="{{ url('/') }}" class="brand">
            <x-brand-mark />
            <span class="brand-text">
                <span class="brand-name" translate="no">EXTRACK</span>
                <span class="brand-sub">Bohol Island State University</span>
            </span>
        </a>
    </div>
    <div class="header-end">
        <x-shell.theme-toggle />
        @auth
            <a class="btn btn-secondary btn-sm" href="{{ route('dashboard') }}">Go to the dashboard</a>
        @else
            @unless (request()->routeIs('login'))
                <a class="btn btn-secondary btn-sm" href="{{ route('login') }}">Sign in</a>
            @endunless
        @endauth
    </div>
</header>

<main id="main" class="guest-main {{ $wide ? 'is-wide' : '' }}" tabindex="-1">
    {{ $slot }}
</main>

<x-shell.footer />
<x-shell.toast />
</body>
</html>
