{{-- The school-year picker of the Campuses pages. $action is the page it reloads. --}}
@if ($selected)
    <form method="GET" action="{{ $action }}" class="year-picker">
        <label for="school_year">School year</label>
        <select id="school_year" name="school_year" onchange="this.form.submit()">
            @foreach ($years as $year)
                <option value="{{ $year->id }}" @selected($selected->is($year))>{{ $year->name() }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Show</button></noscript>
    </form>
@endif
