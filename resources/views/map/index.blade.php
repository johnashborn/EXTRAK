<x-layouts.app title="Map" :breadcrumbs="[['label' => 'Map', 'url' => null]]">
    <x-slot:lead>Where published extension services took place in Bohol. Each pin is a barangay; the number is how many services were held there.</x-slot:lead>
    <x-slot:head>@vite('resources/js/map.js')</x-slot:head>

    @if ($errors->any())
        <div class="callout callout-warning" role="alert">
            <x-icon name="alert" />
            <div>Some map filters were not valid and were left out: {{ implode(' ', $errors->all()) }}</div>
        </div>
    @endif

    {{-- liveFilters (app.js) reloads the places and the pins as the filters change; without JavaScript the Apply button does it. --}}
    <section class="panel panel-flush" aria-labelledby="map-title" x-data="liveFilters">
        <h2 id="map-title" class="sr-only">Map of published services</h2>
        <form method="GET" action="{{ route('map.index') }}" class="filters" role="search" aria-label="Filter the map"
              x-data="departmentFilter(@js((string) ($filters['campus_id'] ?? '')))">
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
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="year">Year</label>
                <select id="year" name="year">
                    <option value="">All years</option>
                    @foreach ($years as $year)
                        <option value="{{ $year }}" @selected(($filters['year'] ?? '') == $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filters-actions">
                <button type="submit" class="btn btn-primary" x-bind:hidden="true">Apply filters</button>
                {{-- Kept on one line so the span is truly :empty when there is nothing to clear. --}}
                <span data-live="clear">@if ($filtered)<a class="btn btn-secondary" href="{{ route('map.index') }}">Clear filters</a>@endif</span>
            </div>
            {{-- The school year comes with a link and has no control here: named, sent again with the next change, and removable. --}}
            <div class="filters-linked" data-live="linked">@if ($schoolYear)<span class="chip chip-primary">{{ $schoolYear->name() }}<a class="chip-remove" href="{{ route('map.index', array_filter(Arr::except($filters, 'school_year'), fn ($value) => filled($value))) }}" aria-label="Remove {{ $schoolYear->name() }}">×</a></span><input type="hidden" name="school_year" value="{{ $schoolYear->id }}">@endif</div>
        </form>

        <div class="map-layout">
            <div class="map-frame">
                <div id="service-map" class="service-map" data-url="{{ route('map.data') }}" data-query="{{ http_build_query($filters) }}"
                     data-map="{{ json_encode($mapSettings) }}"
                     role="region" aria-label="Map of Bohol with a pin for each barangay that has published services"></div>
                <noscript><p class="map-note">The map needs JavaScript. The list below shows the same places.</p></noscript>
            </div>
            <aside class="map-side" aria-labelledby="map-side-title">
                <h3 id="map-side-title">Services at this place</h3>
                <div id="map-panel" aria-live="polite">
                    <p class="empty">Select a pin to see its services.</p>
                </div>
                <h3 class="map-legend-title">Campus colours</h3>
                <ul class="map-legend">
                    @foreach ($campuses as $campus)
                        <li><span class="swatch" style="background: {{ $colours[$campus->code] ?? $neutral }}" aria-hidden="true"></span>{{ $campus->name }}</li>
                    @endforeach
                    <li><span class="swatch" style="background: {{ $neutral }}" aria-hidden="true"></span>More than one campus</li>
                </ul>
            </aside>
        </div>
    </section>

    {{-- placeSearch (app.js) narrows the towns below to those whose name or barangays match; it needs JavaScript, so it starts hidden. --}}
    <section class="panel" aria-labelledby="places-title" x-data="placeSearch">
        <header class="panel-head">
            <h2 id="places-title">Places shown</h2>
            <span class="panel-meta" role="status" data-live="places-count">{{ count($pins) }} {{ Str::plural('place', count($pins)) }}</span>
        </header>
        <div class="field places-search" hidden x-bind:hidden="false">
            <label for="place-search">Find a town or barangay</label>
            <input type="search" id="place-search" x-model="query" x-on:input="apply()" autocomplete="off">
        </div>
        <p class="empty" role="status" x-show="query.trim() !== '' && shown === 0" x-cloak>No town or barangay here matches “<span x-text="query.trim()"></span>”.</p>
        <div data-live="places">
        @if (count($pins) === 0)
            <p class="empty">No published services match{{ $filtered ? ' these filters' : '' }}. {{ $filtered ? 'Try different filters.' : 'Pins appear once a campus publishes a record with a barangay.' }}</p>
        @else
            <div class="map-towns">
                @foreach ($towns as $town)
                    <details class="map-town" data-search="{{ $town['search'] }}">
                        <summary>
                            <x-icon name="chevron-right" />
                            <b>{{ $town['name'] }}</b>
                            <span class="cell-secondary">{{ count($town['places']) }} {{ Str::plural('place', count($town['places'])) }} · {{ $town['service_count'] }} {{ Str::plural('service', $town['service_count']) }}</span>
                        </summary>
                        <ul class="map-places">
                            @foreach ($town['places'] as $place)
                                <li data-search="{{ mb_strtolower($place['name']) }}">
                                    <p class="map-place-name">{{ $place['name'] }}</p>
                                    <ul>
                                        @foreach ($place['listed'] as $service)
                                            <li><a href="{{ $service['url'] }}">{{ $service['title'] ?: 'Untitled service' }}</a>
                                                <span class="cell-secondary">{{ $service['campus'] }} Campus{{ $service['department'] ? ' · '.$service['department'] : '' }}{{ $service['code'] ? ' · '.$service['code'] : '' }}</span></li>
                                        @endforeach
                                        @if (count($place['services']) > count($place['listed']))
                                            <li><a class="map-more" href="{{ route('services.index', array_filter($filters, fn ($value) => filled($value)) + ['barangay_id' => $place['barangay_id']]) }}">See all {{ count($place['services']) }} services in {{ $place['name'] }}</a></li>
                                        @endif
                                    </ul>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        @endif
        </div>
    </section>
</x-layouts.app>
