<x-layouts.app title="Department targets" :breadcrumbs="[
    ['label' => $campus->name.' Campus', 'url' => route('tracking.campus', $campus)],
    ['label' => 'Department targets', 'url' => null],
]">
    <x-slot:lead>{{ $canDivide ? "Divide {$campus->name}'s target among its departments." : "How {$campus->name}'s target is divided among its departments." }}</x-slot:lead>

    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>{{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    @if (! $selected)
        <section class="panel">
            <div class="empty-state">
                <x-icon name="target" class="empty-icon" />
                <h2>No school year set yet</h2>
            </div>
        </section>
    @else
        <section class="panel panel-flush">
            <form method="GET" action="{{ route('department_targets.edit', $campus) }}" class="filters">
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

        @if ($campusTarget === null)
            <section class="panel">
                <div class="empty-state">
                    <x-icon name="target" class="empty-icon" />
                    <p>The University President has not set {{ $campus->name }}'s target for {{ $selected->name() }} yet.</p>
                </div>
            </section>
        @else
            <x-target-split
                :heading="$selected->name().': '.$campus->name.' campus target'"
                :action="$canDivide && $departments->isNotEmpty() ? route('department_targets.update', [$campus, $selected]) : null"
                total-label="Campus target (services)"
                total-note="set by the University President"
                :saved-total="$campusTarget"
                :done="$done"
                whole="campus"
                part="department"
                shares-heading="Department shares"
                :rows="$departments->map(fn ($department) => ['id' => $department->id, 'name' => $department->code, 'note' => $department->is_hidden ? 'hidden' : null, 'skip' => (bool) $department->is_hidden, 'saved' => $shares->get($department->id), 'progress' => $progress[$department->id]])"
                :empty="$campus->name.' has no departments to divide the target among.'"
                :saved-note="$savedNote"
                save-label="Save department targets" />
        @endif
    @endif
</x-layouts.app>
