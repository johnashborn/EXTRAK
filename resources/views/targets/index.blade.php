<x-layouts.app title="Targets" :breadcrumbs="[
    ['label' => 'Targets', 'url' => null],
]">
    <x-slot:lead>Set the school years and how many extension services each one should complete.</x-slot:lead>

    @php $changing = old('changing'); @endphp
    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>{{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    @if ($selected)
        <section class="panel panel-flush">
            <form method="GET" action="{{ route('targets.index') }}" class="filters">
                <div class="field">
                    <label for="school_year">School year</label>
                    <select id="school_year" name="school_year" onchange="this.form.submit()">
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected($selected->is($year))>{{ $year->name() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filters-actions">
                    <noscript><button type="submit" class="btn btn-primary">Show</button></noscript>
                </div>
            </form>
        </section>
    @endif

    <section class="panel panel-flush" aria-labelledby="years-heading">
        <div class="panel-head dash-head">
            <h2 id="years-heading">School years</h2>
        </div>
        <form method="POST" action="{{ route('school_years.store') }}" class="filters">
            @csrf
            <div class="field">
                <label for="new-starts-on">Start date of a new school year</label>
                <input id="new-starts-on" name="starts_on" type="date" min="2000-01-01" max="2100-12-31" value="{{ $changing ? '' : old('starts_on') }}" required>
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add</button>
            </div>
        </form>

        @if ($years->isEmpty())
            <div class="empty-state">
                <x-icon name="target" class="empty-icon" />
                <h2>No school year set yet</h2>
                <p>Add the first one above.</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table-stack">
                    <thead>
                    <tr>
                        <th scope="col">School year</th>
                        <th scope="col">Start</th>
                        <th scope="col">Ends</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($years as $year)
                        <tr>
                            <td class="cell-nowrap">
                                <b>{{ $year->name() }}</b>
                                @if ($current?->is($year))
                                    <span class="chip chip-primary">current</span>
                                @endif
                            </td>
                            <td class="cell-nowrap" data-label="Start">{{ $year->starts_on->format('j M Y') }}</td>
                            <td class="cell-nowrap" data-label="Ends">{{ $year->endsOn()->format('j M Y') }}</td>
                            <td class="cell-actions">
                                <form method="POST" action="{{ route('school_years.update', $year) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="changing" value="{{ $year->id }}">
                                    <label for="starts-on-{{ $year->id }}" class="sr-only">New start date of {{ $year->name() }}</label>
                                    <input id="starts-on-{{ $year->id }}" name="starts_on" type="date" min="2000-01-01" max="2100-12-31" value="{{ $changing == $year->id ? old('starts_on') : $year->starts_on->toDateString() }}" required>
                                    <button type="submit" class="btn btn-secondary btn-sm">Change start</button>
                                </form>
                                @if ($year->hasTargets())
                                    <span class="panel-meta">Has targets</span>
                                @else
                                    <form method="POST" action="{{ route('school_years.destroy', $year) }}"
                                          onsubmit="return confirm('Remove {{ $year->name() }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost-danger btn-sm">Remove</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($selected)
        <x-target-split
            :heading="$selected->name().' target'"
            :action="route('targets.update', $selected)"
            total-name="university"
            total-id="university-target"
            total-label="University target (services)"
            :saved-total="$universityTarget"
            :done="$university->done"
            whole="university"
            part="campus"
            shares-heading="Campus shares"
            :rows="$campuses->map(fn ($campus) => ['id' => $campus->id, 'name' => $campus->name, 'saved' => $shares->get($campus->id), 'progress' => $progress[$campus->id]])"
            :saved-note="$savedNote"
            save-label="Save targets" />
    @endif
</x-layouts.app>
