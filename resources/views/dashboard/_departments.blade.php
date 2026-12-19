{{-- Services per department of one campus for the chosen year. Each busy row opens the repository filtered the same way;
     departments with no services that year share one quiet line at the end. --}}
@php
    $busy = array_values(array_filter($departments, fn (array $row) => $row['services'] > 0));
    $idle = array_values(array_filter($departments, fn (array $row) => $row['services'] === 0));
    $topDept = $busy === [] ? 1 : max(array_column($busy, 'services'));
@endphp
<section class="panel panel-flush" aria-labelledby="dept-title">
    <header class="panel-head dash-head">
        <h2 id="dept-title">By department</h2>
        @if ($picker ?? false)
            <form method="GET" action="{{ route('dashboard') }}" class="year-picker dept-picker">
                <input type="hidden" name="year" value="{{ $year }}">
                <label for="dept-campus">Campus</label>
                <select id="dept-campus" name="dept_campus" onchange="this.form.submit()">
                    @foreach ($campuses as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $deptCampus?->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-secondary btn-sm">Show</button></noscript>
            </form>
        @else
            <span class="panel-meta">{{ $deptCampus->name }} Campus, {{ $year }}</span>
        @endif
    </header>
    @if ($departments === [])
        <p class="empty dash-pad dash-empty">No departments are listed for this campus yet.</p>
    @else
        @if ($busy === [])
            <p class="empty dash-pad dash-empty">No published services in {{ $year }} yet.</p>
        @else
            <ul class="dash-list">
                @foreach ($busy as $row)
                    <li>
                        <a href="{{ route('services.index', array_filter(['campus_id' => $deptCampus->id, 'department_id' => $row['id'], 'year' => $year])) }}"
                           @class(['dash-row', 'dept-row', 'is-unassigned' => $row['id'] === null])>
                            <span class="dash-row-main">
                                <b>{{ $row['code'] }}</b>
                                @if ($row['id'] !== null)
                                    <span class="cell-secondary">{{ $row['name'] }}</span>
                                @else
                                    <span class="cell-secondary">Older records with no department yet</span>
                                @endif
                            </span>
                            <span class="cat-bar" aria-hidden="true"><i data-grow="right" style="width: {{ round($row['services'] / $topDept * 100) }}%"></i></span>
                            <span class="dash-row-side">
                                <b>{{ number_format($row['services']) }} {{ Str::plural('service', $row['services']) }}</b>
                                <span>{{ number_format($row['reached']) }} reached</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($idle !== [])
            <p class="dept-idle">
                <span>No services in {{ $year }}:</span>
                @foreach ($idle as $row)
                    <abbr title="{{ $row['name'] }}">{{ $row['code'] }}</abbr>@if (! $loop->last), @endif
                @endforeach
            </p>
        @endif
    @endif
</section>
