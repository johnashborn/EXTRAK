@extends('exports.layout', [
    'office' => $report['campus'],
    'backUrl' => route('services.show', $service),
    'backLabel' => 'Back to the record',
    'csvUrl' => route('exports.service.csv', $service),
])

@section('paper')
    <div class="rp-act-head">
        <h1 class="rp-title">Accomplishment Report</h1>
        <p class="rp-act">{{ $report['title'] }}</p>
    </div>
    <dl class="rp-meta">
        @foreach ($report['meta'] as [$label, $value])
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>

    @if ($report['description'])
        <section>
            <h2>Description of the activity</h2>
            <p class="rp-text">{{ $report['description'] }}</p>
        </section>
    @endif

    <section>
        <h2>What was done</h2>
        <p class="rp-text">{{ $report['narrative'] ?? 'No narrative was written.' }}</p>
    </section>

    @if ($report['photos'] !== [])
        <section>
            <h2>Photo documentation</h2>
            <ul class="rp-photos">
                @foreach ($report['photos'] as $photo)
                    {{-- The content route serves the bytes without writing a "viewed" row to the activity log. --}}
                    <li class="rp-photo">
                        <img src="{{ route('documents.content', $photo['id']) }}" alt="" width="220" height="165">
                        <small>{{ $photo['name'] }}</small>
                    </li>
                @endforeach
            </ul>
            @if ($report['morePhotos'] > 0)
                <p class="rp-more">and {{ $report['morePhotos'] }} more in EXTRACK</p>
            @endif
        </section>
    @endif

    @include('exports._signers', ['signers' => $report['signers']])
@endsection
