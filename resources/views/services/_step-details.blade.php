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
                <label for="beneficiaries">People reached {!! $check('beneficiaries') !!}</label>
                <input id="beneficiaries" name="beneficiaries" type="number" min="0" step="1" inputmode="numeric" value="{{ old('beneficiaries', $service->beneficiaries) }}">
            </div>
        </div>

        <div class="field">
            <label for="description">Description <span class="optional">(optional)</span> {!! $check('description') !!}</label>
            <textarea id="description" name="description" rows="3">{{ old('description', $service->description) }}</textarea>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="municipality_id">Municipality {!! $check('municipality_id') !!}</label>
                <select id="municipality_id" name="municipality_id" data-municipality>
                    <option value="">Choose a municipality</option>
                    @foreach ($municipalities as $municipality)
                        <option value="{{ $municipality->id }}" @selected((string) old('municipality_id', $service->municipality_id) === (string) $municipality->id)>{{ $municipality->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="barangay_ids">Barangays {!! $check('barangay_ids') !!}</label>
                <select id="barangay_ids" name="barangay_ids[]" multiple size="6" data-barangays aria-describedby="barangay-hint">
                    @foreach ($municipalities as $municipality)
                        @if ($barangays->has($municipality->id))
                            <optgroup label="{{ $municipality->name }}" data-municipality-id="{{ $municipality->id }}">
                                @foreach ($barangays[$municipality->id] as $barangay)
                                    <option value="{{ $barangay->id }}" @selected(in_array($barangay->id, $selectedBarangays, true))>{{ $barangay->name }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                <p class="hint" id="barangay-hint">Hold Ctrl (or Cmd) to choose more than one. They must be in the chosen municipality.</p>
            </div>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="start_date">Start date {!! $check('start_date') !!}</label>
                <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $service->start_date?->toDateString()) }}">
            </div>
            <div class="field">
                <label for="end_date">End date {!! $check('end_date') !!}</label>
                <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $service->end_date?->toDateString()) }}">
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
