{{-- Services per department of one campus for the chosen year. Each busy row opens the repository filtered the same way;
     departments with no services that year share one quiet line at the end.

     The campus page counts a school year (`$year` is then its name) and passes two more things: `$rowUrl`, a closure
     giving where a row opens, and `$progress`, a Progress per department id. A department with a target then keeps its
     row although it has no services. A row's bar is then its progress toward its target, empty without one, and a
     row `$rowUrl` gives null for is not a link. --}}
@php
    $tracking = isset($progress);
    $progress ??= [];
    $rowUrl ??= fn (array $row) => route('services.index', array_filter(['campus_id' => $deptCampus->id, 'department_id' => $row['id'], 'year' => $year]));
    $targetOf = fn (array $row) => $row['id'] === null ? null : ($progress[$row['id']] ?? null)?->target;
    $isBusy = fn (array $row) => $row['services'] > 0 || $targetOf($row) !== null;
    $busy = array_values(array_filter($departments, $isBusy));
    $idle = array_values(array_filter($departments, fn (array $row) => ! $isBusy($row)));
    $topDept = max(1, ...[...array_column($busy, 'services'), 1]);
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
                    @php($share = $row['id'] === null ? null : ($progress[$row['id']] ?? null))
                    @php($url = $rowUrl($row))
                    <li>
                        <{{ $url === null ? 'div' : 'a' }} @if ($url !== null) href="{{ $url }}" @endif
                           @class(['dash-row', 'dept-row', 'is-unassigned' => $row['id'] === null])>
                            <span class="dash-row-main">
                                <b>{{ $row['code'] }}</b>
                                @if ($row['id'] !== null)
                                    <span class="cell-secondary">{{ $row['name'] }}</span>
                                @else
                                    <span class="cell-secondary">Older records with no department yet</span>
                                @endif
                                @if ($share?->behind)
                                    <span><span class="chip chip-warning">Behind pace</span></span>
                                @endif
                            </span>
                            @if (! $tracking)
                                <span class="cat-bar" aria-hidden="true"><i data-grow="right" style="width: {{ round($row['services'] / $topDept * 100) }}%"></i></span>
                            @elseif ($share?->target !== null)
                                <span class="cat-bar" aria-hidden="true"><i data-grow="right" style="width: {{ $share->percent() }}%"></i></span>
                            @else
                                {{-- No target, so nothing to fill; the empty cell keeps the columns in line. --}}
                                <span class="cat-bar is-none" aria-hidden="true"></span>
                            @endif
                            <span class="dash-row-side">
                                @if ($share?->target !== null)
                                    <b>{{ $share->done }} of {{ $share->target }}</b>
                                @elseif ($tracking)
                                    <b>{{ number_format($row['services']) }} completed</b>
                                @else
                                    <b>{{ number_format($row['services']) }} {{ Str::plural('service', $row['services']) }}</b>
                                @endif
                                @if (! $tracking)
                                    <span>{{ number_format($row['reached']) }} reached</span>
                                @endif
                            </span>
                        </{{ $url === null ? 'div' : 'a' }}>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($idle !== [])
            <p class="dept-idle">
                <span>No services in {{ $year }}:</span>
                @foreach ($idle as $row)
                    @if (! $tracking)<abbr title="{{ $row['name'] }}">{{ $row['code'] }}</abbr>@else<a href="{{ $rowUrl($row) }}" title="{{ $row['name'] }}">{{ $row['code'] }}</a>@endif{{ $loop->last ? '' : ',' }}
                @endforeach
            </p>
        @endif
    @endif
</section>
