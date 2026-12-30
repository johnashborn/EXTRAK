@use('App\Services\CompactNumber')
{{-- The school year's totals in the dashboard's tile look. $scope is the query that opens what a tile counts. --}}
@php
    $records = route('services.index', $scope);
    $tiles = [
        ['label' => 'Services completed', 'shown' => number_format($stats['services']), 'exact' => null, 'note' => 'Published, ended in '.$selected->name()],
        ['label' => Str::plural('Barangay', $stats['barangays']).' served', 'shown' => number_format($stats['barangays']), 'exact' => null, 'note' => 'Each counted once', 'url' => route('map.index', $scope)],
        ['label' => 'Amount spent', 'shown' => CompactNumber::pesos($stats['spent']), 'exact' => CompactNumber::exactPesos($stats['spent']), 'note' => 'Records with no amount add nothing'],
    ];
@endphp
<section aria-label="Totals for {{ $selected->name() }}" class="tiles tiles-three">
    @foreach ($tiles as $tile)
        @php($compacted = $tile['exact'] !== null && $tile['exact'] !== $tile['shown'])
        <a href="{{ $tile['url'] ?? $records }}" class="tile">
            <span class="tile-label">{{ $tile['label'] }}</span>
            <span class="tile-value" @if ($compacted) title="{{ $tile['exact'] }}" @endif>
                <span @if ($compacted) aria-hidden="true" @endif data-count>{{ $tile['shown'] }}</span>
                @if ($compacted)<span class="sr-only">{{ $tile['exact'] }}</span>@endif
            </span>
            <span class="tile-note">{{ $tile['note'] }}</span>
        </a>
    @endforeach
</section>
