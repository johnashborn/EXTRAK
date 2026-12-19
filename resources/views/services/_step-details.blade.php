@php($suggested = (array) ($service->reader_suggestions ?? []))
@php($selectedBarangays = collect(old('barangay_ids', $service->exists ? $service->barangays->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all())
@php($selectedSectors = collect(old('sector_ids', $service->exists ? $service->sectors->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all())

{{-- A field the report reader filled shows "Please check" until the uploader edits it (prototype: the reader suggests nothing). --}}
@php($check = fn (string $field) => array_key_exists($field, $suggested) ? '<span class="chip chip-warning" data-please-check="'.$field.'">Please check</span>' : '')

<fieldset class="panel form-step">
    <legend class="sr-only">Step 2: The details</legend>
    <div class="step-head" aria-hidden="true">
        <span class="step-number">2</span>
        <div>
            <h2>The details</h2>
            <p>Title, place, dates and the people reached.</p>
        </div>
    </div>

    <div class="step-body">
        <div class="field">
            <label for="title">Title {!! $check('title') !!}</label>
            <input id="title" name="title" type="text" maxlength="255" value="{{ old('title', $service->title) }}" required>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="category_id">Category {!! $check('category_id') !!}</label>
                <select id="category_id" name="category_id">
                    <option value="">Choose a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $service->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                @if (auth()->user()->isDepartmentUploader())
                    {{-- A Department Uploader adds records for their own department only; the server uses the account's department. --}}
                    <span class="label" id="department_label">Department</span>
                    <p class="field-fixed" aria-labelledby="department_label">{{ auth()->user()->ownDepartment()?->label() }}</p>
                @else
                    <label for="department_id">Department {!! $check('department_id') !!}</label>
                    <select id="department_id" name="department_id">
                        <option value="">Choose a department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) old('department_id', $service->department_id) === (string) $department->id)>{{ $department->label() }}{{ $department->is_hidden ? ' (hidden)' : '' }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="field">
            <label for="beneficiaries">People reached {!! $check('beneficiaries') !!}</label>
            <input id="beneficiaries" name="beneficiaries" type="number" min="0" step="1" inputmode="numeric" value="{{ old('beneficiaries', $service->beneficiaries) }}">
        </div>

        <div class="field">
            <label for="description">Description <span class="optional">(optional)</span> {!! $check('description') !!}</label>
            <textarea id="description" name="description" rows="3">{{ old('description', $service->description) }}</textarea>
        </div>

        <div class="field-row"
             x-data="barangayPicker({
                 municipality: @js((string) old('municipality_id', $service->municipality_id)),
                 selected: @js($selectedBarangays),
                 options: @js($barangays->flatten()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'm' => $b->municipality_id])->values()),
                 names: @js($municipalities->pluck('name', 'id')),
             })">
            <div class="field">
                <label for="municipality_id">Municipality {!! $check('municipality_id') !!}</label>
                <select id="municipality_id" name="municipality_id" data-municipality x-model="municipality">
                    <option value="">Choose a municipality</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected((string) old('municipality_id', $service->municipality_id) === (string) $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <span class="label" id="barangay-label">Barangays {!! $check('barangay_ids') !!}</span>

                <p class="hint" x-show="!municipality">Choose a municipality first.</p>

                <div class="picker" x-show="municipality" x-cloak>
                    <div class="picker-chips" aria-live="polite">
                        <span class="picker-count"><span x-text="chosen.length"></span> chosen</span>
                        <template x-for="b in chosen" :key="b.id">
                            <span class="chip chip-primary">
                                <span x-text="b.name"></span>
                                <button type="button" class="chip-remove" :aria-label="'Remove ' + b.name" @click="remove(b.id)">&times;</button>
                            </span>
                        </template>
                    </div>

                    <div class="picker-tools">
                        <label for="barangay-search" class="sr-only">Search barangays</label>
                        <input id="barangay-search" type="search" x-model="query" :placeholder="'Search ' + (names[municipality] || '') + ' barangays…'" autocomplete="off"
                               @keydown.enter.prevent>
                        <button type="button" class="btn btn-secondary btn-sm" @click="selectAll()">Select all</button>
                        <button type="button" class="btn btn-ghost btn-sm" @click="clear()">Clear</button>
                    </div>

                    <ul class="picker-list" role="group" aria-labelledby="barangay-label">
                        <template x-for="b in available" :key="b.id">
                            <li x-show="matches(b)">
                                <label class="picker-option">
                                    <input type="checkbox" name="barangay_ids[]" :value="b.id" x-model.number="selected">
                                    <span x-text="b.name"></span>
                                </label>
                            </li>
                        </template>
                        <li class="picker-empty" x-show="available.length && !visibleCount()">No barangay matches.</li>
                        <li class="picker-empty" x-show="!available.length">No barangays are listed for this municipality.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="start_date">Start date {!! $check('start_date') !!}</label>
                <input id="start_date" name="start_date" type="date" min="{{ config('extrack.earliest_date') }}" max="{{ now()->toDateString() }}" value="{{ old('start_date', $service->start_date?->toDateString()) }}">
            </div>
            <div class="field">
                <label for="end_date">End date {!! $check('end_date') !!}</label>
                <input id="end_date" name="end_date" type="date" min="{{ config('extrack.earliest_date') }}" max="{{ now()->toDateString() }}" value="{{ old('end_date', $service->end_date?->toDateString()) }}">
            </div>
        </div>

        <fieldset class="field">
            <legend>Sectors {!! $check('sector_ids') !!}</legend>
            <div class="check-grid">
                @foreach ($sectors as $sector)
                    <label class="choice">
                        <input type="checkbox" name="sector_ids[]" value="{{ $sector->id }}" @checked(in_array($sector->id, $selectedSectors, true))>
                        <span>{{ $sector->name }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="field-row">
            <div class="field">
                <label for="partners">Partners <span class="optional">(optional)</span> {!! $check('partners') !!}</label>
                <input id="partners" name="partners" type="text" maxlength="255" value="{{ old('partners', $service->partners) }}">
            </div>
            <div class="field">
                <label for="amount_spent">Amount spent in pesos <span class="optional">(optional)</span> {!! $check('amount_spent') !!}</label>
                <input id="amount_spent" name="amount_spent" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('amount_spent', $service->amount_spent) }}">
            </div>
        </div>

        <div class="field">
            <label for="narrative">Narrative {!! $check('narrative') !!}</label>
            <textarea id="narrative" name="narrative" rows="6">{{ old('narrative', $service->narrative) }}</textarea>
        </div>
    </div>
</fieldset>
