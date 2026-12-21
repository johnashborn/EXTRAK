@use('App\Services\CompactNumber')
@php
    // One figure leads as the big tile, the other three follow, smaller. The President leads with people reached, the
    // impact figure they quote; a campus leads with services completed (the dashboard passes $lead = 'services').
    // Each tile opens what it counts: the year's records, or for barangays the year's map.
    $lead = ($lead ?? 'reached') === 'services' ? 'services' : 'reached';
    $scope = array_filter(['campus_id' => $campusId ?? null, 'year' => $year]);
    $records = route('services.index', $scope);
    $reached = ['label' => 'People reached', 'shown' => CompactNumber::people($stats['reached']), 'exact' => number_format($stats['reached']),
        'note' => $lead === 'reached' ? 'Across '.number_format($stats['services']).' '.Str::plural('service', $stats['services']).' ended in '.$year : 'Added up from these services'];
    $services = ['label' => 'Services completed', 'shown' => number_format($stats['services']), 'exact' => null, 'note' => 'Published, ended in '.$year];
    $tiles = [
        ...($lead === 'services' ? [$services + ['lead' => true], $reached] : [$reached + ['lead' => true], $services]),
        ['label' => Str::plural('Barangay', $stats['barangays']).' served', 'shown' => number_format($stats['barangays']), 'exact' => null, 'note' => 'Each counted once', 'url' => route('map.index', $scope)],
        ['label' => 'Amount spent', 'shown' => CompactNumber::pesos($stats['spent']), 'exact' => CompactNumber::exactPesos($stats['spent']), 'note' => 'Records with no amount add nothing'],
    ];
@endphp
<section aria-label="Totals for {{ $year }}" class="tiles has-lead">
    @foreach ($tiles as $tile)
        @php($compacted = $tile['exact'] !== null && $tile['exact'] !== $tile['shown'])
        <a href="{{ $tile['url'] ?? $records }}" @class(['tile', 'is-lead' => $tile['lead'] ?? false])>
            <span class="tile-label">{{ $tile['label'] }}</span>
            <span class="tile-value" @if ($compacted) title="{{ $tile['exact'] }}" @endif>
                <span @if ($compacted) aria-hidden="true" @endif data-count>{{ $tile['shown'] }}</span>
                @if ($compacted)<span class="sr-only">{{ $tile['exact'] }}</span>@endif
            </span>
            <span class="tile-note">{{ $tile['note'] }}</span>
        </a>
    @endforeach
</section>
