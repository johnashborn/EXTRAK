<form method="GET" action="{{ route('dashboard') }}" class="year-picker">
    @if (request()->filled('dept_campus') && ($deptCampus ?? null))
        <input type="hidden" name="dept_campus" value="{{ $deptCampus->id }}">
    @endif
    <label for="dash-year">Year</label>
    <select id="dash-year" name="year" onchange="this.form.submit()">
        @foreach ($years as $y)
            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
        @endforeach
    </select>
    <noscript><button type="submit" class="btn btn-secondary btn-sm">Show</button></noscript>
</form>
