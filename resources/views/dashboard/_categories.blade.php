<section class="panel dash-fill" aria-labelledby="cat-title">
    <header class="panel-head"><h2 id="cat-title">By category</h2></header>
    @if ($stats['by_category'] === [])
        <p class="empty">No published services in {{ $year }} yet.</p>
    @else
        @php($topCat = max(array_column($stats['by_category'], 'services')))
        <ul class="cat-list">
            @foreach ($stats['by_category'] as $row)
                <li>
                    <span class="cat-name">{{ $row['category'] }}</span>
                    <span class="cat-bar" aria-hidden="true"><i data-grow="right" style="width: {{ round($row['services'] / $topCat * 100) }}%"></i></span>
                    <span class="cat-n">{{ $row['services'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</section>
