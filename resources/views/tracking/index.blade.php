<x-layouts.app title="Campuses" :breadcrumbs="[
    ['label' => 'Campuses', 'url' => null],
]">
    <x-slot:lead>How far each campus is toward its target{{ $selected ? ' in '.$selected->name() : '' }}.</x-slot:lead>
    <x-slot:actions>@include('tracking._school-year', ['action' => route('tracking.index')])</x-slot:actions>

    @if (! $selected)
        @include('tracking._no-school-year')
    @else
        @php $quietDays = config('extrack.tracking.quiet_days'); @endphp
        <section class="panel panel-flush" aria-labelledby="overview-title">
            <header class="panel-head dash-head">
                <h2 id="overview-title">All campuses, {{ $selected->name() }}</h2>
            </header>
            <div class="table-wrap">
                <table class="table table-stack track-table">
                    <thead>
                    <tr>
                        <th scope="col">Campus</th>
                        <th scope="col">Latest completed</th>
                        <th scope="col">Progress</th>
                        <th scope="col" class="num">Drafts</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($campuses as $campus)
                        @php
                            $records = ['campus_id' => $campus->id, 'school_year' => $selected->id];
                            $record = $latest->get($campus->id);
                        @endphp
                        <tr>
                            <td><a class="title-link" href="{{ route('tracking.campus', [$campus, 'school_year' => $selected->id]) }}">{{ $campus->name }}</a></td>
                            <td class="track-latest">
                                @if ($progress[$campus->id]->quiet)
                                    <span class="cell-secondary">Nothing completed in the last {{ $quietDays }} days</span>
                                @elseif ($record)
                                    <a class="title-link" href="{{ route('services.show', $record) }}">{{ $record->title ?: 'Untitled service' }}</a>
                                    <span class="cell-secondary">{{ $record->department?->code ?? 'No department' }} · ended {{ $record->end_date->format('j M Y') }}</span>
                                @else
                                    <span class="cell-secondary">Nothing completed in this school year</span>
                                @endif
                            </td>
                            <td class="track-cell">@include('tracking._progress', ['progress' => $progress[$campus->id], 'url' => route('services.index', $records)])</td>
                            <td class="num" data-label="Drafts">{{ number_format($drafts->get($campus->id, 0)) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr>
                        <td>All campuses</td>
                        <td class="track-latest"></td>
                        <td class="track-cell">@include('tracking._progress', ['progress' => $university, 'url' => route('services.index', ['school_year' => $selected->id])])</td>
                        <td class="num" data-label="Drafts">{{ number_format($drafts->sum()) }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
