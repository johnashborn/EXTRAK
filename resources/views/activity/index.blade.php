<x-layouts.app title="Activity log" :breadcrumbs="[
    ['label' => 'Activity log', 'url' => null],
]">
    <x-slot:lead>Who did what, newest first. Includes publishing, edits, file views and downloads, and account changes.</x-slot:lead>

    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>{{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    {{-- liveFilters (app.js) reloads the list as the filters change; without JavaScript the Apply button does it. --}}
    <section class="panel panel-flush" x-data="liveFilters">
        <form method="GET" action="{{ route('activity.index') }}" class="filters" role="search" aria-label="Filter the activity log">
            <div class="field">
                <label for="user_id">Person</label>
                <select id="user_id" name="user_id">
                    <option value="">Everyone</option>
                    @foreach ($users as $person)
                        <option value="{{ $person->id }}" @selected(($filters['user_id'] ?? '') == $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="action">Action</label>
                <select id="action" name="action">
                    <option value="">All actions</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ Str::ucfirst(str_replace('_', ' ', $action)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="from">From</label>
                <input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="to">To</label>
                <input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary" x-bind:hidden="true">Apply</button>
                <span data-live="clear">@if ($filtered)<a class="btn btn-secondary" href="{{ route('activity.index') }}">Clear</a>@endif</span>
            </div>
        </form>

        <p class="result-count" role="status" data-live="count">
            {{ number_format($entries->total()) }} {{ Str::plural('entry', $entries->total()) }}{{ $filtered ? ' match' : '' }}
        </p>

        <div data-live="results">
        @if ($entries->isEmpty())
            <div class="empty-state">
                <x-icon name="history" class="empty-icon" />
                <h2>{{ $filtered ? 'No activity matches' : 'No activity yet' }}</h2>
                <p>{{ $filtered ? 'Try a wider date range or fewer filters.' : 'Actions show here as people use EXTRACK.' }}</p>
                @if ($filtered)
                    <a class="btn btn-secondary" href="{{ route('activity.index') }}">Clear filters</a>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Person</th>
                        <th scope="col">Action</th>
                        <th scope="col">Record</th>
                        <th scope="col">Details</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="cell-nowrap">{{ $entry->created_at?->format('M j, Y g:i A') }}</td>
                            <td>{{ $entry->user?->name ?? 'Server command' }}</td>
                            <td>{{ Str::ucfirst(str_replace('_', ' ', $entry->action)) }}</td>
                            @php($subject = $rows[$entry->id]['subject'])
                            <td>
                                @if ($subject['url'])
                                    <a class="cell-primary" href="{{ $subject['url'] }}">{{ $subject['label'] }}</a>
                                @else
                                    <span class="cell-primary">{{ $subject['label'] }}</span>
                                @endif
                                @if ($subject['code'] || $subject['note'])
                                    <span class="cell-secondary">{{ collect([$subject['code'], $subject['note']])->filter()->implode(' · ') }}</span>
                                @endif
                            </td>
                            <td>{{ $rows[$entry->id]['details'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($entries->hasPages())
                <div class="table-pager">
                    <span>Showing {{ $entries->firstItem() }} to {{ $entries->lastItem() }} of {{ number_format($entries->total()) }}</span>
                    {{ $entries->links() }}
                </div>
            @endif
        @endif
        </div>
    </section>
</x-layouts.app>
