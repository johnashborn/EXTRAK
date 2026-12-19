@php($report = $service->exists ? $service->documents->firstWhere('kind', \App\Enums\DocumentKind::AccomplishmentReport) : null)
@php($reportTypes = config('extrack.files.report_types'))
@php($copyNow = old('report_copy_type', $report?->copy_type?->value ?? \App\Enums\CopyType::Soft->value))

<fieldset class="panel form-step" x-data="scanPanel(@js([
    'endpoint' => url('/scans'),
    'serviceId' => $service->exists ? $service->id : null,
    'scanId' => old('scan_session_id'),
    'copy' => $copyNow,
    'needsFile' => $report === null,
    'openMinutes' => (int) config('extrack.scan.open_minutes'),
]))">
    <legend class="sr-only">Step 1: The accomplishment report</legend>
    <div class="step-head" aria-hidden="true">
        <span class="step-number">1</span>
        <div>
            <h2>The accomplishment report</h2>
            <p>{{ strtoupper(implode(', ', $reportTypes)) }}, up to {{ $maxMb }} MB.</p>
        </div>
    </div>

    <div class="step-body">
        @if ($report)
            <p class="file-current">
                <x-icon name="file" />
                <span><b>{{ $report->original_name }}</b>
                    <small>{{ $report->copy_type === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }} · choose a new file only to replace it</small></span>
            </p>
        @endif

        <div class="field">
            <label for="report_file">Report file</label>
            <input id="report_file" name="report_file" type="file" class="file-input"
                   accept="{{ collect($reportTypes)->map(fn ($t) => '.'.$t)->implode(',') }}"
                   @unless($report) required @endunless
                   @change="chosen = $event.target.files.length > 0" :required="needsFile && !scanId">
        </div>

        <fieldset class="field">
            <legend>Is the report a soft copy or a scanned copy?</legend>
            <div class="choice-row">
                @foreach (\App\Enums\CopyType::cases() as $copy)
                    <label class="choice">
                        <input type="radio" name="report_copy_type" value="{{ $copy->value }}"
                               x-model="copy" @checked($copyNow === $copy->value)>
                        <span>{{ $copy === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <input type="hidden" name="scan_session_id" value="{{ old('scan_session_id') }}" :value="scanId">

        <div class="scan-panel" x-cloak x-show="copy === 'scanned'">
            <button type="button" class="btn btn-secondary" x-show="!open" @click="start()" :disabled="busy">
                <x-icon name="phone" /> Scan with my phone
            </button>

            <div class="scan-box" x-show="open" x-motion.unfold role="group" aria-label="Scan with my phone">
                <div class="scan-qr" x-show="qr">
                    <div class="scan-qr-image" x-html="qr" aria-hidden="true"></div>
                    <div>
                        <p>Scan this with your phone's camera. The link works for {{ (int) config('extrack.scan.open_minutes') }} minutes.</p>
                        <p class="scan-link"><a :href="url" x-text="url" target="_blank" rel="noopener"></a></p>
                        <p class="callout callout-warning" x-show="localhost">Phones can't open localhost. Set PHONE_SCAN_URL to this computer's network address.</p>
                    </div>
                </div>

                <p class="scan-status" x-ref="status" role="status" aria-live="polite" x-text="message"></p>
                <p class="scan-note" x-show="chosen && pages > 0">The file you chose will be used, not the scanned pages.</p>
                <p class="scan-error" role="alert" x-show="error" x-text="error"></p>

                <div class="scan-actions">
                    <button type="button" class="btn btn-ghost" @click="startOver()" :disabled="busy">Start over</button>
                    <button type="button" class="btn btn-ghost" @click="cancel()" :disabled="busy">Cancel</button>
                </div>
            </div>
        </div>
    </div>
</fieldset>
