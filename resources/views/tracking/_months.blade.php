@use('Carbon\CarbonImmutable')
{{-- Services completed in each month of the school year: columns, then the same numbers as a table whose counts open the
     repository for that month. $months: `Y-m` => count. --}}
@php($max = max(1, ...[...array_values($months), 1]))
{{-- A school year can start and end in the same month: those two columns carry their year. --}}
@php($repeated = array_count_values(array_map(fn (string $month) => substr($month, 5), array_keys($months))))
<section class="panel panel-flush month-panel" aria-labelledby="months-title">
    <header class="panel-head dash-head">
        <h2 id="months-title">Month by month</h2>
        <span class="panel-meta">Services completed, {{ $selected->name() }}</span>
    </header>
    <ol class="cc-plot month-plot" aria-hidden="true">
        @foreach ($months as $month => $count)
            <li class="cc-row">
                <span class="cc-col">
                    <span class="cc-val">{{ $count }}</span>
                    <span class="cc-track">
                        <span class="cc-bar {{ $count === 0 ? 'is-zero' : '' }}" data-grow="up" style="height: {{ round($count / $max * 100, 2) }}%"></span>
                    </span>
                    <span class="cc-name">{{ CarbonImmutable::parse($month.'-01')->format('M') }}@if ($repeated[substr($month, 5)] > 1) <span class="cc-year">{{ substr($month, 0, 4) }}</span>@endif</span>
                </span>
            </li>
        @endforeach
    </ol>
    <div class="table-wrap">
        <table class="table month-table">
            <thead>
            <tr>
                <th scope="col">Month</th>
                <th scope="col" class="num">Services completed</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($months as $month => $count)
                @php($label = CarbonImmutable::parse($month.'-01')->format('F Y'))
                <tr data-month="{{ $month }}">
                    <th scope="row">{{ $label }}</th>
                    <td class="num">
                        <a href="{{ route('services.index', $scope + ['month' => $month]) }}" aria-label="{{ $count }} {{ Str::plural('service', $count) }} completed in {{ $label }}">{{ $count }}</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
