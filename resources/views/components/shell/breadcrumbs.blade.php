{{-- A lone crumb only repeats the page title, so it renders nothing. Breadcrumbs above the page title. $items: list of ['label' => string, 'url' => ?string]; the last is the current page. --}}
@props(['items' => []])
@if (count($items) > 1)
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <ol>
            @foreach ($items as $item)
                <li>
                    @if (! $loop->last && ! empty($item['url']))
                        <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                    @elseif ($loop->last)
                        <span aria-current="page">{{ $item['label'] }}</span>
                    @else
                        <span>{{ $item['label'] }}</span>
                    @endif
                    @unless ($loop->last)
                        <x-icon name="chevron-right" class="crumb-sep" />
                    @endunless
                </li>
            @endforeach
        </ol>
    </nav>
@endif
