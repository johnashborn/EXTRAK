@php($types = config('extrack.files.types'))
@php($supporting = $service->exists ? $service->documents->reject(fn ($d) => $d->kind === \App\Enums\DocumentKind::AccomplishmentReport) : collect())
@php($removing = collect(old('remove_document_ids', []))->map(fn ($id) => (int) $id)->all())

<fieldset class="panel form-step">
    <legend class="sr-only">Step 3: Supporting files (optional)</legend>
    <div class="step-head" aria-hidden="true">
        <span class="step-number">3</span>
        <div>
            <h2>Supporting files <span class="optional">(optional)</span></h2>
            <p>Attendance sheets, photos, letters, the proposal, the MOA and other files.
                {{ strtoupper(implode(', ', $types)) }}, up to {{ $maxMb }} MB each.</p>
        </div>
    </div>

    <div class="step-body">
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
                <div class="attachment-row" data-attachment-row>
                    <div class="field">
                        <label for="attachments-{{ $i }}-file">File</label>
                        <input id="attachments-{{ $i }}-file" name="attachments[{{ $i }}][file]" type="file" class="file-input"
                               accept="{{ collect($types)->map(fn ($t) => '.'.$t)->implode(',') }}">
                    </div>
                    <div class="field">
                        <label for="attachments-{{ $i }}-kind">Kind</label>
                        <select id="attachments-{{ $i }}-kind" name="attachments[{{ $i }}][kind]">
                            @foreach ($kinds as $kind)
                                <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="attachments-{{ $i }}-copy">Copy</label>
                        <select id="attachments-{{ $i }}-copy" name="attachments[{{ $i }}][copy_type]">
                            @foreach (\App\Enums\CopyType::cases() as $copy)
                                <option value="{{ $copy->value }}">{{ $copy === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endfor
        </div>
        <p><button type="button" class="btn btn-ghost btn-sm" data-add-attachment hidden><x-icon name="plus" /> Add another file</button></p>
    </div>
</fieldset>
