<?php

namespace Tests\Feature;

use App\Actions\Scans\ConsumeScan;
use App\Enums\CopyType;
use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\Department;
use App\Models\ScanSession;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

/** The record form turns a finished phone scan into the report (spec 11.3, phone-scan design). */
class ScanOnFormTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private const REFUSED = "That phone scan can't be used any more. Scan again or choose a file.";

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutVite();
        $this->setUpReferenceData();

        $this->director = User::factory()->extensionDirector($this->balilihan)->create();
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(300, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 160));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** A session with two real page files on the fake disk. */
    private function scan(?User $user = null, array $attributes = []): ScanSession
    {
        $session = ScanSession::factory()->create(array_merge(['user_id' => ($user ?? $this->director)->id, 'status' => ScanSession::FINISHED], $attributes));

        $pages = [];
        foreach (['aaa.jpg', 'bbb.jpg'] as $i => $file) {
            Storage::disk('local')->put($session->directory().'/'.$file, $this->jpeg());
            $pages[] = ['page_id' => "page-{$i}", 'file' => $file];
        }
        $session->update(['pages' => $pages]);

        return $session->refresh();
    }

    /** The form payload for a scan: no report file. */
    private function scanPayload(ScanSession $session, array $overrides = []): array
    {
        return $this->fullPayload(array_merge(['report_file' => null, 'report_copy_type' => null, 'scan_session_id' => $session->id], $overrides));
    }

    private function save(array $payload, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->director)->postJson(route('services.store'), $payload);
    }

    public function test_new_record_saves_scanned_pages_as_one_pdf_report(): void
    {
        $session = $this->scan();

        $this->save($this->scanPayload($session))->assertOk();

        $report = Service::withoutGlobalScopes()->firstOrFail()->reportDocument;
        $this->assertSame(DocumentKind::AccomplishmentReport, $report->kind);
        $this->assertSame(CopyType::Scanned, $report->copy_type);
        $this->assertSame('application/pdf', $report->mime);
        $this->assertSame('Mushroom growing for farmers – scanned report.pdf', $report->original_name);

        $bytes = Storage::disk('local')->get($report->path);
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertSame(2, substr_count($bytes, '/Type /Page '));

        $this->assertSame(ScanSession::CONSUMED, $session->refresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles($session->directory()));
    }

    public function test_scan_forces_the_scanned_copy_type_even_if_soft_was_sent(): void
    {
        $session = $this->scan();

        $this->save($this->scanPayload($session, ['report_copy_type' => CopyType::Soft->value]))->assertOk();

        $this->assertSame(CopyType::Scanned, Service::withoutGlobalScopes()->firstOrFail()->reportDocument->copy_type);
    }

    public function test_edit_form_scan_replaces_the_report(): void
    {
        $service = $this->completeService($this->balilihan);
        $old = $service->reportDocument;
        $session = $this->scan(attributes: ['service_id' => $service->id]);

        $this->actingAs($this->director)->putJson(route('services.update', $service), $this->scanPayload($session, ['intent' => 'draft']))->assertOk();

        $reports = $service->documents()->where('kind', DocumentKind::AccomplishmentReport)->get();
        $this->assertCount(1, $reports);
        $this->assertNotSame($old->id, $reports->first()->id);
        $this->assertSame(CopyType::Scanned, $reports->first()->copy_type);
        $this->assertSame('application/pdf', $reports->first()->mime);
        $this->assertSame(ScanSession::CONSUMED, $session->refresh()->status);
    }

    public function test_chosen_file_wins_over_scan(): void
    {
        $session = $this->scan();

        $this->save($this->scanPayload($session, ['report_file' => $this->pdf('mine.pdf'), 'report_copy_type' => 'soft']))->assertOk();

        $report = Service::withoutGlobalScopes()->firstOrFail()->reportDocument;
        $this->assertSame('mine.pdf', $report->original_name);
        $this->assertSame(CopyType::Soft, $report->copy_type);
        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
        $this->assertSame(2, $session->pageCount());
    }

    public function test_other_users_or_consumed_or_expired_scan_is_refused(): void
    {
        $someoneElse = User::factory()->extensionDirector($this->balilihan)->create();
        $bad = [
            'another user' => $this->scan($someoneElse),
            'consumed' => $this->scan(attributes: ['status' => ScanSession::CONSUMED]),
            'expired' => $this->scan(attributes: ['created_at' => now()->subHours((int) config('extrack.scan.keep_hours') + 1)]),
            'another record' => $this->scan(attributes: ['service_id' => $this->completeService($this->balilihan)->id]),
        ];

        foreach ($bad as $label => $session) {
            $before = $session->fresh()->only(['status', 'pages']);

            $this->save($this->scanPayload($session))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['report_file' => self::REFUSED]);

            $this->assertSame($before, $session->fresh()->only(['status', 'pages']), $label);
        }

        // Only the record made for "another record" exists: nothing was created by the refused saves.
        $this->assertSame(1, Service::withoutGlobalScopes()->count());
    }

    public function test_failed_validation_keeps_the_scan_for_the_next_save(): void
    {
        $session = $this->scan();
        $create = route('services.create');

        $this->actingAs($this->director)->from($create)
            ->post(route('services.store'), $this->scanPayload($session, ['title' => '']))
            ->assertRedirect($create)
            ->assertSessionHasErrors('title');

        $this->assertTrue($session->refresh()->isUsableByForm($this->director, null));
        $this->assertSame(ScanSession::FINISHED, $session->status);

        $this->get($create)
            ->assertOk()
            ->assertSee('name="scan_session_id"', false)
            ->assertSee('value="'.$session->id.'"', false);

        $this->save($this->scanPayload($session))->assertOk();
        $this->assertSame(ScanSession::CONSUMED, $session->refresh()->status);
        $this->assertSame('application/pdf', Service::withoutGlobalScopes()->firstOrFail()->reportDocument->mime);
    }

    public function test_scanned_pdf_over_the_size_limit_is_a_validation_error(): void
    {
        config(['extrack.files.max_mb' => 0.001]);
        $session = $this->scan();

        $this->save($this->scanPayload($session))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['report_file' => 'The scanned report is larger than 0.001 MB. Remove some pages or scan again.']);

        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
        $this->assertSame(2, $session->pageCount());
        $this->assertSame(0, Service::withoutGlobalScopes()->count());
    }

    public function test_department_uploader_can_publish_with_a_scan(): void
    {
        $ccis = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'CCIS', 'name' => 'College of Computing and Information Sciences']);
        $uploader = User::factory()->departmentUploader($ccis)->create();
        $session = $this->scan($uploader);

        $this->save($this->scanPayload($session, ['intent' => 'publish', 'department_id' => null]), $uploader)->assertOk();

        $service = Service::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(ServiceState::Published, $service->state);
        $this->assertSame($ccis->id, $service->department_id);
        $this->assertSame(CopyType::Scanned, $service->reportDocument->copy_type);
        $this->assertSame(ScanSession::CONSUMED, $session->refresh()->status);
    }

    public function test_report_step_shows_scan_with_my_phone(): void
    {
        $this->actingAs($this->director)->get(route('services.create'))
            ->assertOk()
            ->assertSee('Scan with my phone');
    }

    public function test_scan_without_pages_says_to_take_the_photos(): void
    {
        $session = ScanSession::factory()->create(['user_id' => $this->director->id]);

        $this->save($this->scanPayload($session))->assertUnprocessable()
            ->assertJsonValidationErrors(['report_file' => 'The phone has not sent any pages yet.']);
    }

    public function test_scan_whose_page_files_are_gone_is_refused_not_an_error(): void
    {
        $session = $this->scan();
        Storage::disk('local')->deleteDirectory($session->directory());

        $this->save($this->scanPayload($session))->assertUnprocessable()->assertJsonValidationErrors(['report_file' => self::REFUSED]);
        $this->assertSame(0, Service::withoutGlobalScopes()->count());
    }

    public function test_a_scan_spent_by_another_save_makes_no_second_record(): void
    {
        $session = $this->scan();
        $stale = ScanSession::find($session->id);
        $session->update(['status' => ScanSession::CONSUMED]);

        $saved = false;
        try {
            app(ConsumeScan::class)->during($stale, function () use (&$saved) {
                $saved = true;
            });
            $this->fail('A spent scan was used again.');
        } catch (ValidationException $e) {
            $this->assertSame([self::REFUSED], $e->errors()['report_file']);
        }
        $this->assertFalse($saved);
    }

    public function test_a_failed_save_gives_the_scan_back(): void
    {
        $session = $this->scan();

        try {
            app(ConsumeScan::class)->during($session, fn () => throw new RuntimeException('disk full'));
        } catch (RuntimeException) {
        }

        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
        $this->assertCount(2, Storage::disk('local')->allFiles($session->directory()));
    }

    public function test_a_page_that_arrives_during_the_save_is_not_lost(): void
    {
        $session = $this->scan(attributes: ['status' => ScanSession::OPEN]);
        $read = ScanSession::find($session->id);
        $session->update(['pages' => [...$session->pages, ['page_id' => 'page-late', 'file' => 'ccc.jpg']]]);

        try {
            app(ConsumeScan::class)->during($read, fn () => $this->fail('Saved without the late page.'));
        } catch (ValidationException $e) {
            $this->assertStringContainsString('still sending pages', $e->errors()['report_file'][0]);
        }
        $this->assertCount(3, $session->refresh()->pages);
    }

    /** One "Other documents" row that sends a scan and no file. */
    private function row(ScanSession $session, array $overrides = []): array
    {
        return array_merge(['kind' => DocumentKind::Attendance->value, 'copy_type' => CopyType::Scanned->value, 'scan_session_id' => $session->id], $overrides);
    }

    public function test_other_documents_can_be_phone_scans(): void
    {
        $report = $this->scan();
        $attendance = $this->scan();
        $letter = $this->scan();

        $this->save($this->scanPayload($report, ['attachments' => [
            $this->row($attendance),
            ['kind' => DocumentKind::Proposal->value, 'copy_type' => CopyType::Soft->value, 'scan_session_id' => ''], // an unused row
            $this->row($letter, ['kind' => DocumentKind::Letter->value, 'copy_type' => CopyType::Soft->value]),
            ['file' => $this->pdf('moa.pdf'), 'kind' => DocumentKind::Moa->value, 'copy_type' => CopyType::Soft->value],
        ]]))->assertOk();

        $service = Service::withoutGlobalScopes()->firstOrFail();
        $this->assertSame([
            'Mushroom growing for farmers – scanned report.pdf',
            'Mushroom growing for farmers – scanned attendance sheet.pdf',
            'Mushroom growing for farmers – scanned letter.pdf',
            'moa.pdf',
        ], $service->documents()->orderBy('id')->pluck('original_name')->all());

        $scanned = $service->documents()->whereIn('kind', [DocumentKind::Attendance, DocumentKind::Letter])->get();
        $this->assertCount(2, $scanned);
        foreach ($scanned as $document) {
            $this->assertSame(CopyType::Scanned, $document->copy_type);
            $this->assertSame('application/pdf', $document->mime);
            $this->assertSame(2, substr_count(Storage::disk('local')->get($document->path), '/Type /Page '));
        }
        foreach ([$report, $attendance, $letter] as $session) {
            $this->assertSame(ScanSession::CONSUMED, $session->refresh()->status);
            $this->assertSame([], Storage::disk('local')->allFiles($session->directory()));
        }
    }

    public function test_scans_of_the_same_kind_get_different_names(): void
    {
        $service = $this->completeService($this->balilihan);
        $edit = fn (array $rows) => $this->actingAs($this->director)->putJson(
            route('services.update', $service),
            $this->fullPayload(['intent' => 'draft', 'report_file' => null, 'report_copy_type' => null, 'attachments' => $rows]),
        )->assertOk();

        $edit([$this->row($this->scan(attributes: ['service_id' => $service->id])), $this->row($this->scan(attributes: ['service_id' => $service->id]))]);
        $edit([$this->row($this->scan(attributes: ['service_id' => $service->id]))]);

        $this->assertSame([
            'Mushroom growing for farmers – scanned attendance sheet.pdf',
            'Mushroom growing for farmers – scanned attendance sheet 2.pdf',
            'Mushroom growing for farmers – scanned attendance sheet 3.pdf',
        ], $service->documents()->where('kind', DocumentKind::Attendance)->orderBy('id')->pluck('original_name')->all());
    }

    public function test_chosen_file_wins_over_a_row_scan(): void
    {
        $session = $this->scan();

        $this->save($this->fullPayload(['attachments' => [$this->row($session, ['file' => $this->pdf('mine.pdf')])]]))->assertOk();

        $documents = Service::withoutGlobalScopes()->firstOrFail()->documents()->where('kind', DocumentKind::Attendance)->get();
        $this->assertSame(['mine.pdf'], $documents->pluck('original_name')->all());
        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
    }

    public function test_a_row_scan_the_user_may_not_use_is_refused(): void
    {
        $someoneElse = User::factory()->extensionDirector($this->balilihan)->create();
        $good = $this->scan();
        $bad = [
            'another user' => $this->scan($someoneElse),
            'consumed' => $this->scan(attributes: ['status' => ScanSession::CONSUMED]),
            'another record' => $this->scan(attributes: ['service_id' => $this->completeService($this->balilihan)->id]),
        ];

        foreach ($bad as $label => $session) {
            $this->save($this->fullPayload(['attachments' => [$this->row($good), $this->row($session)]]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['attachments.1.scan_session_id' => 'Attendance sheet: '.self::REFUSED]);
            $this->assertSame(ScanSession::FINISHED, $good->refresh()->status, $label);
        }
        $this->save($this->fullPayload(['attachments' => [$this->row($good, ['scan_session_id' => ['x']])]]))->assertUnprocessable();

        $this->assertSame(1, Service::withoutGlobalScopes()->count());
    }

    public function test_a_row_scan_without_pages_says_to_take_the_photos(): void
    {
        $session = ScanSession::factory()->create(['user_id' => $this->director->id]);

        $this->save($this->fullPayload(['attachments' => [$this->row($session)]]))->assertUnprocessable()
            ->assertJsonValidationErrors(['attachments.0.scan_session_id' => 'Attendance sheet: The phone has not sent any pages yet.']);
    }

    public function test_one_scan_cannot_be_used_twice_in_one_save(): void
    {
        $session = $this->scan();

        $this->save($this->scanPayload($session, ['attachments' => [$this->row($session)]]))->assertUnprocessable();

        $this->assertSame(0, Service::withoutGlobalScopes()->count());
        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
        $this->assertCount(2, Storage::disk('local')->allFiles($session->directory()));
    }

    public function test_a_row_scan_over_the_size_limit_is_a_validation_error(): void
    {
        config(['extrack.files.max_mb' => 0.001]);
        $service = $this->completeService($this->balilihan);
        $session = $this->scan(attributes: ['service_id' => $service->id]);

        $this->actingAs($this->director)->putJson(route('services.update', $service), $this->fullPayload([
            'intent' => 'draft', 'report_file' => null, 'report_copy_type' => null, 'attachments' => [$this->row($session)],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'attachments.0.scan_session_id' => 'The scanned attendance sheet is larger than 0.001 MB. Remove some pages or scan again.',
        ]);

        $this->assertSame(ScanSession::FINISHED, $session->refresh()->status);
        $this->assertSame(0, $service->documents()->where('kind', DocumentKind::Attendance)->count());
    }

    public function test_every_other_documents_row_offers_the_phone(): void
    {
        $html = $this->actingAs($this->director)->get(route('services.create'))->assertOk()->getContent();

        foreach ([0, 1, 2, '__row__'] as $row) { // __row__ is the blank row behind "Add another file"
            $this->assertStringContainsString('name="attachments['.$row.'][scan_session_id]"', $html);
        }
        $this->assertSame(5, substr_count($html, 'data-scan-start')); // the report, three rows and the blank row
    }
}
