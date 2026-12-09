<section class="panel panel-flush dash-fill" aria-labelledby="recent-title">
    <header class="panel-head dash-head">
        <h2 id="recent-title">Recently published</h2>
        <a href="{{ route('services.index', ['year' => $year] + ($campusId ? ['campus_id' => $campusId] : [])) }}" class="btn btn-secondary btn-sm">Open the repository <x-icon name="arrow-right" /></a>
    </header>
    @if ($stats['recent']->isEmpty())
        <p class="empty dash-pad">No published services in {{ $year }} yet.</p>
    @else
        <ul class="dash-list">
            @foreach ($stats['recent'] as $service)
                <li>
                    <a href="{{ route('services.show', $service) }}" class="dash-row">
                        <span class="dash-row-main">
                            <b>{{ $service->title ?: 'Untitled service' }}</b>
                            <span class="cell-secondary">{{ $service->campus->name }} · {{ $service->category?->name ?? 'No category' }}</span>
                        </span>
                        <span class="dash-row-side">
                            {{ $service->published_at?->format('M j, Y') }}
                            <span class="cell-secondary">{{ number_format((int) $service->beneficiaries) }} reached</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
