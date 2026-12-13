<x-layouts.app title="Repository" :breadcrumbs="[
    ['label' => 'Repository', 'url' => null],
]">
    <x-slot:lead>Completed extension services across all campuses. Search by title, reference code, partner or place.</x-slot:lead>
    <x-slot:actions>
        {{-- Carries the search, filters and sort on screen, so the report covers exactly what the list shows. --}}
        <a href="{{ route('exports.consolidated', array_filter($filters, fn ($value) => filled($value))) }}" class="btn btn-secondary" data-live="export"><x-icon name="file" /> Export report</a>
        @can('create', \App\Models\Service::class)
            <a href="{{ route('services.create') }}" class="btn btn-primary"><x-icon name="plus" /> Add a completed service</a>
        @endcan
    </x-slot:actions>

    @if (auth()->user()->isDepartmentUploader() && auth()->user()->ownDepartment() === null)
        <div class="callout callout-warning" role="status">
            <x-icon name="alert" />
            <p>Your account has no department yet. Ask the University President to set it.</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>Some search options were not valid and were left out: {{ $errors->all() ? implode(' ', $errors->all()) : '' }}</div>
        </div>
    @endif

    {{-- liveFilters (app.js) reloads the list as the filters change; without JavaScript the Apply button does it. --}}
    <section class="panel panel-flush" x-data="liveFilters">
        <form method="GET" action="{{ route('services.index') }}" class="filters" role="search" aria-label="Search the repository"
              x-data="departmentFilter(@js((string) ($filters['campus_id'] ?? '')))">
            <div class="field filter-search">
                <label for="q">Search</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Title, code, partner or place">
            </div>
            <div class="field">
                <label for="campus_id">Campus</label>
                <select id="campus_id" name="campus_id" x-model="campus">
                    <option value="">All campuses</option>
                    @foreach ($campuses as $campus)
                        <option value="{{ $campus->id }}" @selected(($filters['campus_id'] ?? '') == $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
            </div>
            <x-department-select :departments="$departments" :selected="$filters['department_id'] ?? null" />
            <div class="field">
                <label for="year">Year</label>
                <select id="year" name="year">
                    <option value="">All years</option>
                    @foreach ($years as $year)
                        <option value="{{ $year }}" @selected(($filters['year'] ?? '') == $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="municipality_id">Municipality</label>
                <select id="municipality_id" name="municipality_id">
                    <option value="">All municipalities</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected(($filters['municipality_id'] ?? '') == $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="sector_id">Beneficiary sector</label>
                <select id="sector_id" name="sector_id">
                    <option value="">All sectors</option>
                    @foreach ($sectors as $sector)
                        <option value="{{ $sector->id }}" @selected(($filters['sector_id'] ?? '') == $sector->id)>{{ $sector->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="sort">Sort by</label>
                <select id="sort" name="sort">
                    @foreach ($sorts as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['sort'] ?? 'newest') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary" x-bind:hidden="true">Apply</button>
                {{-- Kept on one line so the span is truly :empty when there is nothing to clear. --}}
                <span data-live="clear">@if ($filtered || ($filters['sort'] ?? 'newest') !== 'newest')<a class="btn btn-secondary" href="{{ route('services.index') }}">Clear</a>@endif</span>
            </div>
        </form>

        <p class="result-count" role="status" data-live="count">
            {{ number_format($services->total()) }} {{ Str::plural('record', $services->total()) }}{{ $filtered ? ' match your search' : '' }}
        </p>

        <div data-live="results">
        @if ($services->isEmpty())
            <div class="empty-state">
                <x-icon name="archive" class="empty-icon" />
                <h2>{{ $filtered ? 'No records match' : 'No published records yet' }}</h2>
                <p>{{ $filtered ? 'Try fewer filters or a different word.' : 'Records show here once a campus publishes them.' }}</p>
                @if ($filtered)
                    <a class="btn btn-secondary" href="{{ route('services.index') }}">Clear filters</a>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th scope="col">Service</th>
                        <th scope="col">Campus · Dept</th>
                        <th scope="col">Municipality</th>
                        <th scope="col">Category</th>
                        <th scope="col">Ended</th>
                        <th scope="col" class="num">People reached</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($services as $service)
                        @include('services._row', ['service' => $service])
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($services->hasPages())
                <div class="table-pager">
                    <span>Showing {{ $services->firstItem() }} to {{ $services->lastItem() }} of {{ number_format($services->total()) }}</span>
                    {{ $services->links() }}
                </div>
            @endif
        @endif
        </div>
    </section>
</x-layouts.app>
