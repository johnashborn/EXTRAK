@php
    $peso = fn ($amount) => 'PHP '.number_format($amount, 2);
@endphp
@extends('exports.layout', [
    'office' => $report['scope'],
    'backUrl' => route('services.index', $filters),
    'backLabel' => 'Back to the repository',
    'csvUrl' => route('exports.consolidated.csv', $filters),
])

@section('paper')
    <h1 class="rp-title">Consolidated Accomplishment Report</h1>
    <dl class="rp-meta">
        @foreach ($report['meta'] as [$label, $value])
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>

    <div class="rp-totals">
        <div><b>{{ number_format($report['totals']['services']) }}</b><span>Services completed</span></div>
        <div><b>{{ number_format($report['totals']['reached']) }}</b><span>People reached</span></div>
        <div><b>{{ number_format($report['totals']['barangays']) }}</b><span>Barangays served</span></div>
        <div><b>{{ $peso($report['totals']['spent']) }}</b><span>Amount spent</span></div>
    </div>

    @if ($report['rows'] === [])
        <p class="rp-empty" role="status">No published services match these filters, so there is nothing to total. Go back and change the filters.</p>
    @else
        @if (count($report['byCampus']) > 1)
            <section>
                <h2>Summary by campus</h2>
                <div class="rp-scroll"><table class="rp-table">
                    <thead><tr><th scope="col">Campus</th><th scope="col" class="n">Services</th><th scope="col" class="n">People reached</th><th scope="col" class="n">Amount spent</th></tr></thead>
                    <tbody>
                    @foreach ($report['byCampus'] as $group)
                        <tr><td>{{ $group['name'] }} Campus</td><td class="n">{{ number_format($group['services']) }}</td><td class="n">{{ number_format($group['reached']) }}</td><td class="n">{{ $peso($group['spent']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif

        @if ($report['byDepartment'] !== null)
            <section>
                <h2>Summary by department</h2>
                <div class="rp-scroll"><table class="rp-table">
                    <thead><tr><th scope="col">Department</th><th scope="col" class="n">Services</th><th scope="col" class="n">People reached</th><th scope="col" class="n">Amount spent</th></tr></thead>
                    <tbody>
                    @foreach ($report['byDepartment'] as $group)
                        <tr><td>{{ $group['name'] }}</td><td class="n">{{ number_format($group['services']) }}</td><td class="n">{{ number_format($group['reached']) }}</td><td class="n">{{ $peso($group['spent']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif

        <section>
            <h2>Summary by category</h2>
            <div class="rp-scroll"><table class="rp-table">
                <thead><tr><th scope="col">Category</th><th scope="col" class="n">Services</th><th scope="col" class="n">People reached</th><th scope="col" class="n">Amount spent</th></tr></thead>
                <tbody>
                @foreach ($report['byCategory'] as $group)
                    <tr><td>{{ $group['name'] }}</td><td class="n">{{ number_format($group['services']) }}</td><td class="n">{{ number_format($group['reached']) }}</td><td class="n">{{ $peso($group['spent']) }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
        </section>

        <section>
            <h2>Services completed</h2>
            <div class="rp-scroll"><table class="rp-table rp-services">
                <thead><tr><th scope="col">Code</th><th scope="col">Service</th><th scope="col">Dates</th><th scope="col" class="n">Reached</th><th scope="col" class="n">Spent</th></tr></thead>
                <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td class="rp-code">{{ $row['code'] ?: 'No code' }}</td>
                        <td>
                            <b>{{ $row['title'] }}</b>
                            <small>{{ ($report['showCampus'] ? $row['campus'].' Campus · ' : '').$row['place'] }}</small>
                            <small>{{ $row['departmentCode'] }} · {{ $row['category'] }}</small>
                            @if ($row['sectors'] !== '')<small>Sectors: {{ $row['sectors'] }}</small>@endif
                            @if ($row['partners'] !== '')<small>Partners: {{ $row['partners'] }}</small>@endif
                            @if ($row['narrative'] !== '')<small class="rp-outcome">{{ $row['narrative'] }}</small>@endif
                        </td>
                        <td class="rp-dates">{{ $row['startLabel'] ?? 'Not stated' }}<small>to {{ $row['endLabel'] ?? 'Not stated' }}</small></td>
                        <td class="n">{{ number_format($row['reached']) }}</td>
                        <td class="n">{{ $row['cents'] === null ? 'Not stated' : $peso($row['cents'] / 100) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="3">Total</td><td class="n">{{ number_format($report['totals']['reached']) }}</td><td class="n">{{ $peso($report['totals']['spent']) }}</td></tr></tfoot>
            </table></div>
        </section>
    @endif

    @include('exports._signers', ['signers' => $report['signers']])
@endsection
