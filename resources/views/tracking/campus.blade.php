<x-layouts.app :title="$campus->name.' Campus'" :breadcrumbs="[
    ...(auth()->user()->isCampusBound() ? [] : [['label' => 'Campuses', 'url' => route('tracking.index', array_filter(['school_year' => $selected?->id]))]]),
    ['label' => $campus->name.' Campus', 'url' => null],
]">
    <x-slot:lead>Extension services completed{{ $selected ? ' in '.$selected->name() : '' }}.</x-slot:lead>
    <x-slot:actions>@include('tracking._school-year', ['action' => route('tracking.campus', $campus)])</x-slot:actions>

    @if (! $selected)
        @include('tracking._no-school-year')
    @else
        @php($scope = ['campus_id' => $campus->id, 'school_year' => $selected->id])
        <section class="panel" aria-label="Progress toward the campus target">
            @include('tracking._progress', ['url' => route('services.index', $scope)])
        </section>

        @include('tracking._totals')

        <section class="panel panel-flush" aria-labelledby="recent-title">
            <header class="panel-head dash-head">
                <h2 id="recent-title">Recently completed</h2>
                @if ($stats['services'] > 0)
                    <a href="{{ route('services.index', $scope) }}" class="btn btn-secondary btn-sm">See all {{ number_format($stats['services']) }} in the repository <x-icon name="arrow-right" /></a>
                @endif
            </header>
            @if ($stats['recent']->isEmpty())
                <p class="empty dash-pad">No published services in {{ $selected->name() }} yet.</p>
            @else
                <ul class="dash-list">
                    @foreach ($stats['recent'] as $service)
                        <li>
                            <a href="{{ route('services.show', $service) }}" class="dash-row">
                                <span class="dash-row-main">
                                    <b>{{ $service->title ?: 'Untitled service' }}</b>
                                    <span class="cell-secondary">{{ $service->department?->code ?? 'No department' }} · {{ $service->barangays->pluck('name')->implode(', ') ?: 'No barangay' }}</span>
                                </span>
                                <span class="dash-row-side">{{ $service->end_date->format('j M Y') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @php($target = $progress->target)
        @if ($target !== null && $shareSum !== $target)
            <div class="callout callout-warning" role="status">
                <x-icon name="alert" />
                <p>The department shares add up to {{ $shareSum }}, {{ abs($target - $shareSum) }} {{ $shareSum > $target ? 'more' : 'less' }} than the campus target.</p>
            </div>
        @endif
        @if ($canDivide)
            <div><a href="{{ route('department_targets.edit', [$campus, 'school_year' => $selected->id]) }}" class="btn btn-secondary"><x-icon name="target" /> Divide among departments</a></div>
        @endif
        @include('dashboard._departments', [
            'year' => $selected->name(),
            'deptCampus' => $campus,
            'progress' => $departmentProgress,
            'rowUrl' => fn (array $row) => $row['id'] === null
                ? null // the repository cannot list "no department", so this count opens nothing
                : route('tracking.department', [$campus, $row['id'], 'school_year' => $selected->id]),
        ])

        @include('tracking._months')

        @if ($drafts !== null)
            <section class="panel" aria-labelledby="drafts-title">
                <header class="panel-head">
                    <h2 id="drafts-title">Drafts waiting to be published{{ $draftsOf ? ", {$draftsOf}" : '' }}</h2>
                </header>
                <p class="track-drafts"><b>{{ number_format($drafts) }}</b> {{ Str::plural('draft', $drafts) }}</p>
            </section>
        @endif
    @endif
</x-layouts.app>
