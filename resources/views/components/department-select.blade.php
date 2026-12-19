{{-- The Department filter shared by the repository and the map: one group per campus, so it works without JavaScript.
     Inside a form with x-data="departmentFilter(...)" and the campus select bound to `campus`, the other campuses' groups are hidden. --}}
@props(['departments', 'selected' => null, 'all' => 'All departments'])
<div class="field">
    <label for="department_id">Department</label>
    <select id="department_id" name="department_id" data-department-select>
        <option value="">{{ $all }}</option>
        @foreach ($departments->groupBy('campus_id') as $campusId => $group)
            <optgroup label="{{ $group->first()->campus->name }} Campus" data-campus="{{ $campusId }}">
                @foreach ($group as $department)
                    <option value="{{ $department->id }}" @selected((string) $selected === (string) $department->id)>{{ $department->label() }}{{ $department->is_hidden ? ' (hidden)' : '' }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
</div>
