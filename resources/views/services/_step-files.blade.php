@php($types = config('extrack.files.types'))
@php($supporting = $service->exists ? $service->documents->reject(fn ($d) => in_array($d->kind, [\App\Enums\DocumentKind::AccomplishmentReport, \App\Enums\DocumentKind::Photo], true)) : collect())
@php($existingPhotos = $service->exists ? $service->documents->where('kind', \App\Enums\DocumentKind::Photo)->values() : collect())
@php($photoTypes = config('extrack.files.photo_types'))
@php($maxPhotos = (int) config('extrack.files.max_photos'))
@php($removing = collect(old('remove_document_ids', []))->map(fn ($id) => (int) $id)->all())

<fieldset class="panel form-step">
    <legend class="sr-only">Step 3: Supporting files (optional)</legend>
    <div class="step-head" aria-hidden="true">
        <span class="step-number">3</span>
        <div>
            <h2>Supporting files <span class="optional">(optional)</span></h2>
            <p>Photos of the activity, then attendance sheets, letters, the proposal, the MOA and other files.
                Up to {{ $maxMb }} MB each.</p>
        </div>
    </div>

    <div class="step-body">
        <section class="field photo-picker" aria-labelledby="photos-label"
                 x-data="photoPicker({
                     max: @js($maxPhotos),
                     types: @js($photoTypes),
                     existing: @js($existingPhotos->map(fn ($p) => ['id' => $p->id, 'name' => $p->original_name, 'src' => route('documents.show', $p)])->values()),
                     removing: @js($removing),
                 })">
            <div class="photo-head">
                <h3 id="photos-label" class="field-label">Photos <span class="optional">(optional)</span></h3>
                <p class="photo-count" role="status" aria-live="polite"><span x-text="total"></span> of {{ $maxPhotos }} photos</p>
            </div>

            <label class="dropzone" :class="{ 'is-dragging': dragging }" for="photos-input"
                   @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; add($event.dataTransfer.files)">
                <x-icon name="upload" />
                <span><b>Add photos</b> <span class="dropzone-hint">Click to choose, or drag and drop. {{ strtoupper(implode(', ', $photoTypes)) }}, kept as uploaded.</span></span>
                <input id="photos-input" class="sr-only" type="file" name="photos[]" multiple accept="{{ collect($photoTypes)->map(fn ($t) => '.'.$t)->implode(',') }}"
                       x-ref="input" @change="add($event.target.files)">
            </label>

            <p class="photo-message" role="alert" x-show="message" x-text="message" x-cloak></p>

            <ul class="photo-grid" x-show="existing.length || items.length">
                @foreach ($existingPhotos as $photo)
                    <li class="photo-tile" :class="{ 'is-removed': removing.includes({{ $photo->id }}) }">
                        <img src="{{ route('documents.show', $photo) }}" alt="{{ $photo->original_name }}" loading="lazy">
                        <label class="photo-remove-toggle">
                            <input type="checkbox" name="remove_document_ids[]" value="{{ $photo->id }}" x-model.number="removing">
                            <span>Remove</span>
                            <span class="sr-only">{{ $photo->original_name }}</span>
                        </label>
                    </li>
                @endforeach
                <template x-for="item in items" :key="item.key">
                    <li class="photo-tile" x-motion.thumb.appear>
                        <img :src="item.url" :alt="item.file.name">
                        <button type="button" class="photo-remove" :aria-label="'Remove ' + item.file.name" @click="remove(item, $el.closest('li'))"><x-icon name="x" /></button>
                    </li>
                </template>
            </ul>
        </section>

        <div class="field"><h3 class="field-label">Other documents</h3></div>

        @if ($supporting->isNotEmpty())
            <div class="field">
                <p class="field-label">Files already attached <span class="optional">(tick to remove)</span></p>
                <ul class="file-list">
                    @foreach ($supporting as $document)
                        <li>
                            <label class="choice choice-file">
                                <input type="checkbox" name="remove_document_ids[]" value="{{ $document->id }}" @checked(in_array($document->id, $removing, true))>
                                <x-icon name="file" />
                                <span>Remove <b>{{ $document->original_name }}</b> <small>{{ $document->kind->label() }}</small></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="attachment-rows" data-attachment-rows>
            @for ($i = 0; $i < 3; $i++)
                @include('services._attachment-row', ['row' => $i])
            @endfor
        </div>
        {{-- The blank row behind "Add another file"; upload.js puts the next number where __row__ stands. --}}
        <template data-attachment-template>@include('services._attachment-row', ['row' => '__row__'])</template>
        <p><button type="button" class="btn btn-ghost btn-sm" data-add-attachment hidden><x-icon name="plus" /> Add another file</button></p>
    </div>
</fieldset>
