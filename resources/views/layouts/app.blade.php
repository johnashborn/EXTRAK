{{-- The signed-in BISU shell. Rendered by App\View\Components\Layouts\App: <x-layouts.app :title :breadcrumbs>. --}}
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
    {{ $head ?? '' }}
</head>
{{-- The phone menu takes the focus when it opens, keeps Tab out of the page behind it, and gives the focus back. --}}
<body class="shell" x-data="{ nav: false }" x-init="$watch('nav', (open) => $nextTick(() => document.querySelector(open ? '#sidebar .sidebar-head button' : '.nav-toggle')?.focus()))" :class="{ 'nav-open': nav }" @keydown.escape.window="nav = false">
<a class="skip-link" href="#main">Skip to content</a>
<div class="page-progress" data-page-progress aria-hidden="true"></div>
<div class="shell-art" aria-hidden="true"></div>

<x-shell.header />

<div class="shell-body">
    <x-shell.sidebar />
    <div class="shell-scrim" x-show="nav" x-cloak x-transition.opacity @click="nav = false" aria-hidden="true"></div>

    <main id="main" class="main" tabindex="-1" :inert="nav">
        <div class="main-inner">
            <x-shell.breadcrumbs :items="$breadcrumbs" />

            <header class="page-head">
                <div class="page-head-text">
                    <h1>{{ $heading }}</h1>
                    @isset($lead)
                        <p class="page-lead">{{ $lead }}</p>
                    @endisset
                </div>
                @isset($actions)
                    <div class="page-actions">{{ $actions }}</div>
                @endisset
            </header>

            {{ $slot }}
        </div>
    </main>
</div>

<x-shell.footer />
<x-shell.toast />
@stack('scripts')
</body>
</html>
