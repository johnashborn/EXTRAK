<?php

namespace Tests\Feature;

use App\Actions\Documents\AttachDocument;
use App\Enums\ServiceState;
use App\Models\Service;
use App\Models\User;
use App\Services\ServiceCodeAssigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

/** Two people in one record, and a publish that fails after the draft is safe. */
class EditConflictTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachDocument::DISK);
        $this->withoutVite();
        $this->setUpReferenceData();
        $this->director = User::factory()->extensionDirector($this->balilihan)->create();
    }

    private function edit(Service $service, array $overrides)
    {
        return $this->actingAs($this->director)->putJson(route('services.update', $service), $this->fullPayload($overrides + ['report_file' => null, 'report_copy_type' => null]));
    }

    public function test_saving_a_form_opened_before_someone_elses_change_is_refused(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $opened = $service->fresh()->version();
        $this->actingAs($this->director)->get(route('services.edit', $service))->assertOk()
            ->assertSee('name="version" value="'.$opened.'"', false);

        $this->edit($service, ['narrative' => 'Corrected by the first person.', 'version' => $opened])->assertOk();
        $this->edit($service, ['beneficiaries' => 99, 'version' => $opened, 'photos' => [$this->pngPhoto()]])
            ->assertUnprocessable()->assertJsonValidationErrors('version');

        $service->refresh();
        $this->assertSame('Corrected by the first person.', $service->narrative);
        $this->assertSame(40, (int) $service->beneficiaries);
        $this->assertCount(0, Storage::disk(AttachDocument::DISK)->allFiles());

        $this->edit($service, ['narrative' => 'Both.', 'beneficiaries' => 99, 'version' => $service->version()])->assertOk();
    }

    public function test_version_covers_lists_and_files(): void
    {
        $service = $this->completeService($this->balilihan);
        $before = $service->fresh()->version();

        $service->sectors()->detach();
        $this->assertNotSame($before, $service->fresh()->version());

        $now = $service->fresh()->version();
        $service->documents()->first()->forceFill(['original_name' => 'x'])->save();
        $this->assertSame($now, $service->fresh()->version());
        $service->documents()->delete();
        $this->assertNotSame($now, $service->fresh()->version());
    }

    public function test_failed_publish_leaves_the_person_on_the_saved_draft_not_on_an_error(): void
    {
        $this->mock(ServiceCodeAssigner::class)->shouldReceive('lockCampus')->andThrow(new RuntimeException('database busy'));

        $response = $this->actingAs($this->director)->postJson(route('services.store'), $this->fullPayload())->assertOk();

        $draft = Service::withoutGlobalScopes()->sole();
        $this->assertSame(ServiceState::Draft, $draft->state);
        $this->assertSame(route('services.show', $draft), $response->json('data.redirect'));
        $this->get(route('services.show', $draft))->assertOk()->assertSee('saved as a draft, but it could not be published');
    }

    public function test_a_failed_notification_does_not_fail_the_publish(): void
    {
        Notification::shouldReceive('send')->andThrow(new RuntimeException('no table'));

        $this->actingAs($this->director)->postJson(route('services.store'), $this->fullPayload())->assertOk();

        $this->assertSame(ServiceState::Published, Service::withoutGlobalScopes()->sole()->state);
    }

    public function test_record_page_says_what_an_incomplete_draft_still_needs(): void
    {
        $draft = $this->completeService($this->balilihan, ServiceState::Draft, ['narrative' => null]);
        $page = route('services.show', $draft);

        $this->actingAs($this->director)->from($page)->post(route('services.publish', $draft))->assertRedirect($page);
        $this->get($page)->assertSee('The narrative field is required.')->assertSee('Edit the record');
    }

    public function test_draft_with_a_future_end_date_is_not_published(): void
    {
        $draft = $this->completeService($this->balilihan, ServiceState::Draft, ['end_date' => now()->addYear()->toDateString()]);

        $this->actingAs($this->director)->postJson(route('services.publish', $draft))->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $typo = $this->completeService($this->balilihan, ServiceState::Draft, ['start_date' => '0206-03-02']);
        $this->postJson(route('services.publish', $typo))->assertUnprocessable()->assertJsonValidationErrors(['start_date' => 'Check the year of the start date.']);
    }

    public function test_dates_must_be_past_and_believable(): void
    {
        $save = fn (array $dates) => $this->actingAs($this->director)->postJson(route('services.store'), $this->fullPayload($dates));

        $save(['start_date' => '2026-03-02', 'end_date' => '2062-03-04'])->assertJsonValidationErrors(['end_date' => 'The service must have ended already.']);
        $save(['start_date' => '0206-03-02', 'end_date' => '2026-03-04'])->assertJsonValidationErrors('start_date');
        $save(['intent' => 'draft', 'end_date' => null, 'start_date' => now()->addMonth()->toDateString()])->assertJsonValidationErrors('start_date');
        $save(['start_date' => now()->toDateString(), 'end_date' => now()->toDateString()])->assertOk();
    }

    public function test_old_notification_takes_the_president_to_the_deleted_record(): void
    {
        $service = $this->completeService($this->balilihan, ServiceState::Published);
        $service->delete();

        $this->actingAs(User::factory()->president()->create())->get(route('services.show', $service))
            ->assertRedirect(route('deleted_services.show', $service));
        $this->actingAs($this->director)->get(route('services.show', $service))->assertNotFound();
    }

    public function test_form_can_keep_the_session_alive(): void
    {
        $this->get(route('keep_alive'))->assertRedirect('/login');
        $this->actingAs($this->director)->get(route('keep_alive'))->assertNoContent();
    }

    public function test_pages_cannot_be_framed_by_other_sites(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    private function pngPhoto()
    {
        return UploadedFile::fake()->image('a.png', 20, 20);
    }
}
