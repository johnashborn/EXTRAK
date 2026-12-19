<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class DocumentViewerTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function campus(string $name = 'Balilihan'): Campus
    {
        return Campus::create(['name' => $name, 'municipality' => $name]);
    }

    private function document(Campus $campus, bool $published, array $attributes = []): Document
    {
        $service = Service::factory()->for($campus)->create(['state' => $published ? ServiceState::Published : ServiceState::Draft]);
        $attributes += ['original_name' => 'report.docx', 'mime' => self::DOCX];
        $document = Document::factory()->for($service)->create($attributes + ['path' => "documents/{$service->id}/abc.bin"]);
        Storage::disk('local')->put($document->path, 'docx bytes');

        return $document;
    }

    private function viewCount(Document $document, string $action = 'document_viewed'): int
    {
        return ActivityLog::where('action', $action)->where('subject_id', $document->id)->count();
    }

    public function test_viewer_page_renders_without_download_and_logs_once(): void
    {
        $document = $this->document($this->campus(), true, ['original_name' => 'Quarterly Report.docx']);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('documents.view', $document))
            ->assertOk()
            ->assertSee('Quarterly Report.docx')
            ->assertSee(route('documents.content', $document), false)
            ->assertDontSee(route('documents.download', $document), false);

        $this->assertSame(1, $this->viewCount($document));
    }

    public function test_other_campus_draft_is_denied_on_view_and_content(): void
    {
        $document = $this->document($this->campus(), false);
        $other = User::factory()->extensionDirector($this->campus('Calape'))->create();

        $this->actingAs($other)->get(route('documents.view', $document))->assertForbidden();
        $this->actingAs($other)->get(route('documents.content', $document))->assertForbidden();
        $this->assertSame(0, $this->viewCount($document));
    }

    public function test_content_returns_bytes_with_lockdown_headers_and_logs_one_view(): void
    {
        $document = $this->document($this->campus(), true);

        $response = $this->actingAs(User::factory()->president()->create())
            ->get(route('documents.content', $document))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');

        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('docx bytes', $response->streamedContent());
        $this->get(route('documents.content', $document))->assertOk();
        $this->assertSame(1, $this->viewCount($document));
        $this->assertSame(0, $this->viewCount($document, 'document_downloaded'));
    }

    public function test_viewer_is_not_offered_for_other_types(): void
    {
        $pdf = $this->document($this->campus(), true, ['original_name' => 'a.pdf', 'mime' => 'application/pdf']);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('documents.view', $pdf))
            ->assertNotFound();
    }

    public function test_record_page_view_links_match_file_type(): void
    {
        $campus = $this->campus();
        $docx = $this->document($campus, true);
        $service = $docx->service;
        $pdf = Document::factory()->for($service)->create(['original_name' => 'a.pdf', 'mime' => 'application/pdf', 'path' => 'documents/x.pdf']);
        $xlsx = Document::factory()->for($service)->create(['original_name' => 'b.xlsx', 'mime' => self::XLSX, 'path' => 'documents/y.xlsx']);
        $zip = Document::factory()->for($service)->create(['original_name' => 'c.zip', 'mime' => 'application/zip', 'path' => 'documents/z.zip']);

        $response = $this->actingAs(User::factory()->president()->create())
            ->get(route('services.show', $service))
            ->assertOk()
            ->assertSee('href="'.route('documents.view', $docx).'"', false)
            ->assertSee('href="'.route('documents.view', $xlsx).'"', false)
            ->assertSee('href="'.route('documents.show', $pdf).'"', false)
            ->assertDontSee('href="'.route('documents.show', $docx).'"', false)
            ->assertDontSee('href="'.route('documents.show', $zip).'"', false)
            ->assertSee('href="'.route('documents.download', $zip).'"', false);
    }

    public function test_viewer_page_uses_a_sandboxed_iframe_without_scripts(): void
    {
        $document = $this->document($this->campus(), true);

        $html = $this->actingAs(User::factory()->president()->create())
            ->get(route('documents.view', $document))
            ->assertOk()
            ->assertSee('<iframe', false)
            ->assertSee('sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"', false)
            ->getContent();

        $this->assertStringNotContainsString('allow-scripts', $html);
        $this->assertMatchesRegularExpression('/<script[^>]+src="[^"]*viewer[^"]*\.js"/', $html);
    }

    public function test_real_docx_upload_gets_a_viewer_link_whatever_mime_was_sniffed(): void
    {
        Storage::fake('public');
        $this->withoutVite();
        $this->setUpReferenceData();
        $uploader = User::factory()->extensionDirector($this->balilihan)->create();

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hello</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        $file = new UploadedFile($path, 'Narrative Report.docx', null, null, true);

        $this->actingAs($uploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'report_file' => $file]))
            ->assertOk();

        $document = Document::latest('id')->firstOrFail();
        fwrite(STDERR, "\nStored mime for uploaded DOCX: {$document->mime}\n");

        $this->assertSame('docx', $document->viewerKind());
        $this->actingAs($uploader)
            ->get(route('services.show', $document->service))
            ->assertOk()
            ->assertSee('href="'.route('documents.view', $document).'"', false);
    }

    public function test_generic_mimes_with_office_extension_are_viewable(): void
    {
        foreach (['application/zip', 'application/octet-stream'] as $mime) {
            $this->assertSame('xlsx', (new Document(['original_name' => 'Data.XLSX', 'mime' => $mime]))->viewerKind());
        }
        $this->assertNull((new Document(['original_name' => 'a.zip', 'mime' => 'application/zip']))->viewerKind());
    }
}
