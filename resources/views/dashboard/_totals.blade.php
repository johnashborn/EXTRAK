@use('App\Services\CompactNumber')
@php
    $tiles = [
        ['label' => 'Services completed', 'shown' => number_format($stats['services']), 'exact' => null, 'note' => 'Published, ended in '.$year],
        ['label' => 'People reached', 'shown' => CompactNumber::people($stats['reached']), 'exact' => number_format($stats['reached']), 'note' => 'Across these services'],
        ['label' => Str::plural('Barangay', $stats['barangays']).' served', 'shown' => number_format($stats['barangays']), 'exact' => null, 'note' => 'Each counted once'],
        ['label' => 'Amount spent', 'shown' => CompactNumber::pesos($stats['spent']), 'exact' => CompactNumber::exactPesos($stats['spent']), 'note' => 'Records with no amount add nothing'],
    ];
@endphp
<section aria-label="Totals for {{ $year }}" class="tiles">
    @foreach ($tiles as $tile)
        @php($compacted = $tile['exact'] !== null && $tile['exact'] !== $tile['shown'])
        <div class="tile">
            <span class="tile-label">{{ $tile['label'] }}</span>
            <span class="tile-value" @if ($compacted) title="{{ $tile['exact'] }}" @endif>
                <span @if ($compacted) aria-hidden="true" @endif>{{ $tile['shown'] }}</span>
                @if ($compacted)<span class="sr-only">{{ $tile['exact'] }}</span>@endif
            </span>
            <span class="tile-note">{{ $tile['note'] }}</span>
        </div>
    @endforeach
</section>
