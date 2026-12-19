{{-- The chart's numbers with barangays and amounts. A row opens the campus's records; the barangay count opens its map. --}}
<section class="panel panel-flush" aria-labelledby="campus-table-title">
    <header class="panel-head dash-head">
        <h2 id="campus-table-title">Campus figures, {{ $year }}</h2>
    </header>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th scope="col">Campus</th>
                <th scope="col" class="num">Services</th>
                <th scope="col" class="num">People reached</th>
                <th scope="col" class="num">Barangays</th>
                <th scope="col" class="num">Amount spent</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($stats['by_campus'] as $row)
                @php($records = ['campus_id' => $row['id'], 'year' => $year])
                <tr class="row-open" data-href="{{ route('services.index', $records) }}">
                    <td><a class="title-link" href="{{ route('services.index', $records) }}">{{ $row['campus'] }}</a></td>
                    <td class="num">{{ number_format($row['services']) }}</td>
                    <td class="num">{{ number_format($row['reached']) }}</td>
                    <td class="num">
                        @if ($row['barangays'] > 0)
                            <a href="{{ route('map.index', $records) }}" aria-label="{{ $row['barangays'] }} {{ Str::plural('barangay', $row['barangays']) }} of {{ $row['campus'] }} on the map">{{ number_format($row['barangays']) }}</a>
                        @else
                            0
                        @endif
                    </td>
                    <td class="num cell-nowrap">{{ \App\Services\CompactNumber::exactPesos($row['spent']) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr>
                <td>All campuses</td>
                <td class="num">{{ number_format($stats['services']) }}</td>
                <td class="num">{{ number_format($stats['reached']) }}</td>
                <td class="num">{{ number_format($stats['barangays']) }}</td>
                <td class="num cell-nowrap">{{ \App\Services\CompactNumber::exactPesos($stats['spent']) }}</td>
            </tr>
            </tfoot>
        </table>
    </div>
    <p class="table-note">A barangay served by two campuses counts once in the total.</p>
</section>
