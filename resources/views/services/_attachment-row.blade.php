{{-- One "Other documents" row: a file, or pages scanned with a phone. --}}
<div class="attachment-row" data-attachment-row x-data="scanPanel(@js([
    'endpoint' => url('/scans'),
    'serviceId' => $service->exists ? $service->id : null,
    'savedAs' => 'this document',
]))">
    <div class="field">
        <label for="attachments-{{ $row }}-file">File</label>
        <input id="attachments-{{ $row }}-file" name="attachments[{{ $row }}][file]" type="file" class="file-input" @change="chosen = $event.target.files.length > 0"
               accept="{{ collect($types)->map(fn ($t) => '.'.$t)->implode(',') }}">
    </div>
    <div class="field">
        <label for="attachments-{{ $row }}-kind">Kind</label>
        <select id="attachments-{{ $row }}-kind" name="attachments[{{ $row }}][kind]" x-ref="kind">
            @foreach ($kinds as $kind)
                <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="attachments-{{ $row }}-copy">Copy</label>
        <select id="attachments-{{ $row }}-copy" name="attachments[{{ $row }}][copy_type]" x-model="copy">
            @foreach (\App\Enums\CopyType::cases() as $copy)
                <option value="{{ $copy->value }}">{{ $copy === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }}</option>
            @endforeach
        </select>
    </div>

    <input type="hidden" name="attachments[{{ $row }}][scan_session_id]" value="" :value="scanId">
    @include('services._scan-panel')
</div>
