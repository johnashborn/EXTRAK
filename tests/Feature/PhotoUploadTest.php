<?php

namespace Tests\Feature;

use App\Enums\CopyType;
use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class PhotoUploadTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();

        $this->setUpReferenceData();
        $this->uploader = User::factory()->extensionDirector($this->balilihan)->create();
    }

    /** @return list<UploadedFile> */
    private function photos(int $count): array
    {
        return array_map(fn (int $i) => UploadedFile::fake()->image("photo-{$i}.jpg", 40, 30), range(1, $count));
    }

    private function store(array $overrides = [])
    {
        return $this->actingAs($this->uploader)
            ->postJson(route('services.store'), $this->fullPayload(array_merge(['intent' => 'draft'], $overrides)));
    }

    public function test_three_photos_are_stored_as_soft_photo_documents(): void
    {
        $this->store(['photos' => $this->photos(3)])->assertOk();

        $photos = Service::firstOrFail()->documents()->where('kind', DocumentKind::Photo->value)->get();
        $this->assertCount(3, $photos);
        $this->assertTrue($photos->every(fn (Document $d) => $d->copy_type === CopyType::Soft));
    }

    public function test_photo_limit_counts_existing_photos_and_removals_free_a_slot(): void
    {
        config(['extrack.files.max_photos' => 2]);
        $max = config('extrack.files.max_photos');

        $this->store(['photos' => $this->photos($max + 1)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photos')
            ->assertJsonFragment(['A record can have at most 2 photos.']);
        $this->assertSame(0, Service::count());

        $this->store(['photos' => $this->photos($max)])->assertOk();
        $service = Service::firstOrFail();
        $existing = $service->photos()->pluck('id')->all();

        $this->actingAs($this->uploader)
            ->putJson(route('services.update', $service), $this->fullPayload(['intent' => 'draft', 'photos' => $this->photos(1)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('photos');

        $this->actingAs($this->uploader)
            ->putJson(route('services.update', $service), $this->fullPayload([
                'intent' => 'draft', 'photos' => $this->photos(1), 'remove_document_ids' => [$existing[0]],
            ]))
            ->assertOk();
        $this->assertSame($max, $service->photos()->count());
    }

    public function test_non_image_in_photos_is_rejected(): void
    {
        $this->store(['photos' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photos.0');
    }

    public function test_photo_kind_is_rejected_as_an_attachment(): void
    {
        $this->store(['attachments' => [
            ['file' => UploadedFile::fake()->image('p.jpg'), 'kind' => 'photo', 'copy_type' => 'soft'],
        ]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('attachments.0.kind')
            ->assertJsonFragment(['Add photos in the Photos area.']);
    }

    public function test_too_many_files_in_one_request_fails_instead_of_saving_a_partial_set(): void
    {
        $limit = (int) ini_get('max_file_uploads');
        $this->assertGreaterThan(1, $limit);
        // Keep the per-record cap out of the way so only the upload-limit guard can fail.
        config(['extrack.files.max_photos' => $limit + 10]);

        // The report is one file, so this reaches the limit exactly.
        $response = $this->store(['photos' => $this->photos($limit - 1)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photos');

        $messages = $response->json('errors.photos');
        $this->assertSame(
            ["Too many files in one save ({$limit}). Save up to ".($limit - 1).' at a time, then add the rest by editing the record.'],
            $messages
        );
        $this->assertSame(['photos'], array_keys($response->json('errors')));
        $this->assertSame(0, Service::count());
    }

    public function test_form_renders_the_photo_input_and_limit(): void
    {
        $html = $this->actingAs($this->uploader)->get(route('services.create'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*name="photos\[\]"[^>]*multiple/', $html);
        $this->assertStringContainsString('of '.config('extrack.files.max_photos').' photos', $html);
        $this->assertStringContainsString('data-max-files="'.(int) ini_get('max_file_uploads').'"', $html);
        $this->assertStringNotContainsString('<option value="photo">', $html);
    }

    public function test_edit_form_shows_existing_photos_with_a_remove_toggle(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Draft);
        $photo = Document::factory()->for($service)->create(['kind' => DocumentKind::Photo, 'original_name' => 'site.jpg', 'mime' => 'image/jpeg']);

        $this->actingAs($this->uploader)->get(route('services.edit', $service))
            ->assertOk()
            ->assertSee(route('documents.show', $photo), false)
            ->assertSee('name="remove_document_ids[]" value="'.$photo->id.'"', false);
    }
}
