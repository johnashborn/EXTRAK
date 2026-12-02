{{-- Left sidebar. Links and abilities come from App\View\Components\Shell\Sidebar. --}}
<aside class="sidebar" id="sidebar" aria-label="Main">
    <div class="sidebar-head">
        <span class="sidebar-title">Menu</span>
        <button type="button" class="icon-button" @click="nav = false" aria-label="Close menu">
            <x-icon name="x" />
        </button>
    </div>

    @if ($addService)
        @if ($addService['url'])
            <a href="{{ $addService['url'] }}" class="btn btn-primary btn-block sidebar-cta" @if ($addService['active']) aria-current="page" @endif>
                <x-icon name="plus" /> {{ $addService['label'] }}
            </a>
        @else
            <span class="btn btn-primary btn-block sidebar-cta is-disabled" aria-disabled="true"><x-icon name="plus" /> {{ $addService['label'] }}</span>
        @endif
    @endif

    <nav class="sidebar-nav">
        @foreach ($groups as $heading => $links)
            <div class="nav-group">
                @if ($heading !== '')
                    <p class="nav-heading">{{ $heading }}</p>
                @endif
                <ul>
                    @foreach ($links as $link)
                        <li>
                            @if ($link['url'])
                                <a href="{{ $link['url'] }}" class="nav-item {{ $link['active'] ? 'is-active' : '' }}" @if ($link['active']) aria-current="page" @endif>
                                    <x-icon :name="$link['icon']" /> <span>{{ $link['label'] }}</span>
                                </a>
                            @else
                                <span class="nav-item is-disabled" aria-disabled="true" title="Coming in a later build">
                                    <x-icon :name="$link['icon']" /> <span>{{ $link['label'] }}</span> <span class="soon">Soon</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="sidebar-foot">
        <span class="sidebar-scope-label">Viewing</span>
        <span class="sidebar-scope">{{ $scope }}</span>
    </div>
</aside>
