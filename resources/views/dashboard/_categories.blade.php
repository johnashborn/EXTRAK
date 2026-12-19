<section class="panel dash-fill" aria-labelledby="cat-title">
    <header class="panel-head"><h2 id="cat-title">By category</h2></header>
    @if ($stats['by_category'] === [])
        <p class="empty">No published services in {{ $year }} yet.</p>
    @else
        @php($topCat = max(array_column($stats['by_category'], 'services')))
        <ul class="cat-list">
            @foreach ($stats['by_category'] as $row)
                {{-- Records with no category have nothing to filter by, so that line is not a link. --}}
                @php($tag = $row['id'] ? 'a' : 'div')
                <li>
                    <{{ $tag }} class="cat-row" @if ($row['id']) href="{{ route('services.index', array_filter(['category_id' => $row['id'], 'campus_id' => $campusId, 'year' => $year])) }}" @endif>
                    <span class="cat-name">{{ $row['category'] }}</span>
                    <span class="cat-bar" aria-hidden="true"><i data-grow="right" style="width: {{ round($row['services'] / $topCat * 100) }}%"></i></span>
                    <span class="cat-n">{{ $row['services'] }}</span>
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    @endif
</section>
