{{-- Application switcher: other BISU systems, from config('extrack.app_switcher') until BISU provides a portal. --}}
@php($apps = (array) config('extrack.app_switcher', []))
<div class="menu" x-data="{ open: false }" @click.outside="open = false"
     @keydown.escape.stop="open = false; $refs.button.focus()">
    <button type="button" class="icon-button" x-ref="button" @click="open = !open"
            :aria-expanded="open.toString()" aria-haspopup="true" aria-controls="app-switcher" aria-label="BISU systems">
        <x-icon name="apps" />
    </button>
    <div class="popover" id="app-switcher" x-show="open" x-cloak x-transition.origin.top.right>
        <div class="popover-head">
            <h2>BISU systems</h2>
        </div>
        @if (count($apps))
            <ul class="app-grid">
                @foreach ($apps as $app)
                    <li>
                        <a class="app-tile" href="{{ $app['url'] ?? '#' }}">
                            <span class="app-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($app['name'] ?? '?', 0, 1)) }}</span>
                            <span class="app-name">{{ $app['name'] ?? '' }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="popover-empty">No other BISU systems yet.</p>
        @endif
        <p class="popover-note">You are in <b translate="no">EXTRACK</b>, the repository of completed extension services.</p>
    </div>
</div>
