<?php

namespace App\Http\Requests;

use App\Actions\Scans\ConsumeScan;
use App\Actions\Scans\ScanToFile;
use App\Actions\Services\ServiceFields;
use App\Enums\CopyType;
use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\ScanSession;
use App\Models\Service;
use App\Rules\AllowedFileType;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * The add/edit form. Which fields are required depends on the button pressed (intent = draft | publish)
 * and comes from config("extrack.{intent}.required"); file types and sizes come from config('extrack.files').
 */
class SaveServiceRequest extends FormRequest
{
    public const INTENTS = ['draft', 'publish'];

    public function authorize(): bool
    {
        $user = $this->user();
        $service = $this->service();

        if ($user === null) {
            return false;
        }

        if ($service !== null) {
            return $user->can('update', $service)
                && ($this->intent() !== 'publish' || $service->state === ServiceState::Published || $user->can('publish', $service));
        }

        return $user->can('create', Service::class)
            && ($this->intent() !== 'publish' || $user->can('publish', $this->newDraft()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = (array) config("extrack.{$this->intent()}.required", []);
        $need = fn (string $field) => in_array($field, $required, true) ? 'required' : 'nullable';
        $maxKb = 'max:'.((int) config('extrack.files.max_mb') * 1024);
        $service = $this->service();

        // The report is part of every record: a new record needs one, an existing one already has it.
        $reportNeeded = $service === null || ! $service->reportDocument()->exists();

        $rules = [
            'intent' => ['required', Rule::in(self::INTENTS)],
            'version' => ['nullable', 'string', 'size:40'],
            'title' => [$need('title'), 'string', 'max:255'],
            'description' => [$need('description'), 'string', 'max:5000'],
            'category_id' => [$need('category_id'), 'integer', $this->offered('categories', [$service?->category_id])],
            'department_id' => $this->departmentRules($need('department_id'), $service),
            'municipality_id' => [$need('municipality_id'), 'integer', 'exists:municipalities,id'],
            'barangay_ids' => [$need('barangay_ids'), 'array', ...$this->atLeastOne('barangay_ids', $required)],
            'barangay_ids.*' => [
                'integer', 'distinct',
                $this->offered('barangays', $service?->barangays()->pluck('barangays.id')->all() ?? [])
                    ->where('municipality_id', $this->integer('municipality_id') ?: null),
            ],
            // Only completed services are recorded, and the start year becomes part of the permanent code.
            'start_date' => [$need('start_date'), 'date', 'after_or_equal:'.config('extrack.earliest_date'), 'before_or_equal:today'],
            'end_date' => [$need('end_date'), 'date', 'before_or_equal:today', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'beneficiaries' => [$need('beneficiaries'), 'integer', 'min:0', 'max:4000000000'],
            'sector_ids' => [$need('sector_ids'), 'array', ...$this->atLeastOne('sector_ids', $required)],
            'sector_ids.*' => ['integer', 'distinct', $this->offered('beneficiary_sectors', $service?->sectors()->pluck('beneficiary_sectors.id')->all() ?? [])],
            'partners' => [$need('partners'), 'string', 'max:255'],
            'amount_spent' => [$need('amount_spent'), 'numeric', 'min:0', 'max:9999999999.99'],
            'narrative' => [$need('narrative'), 'string', 'max:20000'],

            'report_file' => [
                ...($reportNeeded ? ['required_without:scan_session_id'] : []), 'nullable', 'file', $maxKb,
                new AllowedFileType((array) config('extrack.files.report_types')),
            ],
            'scan_session_id' => ['nullable', 'integer'],
            'report_copy_type' => ['nullable', 'required_with:report_file', Rule::enum(CopyType::class)],

            'attachments' => ['nullable', 'array'],
            'attachments.*.file' => ['required_without:attachments.*.scan_session_id', 'file', $maxKb, new AllowedFileType((array) config('extrack.files.types'))],
            'attachments.*.scan_session_id' => ['nullable', 'integer'],
            'attachments.*.kind' => ['required', Rule::enum(DocumentKind::class)->except([DocumentKind::AccomplishmentReport, DocumentKind::Photo])],
            'attachments.*.copy_type' => ['required', Rule::enum(CopyType::class)],

            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', $maxKb, new AllowedFileType((array) config('extrack.files.photo_types'))],
        ];

        if ($service === null) {
            $rules['remove_document_ids'] = ['prohibited'];
        } else {
            $rules['remove_document_ids'] = ['nullable', 'array'];
            $rules['remove_document_ids.*'] = ['integer', Rule::exists('documents', 'id')->where('service_id', $service->id)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $tooLarge = 'This file is larger than the '.config('extrack.files.max_mb').' MB limit';

        return [
            'report_file.required' => 'Choose the accomplishment report file.',
            'report_file.required_without' => 'Choose the accomplishment report file.',
            'report_file.max' => $tooLarge,
            'report_file.uploaded' => $tooLarge,
            'attachments.*.file.max' => $tooLarge,
            'attachments.*.file.uploaded' => $tooLarge,
            'attachments.*.kind.enum' => 'Add photos in the Photos area.',
            'photos.*.max' => $tooLarge,
            'photos.*.uploaded' => $tooLarge,
            'department_id.exists' => 'Choose a department of this campus.',
            'barangay_ids.*.exists' => 'Each barangay must be in the chosen municipality.',
            'start_date.after_or_equal' => 'Check the year of the start date.',
            'start_date.before_or_equal' => 'The start date is in the future. Only completed services are recorded.',
            'end_date.before_or_equal' => 'The service must have ended already.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'category_id' => 'category',
            'department_id' => 'department',
            'municipality_id' => 'municipality',
            'barangay_ids' => 'barangays',
            'sector_ids' => 'sectors',
            'beneficiaries' => 'people reached',
            'report_file' => 'report file',
            'report_copy_type' => 'soft or scanned choice for the report',
            'attachments.*.file' => 'file',
            'photos.*' => 'photo',
            'attachments.*.kind' => 'kind of file',
            'attachments.*.copy_type' => 'soft or scanned choice',
        ];
    }

    protected function prepareForValidation(): void
    {
        // A form row left without a file or a phone scan is just an unused row (the page shows a few empty ones).
        $rows = (array) $this->input('attachments', []);
        $files = (array) $this->file('attachments', []);
        $kept = [];
        foreach ($rows as $index => $row) {
            if (isset($files[$index]['file'])) {
                $kept[$index] = is_array($row) ? Arr::except($row, 'scan_session_id') : $row; // the chosen file wins
            } elseif (is_array($row) && filled($row['scan_session_id'] ?? null)) {
                $kept[$index] = $row;
            }
        }

        $this->merge(['attachments' => $kept]);
    }

    /**
     * The per-record photo limit, and the guard against PHP silently dropping files over max_file_uploads.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            // A scan the form cannot use (someone else's, spent, too old) is refused; a chosen file makes the scan irrelevant.
            if ($this->filled('scan_session_id') && ! $this->file('report_file') instanceof UploadedFile
                && ! $validator->errors()->has('scan_session_id') && $this->scanSession() === null) {
                $validator->errors()->add('report_file', $this->scanProblem($this->input('scan_session_id')));
            }
            foreach ($this->scanRows() as $index => $row) {
                if ($this->rowScan($index) === null) {
                    $validator->errors()->add("attachments.{$index}.scan_session_id", $this->about($row).$this->scanProblem($row['scan_session_id']));
                }
            }

            $max = (int) config('extrack.files.max_photos');
            $new = count(array_filter((array) $this->file('photos', []), fn ($file) => $file instanceof UploadedFile));
            $kept = $this->service()
                ? $this->service()->photos()->whereNotIn('id', $this->removeIds())->count()
                : 0;

            if ($new > 0 && $kept + $new > $max) {
                $validator->errors()->add('photos', "A record can have at most {$max} photos.");
            }

            $limit = (int) ini_get('max_file_uploads');
            $sent = $this->uploadedFileCount();
            if ($limit > 0 && $sent >= $limit) {
                $validator->errors()->add('photos', "Too many files in one save ({$sent}). Save up to ".($limit - 1).' at a time, then add the rest by editing the record.');
            }
        }];
    }

    /** @return list<int> */
    private function removeIds(): array
    {
        return ServiceFields::ids((array) $this->input('remove_document_ids', []));
    }

    private function uploadedFileCount(): int
    {
        $count = 0;
        $files = $this->allFiles();
        array_walk_recursive($files, function ($file) use (&$count) {
            $count += $file instanceof UploadedFile ? 1 : 0;
        });

        return $count;
    }

    /** The button pressed. Editing a published record always uses the publish rules. */
    public function intent(): string
    {
        if ($this->service()?->state === ServiceState::Published) {
            return 'publish';
        }

        $intent = $this->input('intent');

        return in_array($intent, self::INTENTS, true) ? $intent : 'draft';
    }

    /**
     * Every form field, as validated. A field left out is cleared (the form always sends them all).
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        $validated = $this->validated();
        $fields = [];

        foreach (ServiceFields::COLUMNS as $column) {
            $fields[$column] = $validated[$column] ?? null;
        }
        if ($this->user()?->isDepartmentUploader()) {
            $fields['department_id'] = $this->user()->department_id; // always the account's own, whatever was sent
        }
        foreach (array_keys(ServiceFields::LISTS) as $list) {
            $fields[$list] = ServiceFields::ids($validated[$list] ?? []);
        }

        return $fields;
    }

    /**
     * The chosen report, or the one made from a phone scan.
     *
     * @param  array<string, UploadedFile>  $scanned
     */
    public function reportFile(array $scanned = []): ?UploadedFile
    {
        $file = $this->validated('report_file');

        return $file instanceof UploadedFile ? $file : ($scanned['report_file'] ?? null);
    }

    /**
     * The phone scans this save turns into files, by form field (see SaveWithScans).
     *
     * @return array<string, array{session: ScanSession, label: string, name: string, about: string}>
     */
    public function scans(): array
    {
        $title = (string) $this->validated('title');
        $scans = [];

        if ($session = $this->scanSession()) {
            $scans['report_file'] = ['session' => $session, 'label' => 'report', 'name' => ScanToFile::name($title, 'report'), 'about' => ''];
        }

        $taken = $this->service()?->documents()->pluck('original_name')->all() ?? [];
        foreach ($this->scanRows() as $index => $row) {
            $kind = DocumentKind::from($row['kind']);
            $label = $kind === DocumentKind::Other ? 'document' : Str::lower($kind->label());
            $taken[] = $name = ScanToFile::name($title, $label, $taken);
            $scans["attachments.{$index}.scan_session_id"] = ['session' => $this->rowScan($index), 'label' => $label, 'name' => $name, 'about' => $this->about($row)];
        }

        return $scans;
    }

    /** Found once per request: after the save it is spent and would no longer be found. */
    private ?ScanSession $scan = null;

    /** The phone scan to turn into the report: only when no file was chosen (the chosen file wins) and the form may use it. */
    public function scanSession(): ?ScanSession
    {
        return $this->scan ??= $this->findScan();
    }

    /** @var array<int|string, ScanSession|null> The same for the "Other documents" rows. */
    private array $rowScans = [];

    private function rowScan(int|string $index): ?ScanSession
    {
        return $this->rowScans[$index] ??= $this->usableScan($this->input("attachments.{$index}.scan_session_id"));
    }

    /**
     * The "Other documents" rows that bring a phone scan instead of a file.
     *
     * @return array<int|string, array<string, mixed>>
     */
    private function scanRows(): array
    {
        return array_filter((array) $this->input('attachments', []), fn ($row) => is_array($row) && filled($row['scan_session_id'] ?? null));
    }

    /**
     * Says which row an error about a scan means.
     *
     * @param  array<string, mixed>  $row
     */
    private function about(array $row): string
    {
        $kind = is_string($row['kind'] ?? null) ? DocumentKind::tryFrom($row['kind']) : null;

        return ($kind?->label() ?? 'Other document').': ';
    }

    /** Why the form cannot use this scan: nothing photographed yet (this user's own, still open), or anything else. */
    private function scanProblem(mixed $id): string
    {
        $session = is_scalar($id) ? ScanSession::find((int) $id) : null;
        $empty = $session !== null && (int) $session->user_id === (int) $this->user()?->id
            && in_array($session->state(), ['waiting', 'connected'], true) && $session->pageCount() === 0;

        return $empty ? 'The phone has not sent any pages yet. Take the photos first, choose a file, or press Cancel on that scan.' : ConsumeScan::REFUSED;
    }

    private function findScan(): ?ScanSession
    {
        return $this->file('report_file') instanceof UploadedFile ? null : $this->usableScan($this->input('scan_session_id'));
    }

    private function usableScan(mixed $id): ?ScanSession
    {
        $session = filled($id) && is_scalar($id) ? ScanSession::find((int) $id) : null;

        return $session !== null && $this->user() !== null && $session->isUsableByForm($this->user(), $this->service()) ? $session : null;
    }

    /** The record's version when the form was opened; null when adding. */
    public function openedVersion(): ?string
    {
        return $this->validated('version');
    }

    public function reportCopy(): CopyType
    {
        if ($this->scanSession() !== null) {
            return CopyType::Scanned;
        }

        return CopyType::tryFrom((string) $this->validated('report_copy_type')) ?? CopyType::Soft;
    }

    /**
     * @param  array<string, UploadedFile>  $scanned  the PDFs made from phone scans, by form field
     * @return list<array{file: UploadedFile, kind: DocumentKind, copy_type: CopyType}>
     */
    public function attachments(array $scanned = []): array
    {
        $attachments = (array) $this->validated('attachments', []);
        ksort($attachments); // in the form's order: the validator puts the rows with a file first

        $rows = [];
        foreach ($attachments as $index => $row) {
            $scan = $scanned["attachments.{$index}.scan_session_id"] ?? null;
            $rows[] = [
                'file' => $row['file'] ?? $scan,
                'kind' => DocumentKind::from($row['kind']),
                'copy_type' => $scan ? CopyType::Scanned : CopyType::from($row['copy_type']),
            ];
        }

        // Photos are stored as soft copies, exactly as uploaded (originals are kept).
        foreach ((array) $this->validated('photos', []) as $photo) {
            $rows[] = ['file' => $photo, 'kind' => DocumentKind::Photo, 'copy_type' => CopyType::Soft];
        }

        return $rows;
    }

    /**
     * @return list<int>
     */
    public function removeDocumentIds(): array
    {
        return ServiceFields::ids($this->validated('remove_document_ids', []));
    }

    private function service(): ?Service
    {
        $service = $this->route('service');

        return $service instanceof Service ? $service : null;
    }

    /**
     * A reference row a form can pick: a visible one, or a hidden one the record already has.
     *
     * @param  array<int, int|null>  $current
     */
    private function offered(string $table, array $current): Exists
    {
        $current = array_filter($current, fn ($id) => $id !== null);

        return Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('is_hidden', false)->orWhereIn('id', $current)
        );
    }

    /**
     * A Department Uploader's department is fixed: anything else they send is refused. Everyone else picks a department
     * of the record's own campus; a hidden one only while the record already has it.
     *
     * @return list<mixed>
     */
    private function departmentRules(string $need, ?Service $service): array
    {
        if ($this->user()?->isDepartmentUploader()) {
            return ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if (is_scalar($value) && filled($value) && (string) $value !== (string) $this->user()->department_id) {
                    $fail('You can only add records for your own department.');
                }
            }];
        }

        return [$need, 'integer', Rule::exists('departments', 'id')->where(
            fn ($query) => $query->where('campus_id', $this->recordCampusId())
                ->where(fn ($visible) => $visible->where('is_hidden', false)->orWhere('id', $service?->department_id ?? 0))
        )];
    }

    /** The campus the record belongs to: its own when editing, the uploader's when adding. */
    private function recordCampusId(): ?int
    {
        return $this->service()?->campus_id ?? $this->user()?->campus_id;
    }

    /** A stand-in for the record about to be created, so the publish policy can be asked about it. */
    private function newDraft(): Service
    {
        return Service::newDraftFor($this->user());
    }

    /**
     * @param  list<string>  $required
     * @return list<string>
     */
    private function atLeastOne(string $field, array $required): array
    {
        return in_array($field, $required, true) ? ['min:1'] : [];
    }
}
