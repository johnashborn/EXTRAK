{{-- Notification center. $items and $unread come from App\View\Components\Shell\NotificationCenter. --}}
<div class="menu" x-data="{ open: false }" @click.outside="open = false"
     @keydown.escape.stop="open = false; $refs.button.focus()">
    <button type="button" class="icon-button" x-ref="button" @click="open = !open"
            :aria-expanded="open.toString()" aria-haspopup="true" aria-controls="notification-center"
            aria-label="Notifications{{ $unread ? ", {$unread} unread" : '' }}">
        <x-icon name="bell" />
        @if ($unread)
            <span class="count-badge" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </button>

    <div class="popover popover-wide" id="notification-center" x-show="open" x-cloak x-transition.origin.top.right>
        <div class="popover-head">
            <h2>Notifications</h2>
            @if ($unread)
                <span class="chip chip-primary">{{ $unread }} unread</span>
            @endif
        </div>

        @if ($items->isEmpty())
            <p class="popover-empty">You're all caught up. Newly published records and account changes show here.</p>
        @else
            <ul class="notice-list">
                @foreach ($items as $item)
                    @php($tag = $item['url'] ? 'a' : 'div')
                    <li>
                        <{{ $tag }} class="notice {{ $item['unread'] ? 'is-unread' : '' }}" @if ($item['url']) href="{{ $item['url'] }}" @endif>
                            <span class="notice-dot" aria-hidden="true"></span>
                            <span class="notice-body">
                                <span class="notice-text">{{ $item['message'] }}</span>
                                <time datetime="{{ $item['at'] }}">{{ $item['when'] }}</time>
                                @if ($item['unread'])
                                    <span class="sr-only">Unread</span>
                                @endif
                            </span>
                        </{{ $tag }}>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($unread)
            <form method="POST" action="{{ route('notifications.read') }}" class="popover-foot">
                @csrf
                <button type="submit" class="btn btn-ghost btn-sm btn-block"><x-icon name="check" /> Mark all as read</button>
            </form>
        @endif
    </div>
</div>
