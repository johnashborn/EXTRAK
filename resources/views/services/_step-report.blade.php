@php($report = $service->exists ? $service->documents->firstWhere('kind', \App\Enums\DocumentKind::AccomplishmentReport) : null)
@php($reportTypes = config('extrack.files.report_types'))

<fieldset class="panel form-step">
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
                   @unless($report) required @endunless>
        </div>

        <fieldset class="field">
            <legend>Is the report a soft copy or a scanned copy?</legend>
            <div class="choice-row">
                @foreach (\App\Enums\CopyType::cases() as $copy)
                    <label class="choice">
                        <input type="radio" name="report_copy_type" value="{{ $copy->value }}"
                               @checked(old('report_copy_type', $report?->copy_type?->value ?? \App\Enums\CopyType::Soft->value) === $copy->value)>
                        <span>{{ $copy === \App\Enums\CopyType::Scanned ? 'Scanned copy' : 'Soft copy' }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    </div>
</fieldset>
