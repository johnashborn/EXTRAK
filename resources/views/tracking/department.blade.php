<x-layouts.app :title="$department->label()" :breadcrumbs="[
    ...(auth()->user()->isCampusBound() ? [] : [['label' => 'Campuses', 'url' => route('tracking.index', array_filter(['school_year' => $selected?->id]))]]),
    ['label' => $campus->name.' Campus', 'url' => route('tracking.campus', [$campus, ...array_filter(['school_year' => $selected?->id])])],
    ['label' => $department->code, 'url' => null],
]">
    <x-slot:lead>{{ $campus->name }} Campus. Extension services completed{{ $selected ? ' in '.$selected->name() : '' }}.</x-slot:lead>
    <x-slot:actions>@include('tracking._school-year', ['action' => route('tracking.department', [$campus, $department])])</x-slot:actions>

    @if (! $selected)
        @include('tracking._no-school-year')
    @else
        @php($scope = ['campus_id' => $campus->id, 'department_id' => $department->id, 'school_year' => $selected->id])
        <section class="panel" aria-label="Progress toward the department target">
            @include('tracking._progress', ['url' => route('services.index', $scope)])
        </section>

        @include('tracking._totals')
        @include('tracking._months')

        <section class="panel panel-flush" aria-labelledby="services-title">
            <header class="panel-head dash-head">
                <h2 id="services-title">Services in {{ $selected->name() }}</h2>
            </header>
            @if ($services->isEmpty())
                <p class="empty dash-pad">No published services in {{ $selected->name() }} yet.</p>
            @else
                <ul class="dash-list">
                    @foreach ($services as $service)
                        <li>
                            <a href="{{ route('services.show', $service) }}" class="dash-row">
                                <span class="dash-row-main">
                                    <b>{{ $service->title ?: 'Untitled service' }}</b>
                                    <span class="cell-secondary">{{ $service->barangays->pluck('name')->implode(', ') ?: 'No barangay' }}</span>
                                </span>
                                <span class="dash-row-side">{{ $service->end_date->format('j M Y') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <x-table-pager :items="$services" />
            @endif
        </section>
    @endif
</x-layouts.app>
