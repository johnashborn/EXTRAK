{{-- The President's campuses against their targets in the current school year, whatever year the picker shows. --}}
<section class="panel panel-flush" aria-labelledby="targets-title">
    <header class="panel-head dash-head">
        <h2 id="targets-title">Campus targets{{ $targetPanel['year'] ? ', '.$targetPanel['year']->name() : '' }}</h2>
    </header>
    @if (! $targetPanel['year'])
        <div class="dash-pad">
            <p class="empty">{{ $targetPanel['anyYear'] ? 'No current school year' : 'No school year set yet' }}</p>
            @can('manage_targets')
                <a href="{{ route('targets.index') }}" class="btn btn-secondary btn-sm"><x-icon name="target" /> {{ $targetPanel['anyYear'] ? 'Add the next school year' : 'Set up a school year' }}</a>
            @endcan
        </div>
    @elseif (! $targetPanel['hasTargets'])
        <div class="dash-pad">
            <p class="empty">No targets set for {{ $targetPanel['year']->name() }}</p>
            @can('manage_targets')
                <a href="{{ route('targets.index') }}" class="btn btn-secondary btn-sm"><x-icon name="target" /> Set targets</a>
            @endcan
        </div>
    @else
        <ul class="dash-list">
            @foreach ($targetPanel['rows'] as $row)
                <li>
                    <a href="{{ route('tracking.campus', $row['campus']) }}" class="dash-row target-row">
                        <b>{{ $row['campus']->name }}</b>
                        @include('tracking._progress', ['progress' => $row['progress']])
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
