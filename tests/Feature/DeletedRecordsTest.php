<?php

namespace Tests\Feature;

use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class DeletedRecordsTest extends TestCase
{
    use RefreshDatabase, ServiceFixtures;

    private User $president;

    private Service $gone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReferenceData();
        Storage::fake('local');

        $this->president = User::factory()->president()->create(['name' => 'Pat President']);
        $this->gone = $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Entered twice']);
        $this->actingAs($this->president)
            ->delete(route('services.delete', $this->gone), ['reason' => 'Duplicate of another record']);
    }

    private function document(): Document
    {
        Storage::disk('local')->put('documents/x/photo.png', 'bytes');

        return $this->gone->documents()->create([
            'kind' => DocumentKind::Photo, 'copy_type' => 'soft', 'original_name' => 'photo.png',
            'path' => 'documents/x/photo.png', 'mime' => 'image/png', 'size' => 5, 'uploaded_by' => $this->president->id,
        ]);
    }

    public function test_president_sees_deleted_records_with_who_and_why(): void
    {
        $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Still here']);

        $this->actingAs($this->president)->get(route('deleted_services.index'))
            ->assertOk()
            ->assertSee('Entered twice')
            ->assertSee('Pat President')
            ->assertSee('Duplicate of another record')
            ->assertDontSee('Still here');
    }

    public function test_deleted_records_show_ten_a_page(): void
    {
        Service::factory()->published()->for($this->balilihan)->count(10)->create(['deleted_at' => now()->subDay()]);

        $response = $this->actingAs($this->president)->get(route('deleted_services.index'))
            ->assertOk()->assertSee('Entered twice')->assertSee('Showing 1 to 10 of 11');
        $this->assertCount(10, $response->viewData('services'));
        $this->assertCount(1, $this->get(route('deleted_services.index', ['page' => 2]))->viewData('services'));
    }

    public function test_president_opens_a_deleted_record_read_only(): void
    {
        $this->actingAs($this->president)->get(route('deleted_services.show', $this->gone))
            ->assertOk()
            ->assertSee('Entered twice')
            ->assertSee('Duplicate of another record')
            ->assertDontSee('delete-dialog')
            ->assertDontSee(route('exports.service', $this->gone), false);

        // The normal address, the report and the repository still treat it as gone.
        $this->get(route('services.show', $this->gone))->assertRedirect(route('deleted_services.show', $this->gone));
        $this->get(route('exports.service', $this->gone))->assertNotFound();
        $this->get(route('services.index'))->assertDontSee('Entered twice');
    }

    public function test_president_opens_the_files_of_a_deleted_record(): void
    {
        $this->actingAs($this->president)->get(route('documents.show', $this->document()))->assertOk();
    }

    public function test_nobody_else_sees_deleted_records_or_their_files(): void
    {
        $document = $this->document();

        foreach (['extensionDirector', 'campusDirector'] as $role) {
            $user = User::factory()->{$role}($this->balilihan)->create();

            $this->actingAs($user)->get(route('deleted_services.index'))->assertForbidden();
            $this->actingAs($user)->get(route('deleted_services.show', $this->gone))->assertForbidden();
            $this->actingAs($user)->get(route('documents.show', $document))->assertForbidden();
            $this->actingAs($user)->get(route('dashboard'))->assertDontSee('Deleted records');
        }
    }

    public function test_a_record_that_is_not_deleted_has_no_page_there(): void
    {
        $live = $this->completeService($this->balilihan, ServiceState::Published);

        $this->actingAs($this->president)->get(route('deleted_services.show', $live))->assertNotFound();
    }

    public function test_the_activity_log_links_to_the_deleted_record(): void
    {
        $this->actingAs($this->president)->get(route('activity.index'))
            ->assertOk()->assertSee(route('deleted_services.show', $this->gone), false);
    }
}
