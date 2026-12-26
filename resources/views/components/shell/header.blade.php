{{-- University header: the app on the left; the app switcher, notification center and user menu on the right. --}}
@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->reject(fn ($part) => str_ends_with($part, '.'))
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->take(2)
        ->implode('');
    $settingsUrl = Route::has('settings.index') ? route('settings.index') : null;
@endphp
<header class="shell-header">
    <div class="header-start">
        <button type="button" class="icon-button nav-toggle" @click="nav = !nav" :aria-expanded="nav.toString()"
                aria-controls="sidebar" aria-label="Menu">
            <x-icon name="menu" />
        </button>
        <a href="{{ route('dashboard') }}" class="brand">
            <x-brand-mark />
            <span class="brand-text">
                <span class="brand-name" translate="no">EXTRACK</span>
                <span class="brand-sub">Bohol Island State University</span>
            </span>
        </a>
    </div>

    <div class="header-end">
        <x-shell.theme-toggle class="icon-button theme-in-header" />
        <x-shell.app-switcher />
        <x-shell.notification-center />

        <div class="menu" x-data="{ open: false }" @click.outside="open = false"
             @keydown.escape.stop="open = false; $refs.button.focus()">
            <button type="button" class="user-button" x-ref="button" @click="open = !open"
                    :aria-expanded="open.toString()" aria-haspopup="true" aria-controls="user-menu">
                <span class="avatar" aria-hidden="true">{{ $initials ?: '?' }}</span>
                <span class="user-text">
                    <span class="user-name">{{ $user->name }}</span>
                    <span class="user-role">{{ $user->role->label() }}</span>
                </span>
                <x-icon name="chevron-down" class="chevron" />
            </button>

            <div class="popover popover-user" id="user-menu" x-show="open" x-cloak x-motion.pop>
                <div class="user-card">
                    <span class="avatar avatar-lg" aria-hidden="true">{{ $initials ?: '?' }}</span>
                    <span class="user-card-text">
                        <span class="user-card-name">{{ $user->name }}</span>
                        <span class="user-card-meta">{{ $user->email }}</span>
                        <span class="user-card-meta">{{ $user->role->label() }} · {{ $user->campus ? $user->campus->name.' Campus' : 'All campuses' }}</span>
                    </span>
                </div>
                <div class="menu-list">
                    @if ($user->hasAbility('manage_reference'))
                        @if ($settingsUrl)
                            <a class="menu-item" href="{{ $settingsUrl }}"><x-icon name="settings" /> Settings</a>
                        @else
                            <span class="menu-item is-disabled" aria-disabled="true"><x-icon name="settings" /> Settings <span class="soon">Soon</span></span>
                        @endif
                    @endif
                    {{-- On a phone the header has no room for the button, so it is here. --}}
                    <button type="button" class="menu-item theme-in-menu" data-theme-toggle aria-pressed="false">
                        <x-icon name="moon" class="icon theme-moon" /><x-icon name="sun" class="icon theme-sun" />
                        Dark mode <span class="theme-state" aria-hidden="true"></span>
                    </button>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="menu-item"><x-icon name="log-out" /> Sign out</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>
