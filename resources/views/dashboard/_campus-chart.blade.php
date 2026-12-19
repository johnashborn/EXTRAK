{{-- Services per campus: one column per campus. Each column links to the repository filtered to that campus and year; the numbers are always printed. --}}
@php
    $rows = $stats['by_campus'];
    $max = max(1, ...[...array_column($rows, "services"), 1]);
    $avg = count($rows) ? $stats['services'] / count($rows) : 0;
    $top = collect($rows)->sortByDesc('services')->first();
@endphp
<article class="panel cc" aria-labelledby="cc-title">
    <header class="panel-head">
        <h2 id="cc-title">Services by campus, {{ $year }}</h2>
    </header>

    @if ($stats["services"] === 0 || $rows === [])
        <div class="empty-state">
            <x-icon name="dashboard" class="empty-icon" />
            <h3>No published services in {{ $year }} yet</h3>
            <p>Columns appear here once a campus publishes a record that ended in {{ $year }}.</p>
        </div>
    @else
        <div class="cc-body">
            <div class="cc-side">
                <p class="cc-say">{{ $top['campus'] }} leads with {{ $top['services'] }} {{ Str::plural('service', $top['services']) }}, reaching {{ number_format($top['reached']) }} {{ Str::plural('person', $top['reached']) }}.</p>
                <dl class="cc-key">
                    <div><dt><i aria-hidden="true"></i>Services</dt><dd>{{ number_format($stats['services']) }}</dd></div>
                    <div><dt>Average per campus</dt><dd>{{ number_format($avg, 1) }}</dd></div>
                </dl>
                <p class="cc-note">Select a column to open that campus's records for {{ $year }}.</p>
            </div>
            <ol class="cc-plot">
                @foreach ($rows as $row)
                    <li class="cc-row">
                        <a class="cc-col" href="{{ route('services.index', ['campus_id' => $row['id'], 'year' => $year]) }}"
                           aria-label="{{ $row['campus'] }}: {{ $row['services'] }} {{ Str::plural('service', $row['services']) }}, {{ number_format($row['reached']) }} {{ Str::plural('person', $row['reached']) }} reached">
                            <span class="cc-val">{{ $row['services'] }}</span>
                            <span class="cc-track">
                                <span class="cc-bar {{ $row['services'] === 0 ? 'is-zero' : '' }}" data-grow="up" style="height: {{ round($row['services'] / $max * 100, 2) }}%"></span>
                            </span>
                            <span class="cc-name">{{ $row['campus'] }}</span>
                            <span class="cc-count">{{ number_format($row['reached']) }} reached</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</article>
