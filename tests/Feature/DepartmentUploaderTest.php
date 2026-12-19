<?php

namespace Tests\Feature;

use App\Actions\Services\PublishService;
use App\Enums\Role;
use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Service;
use App\Models\User;
use App\Notifications\RecordPublished;
use App\Services\ActivityPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

/**
 * Each department has its own uploader (spec 2.2, 6.2): a Department Uploader works only on their own department;
 * the Extension Director works on every department of the campus.
 */
class DepartmentUploaderTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private Department $ccis;

    private Department $ctas;

    private User $ccisUploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutVite();
        $this->setUpReferenceData();

        $this->ccis = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'CCIS', 'name' => 'College of Computing and Information Sciences']);
        $this->ctas = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'CTAS', 'name' => 'College of Technology and Allied Sciences']);
        $this->ccisUploader = User::factory()->departmentUploader($this->ccis)->create();
    }

    private function recordOf(Department $department, ServiceState $state = ServiceState::Draft, array $overrides = []): Service
    {
        return $this->completeService($this->balilihan, $state, ['department_id' => $department->id] + $overrides);
    }

    public function test_department_uploader_adds_records_only_to_their_department(): void
    {
        $this->actingAs($this->ccisUploader)->get(route('services.create'))
            ->assertOk()
            ->assertSee('CCIS · College of Computing and Information Sciences')
            ->assertDontSee('<select id="department_id"', false);

        // A tampered department is refused with the plain message, and nothing is saved.
        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $this->ctas->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['department_id' => 'You can only add records for your own department.']);
        $this->assertSame(0, Service::withoutGlobalScopes()->count());

        // Leaving it out, or sending their own, both save the account's department; the campus is theirs too.
        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'publish', 'department_id' => null]))->assertOk();
        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $this->ccis->id]))->assertOk();

        $services = Service::withoutGlobalScopes()->get();
        $this->assertCount(2, $services);
        $this->assertSame([$this->ccis->id], $services->pluck('department_id')->unique()->all());
        $this->assertSame([$this->balilihan->id], $services->pluck('campus_id')->unique()->all());
    }

    public function test_department_uploader_can_publish_a_new_record_from_the_add_form(): void
    {
        $this->actingAs($this->ccisUploader)->get(route('services.create'))->assertOk()->assertSee('Publish record');

        foreach ([null, $this->ccis->id] as $sent) {
            $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'publish', 'department_id' => $sent]))->assertOk();
        }

        $services = Service::withoutGlobalScopes()->get();
        $this->assertCount(2, $services);
        $this->assertSame([ServiceState::Published], $services->pluck('state')->unique()->all());
        $this->assertSame([$this->ccis->id], $services->pluck('department_id')->unique()->all());
    }

    public function test_an_array_department_id_is_a_validation_error_not_a_server_error(): void
    {
        $this->actingAs($this->ccisUploader)
            ->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => [$this->ctas->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
    }

    public function test_invite_form_starts_with_the_role_it_shows_selected(): void
    {
        $this->actingAs(User::factory()->president()->create());

        $html = $this->get('/users/create')->assertOk()->getContent();

        // The first offered role is the one the browser shows selected, and Alpine starts with the same value.
        $this->assertStringContainsString("userForm('', 'department_uploader')", html_entity_decode($html));
        $this->assertMatchesRegularExpression('/<select id="role"[^>]*>\s*<option value="department_uploader"/', $html);

        $this->withSession(['_old_input' => ['role' => 'campus_director']])->get('/users/create')
            ->assertSee("'campus_director')", false);
    }

    public function test_department_uploader_cannot_edit_publish_or_discard_another_departments_record(): void
    {
        $draft = $this->recordOf($this->ctas);
        $published = $this->recordOf($this->ctas, ServiceState::Published, ['code' => 'BAL-2026-001']);
        $report = ['report_file' => null, 'report_copy_type' => null];

        $this->actingAs($this->ccisUploader);

        // Another department's draft is not even visible.
        $this->get(route('services.show', $draft))->assertNotFound();
        $this->putJson(route('services.update', $draft), $this->fullPayload(['intent' => 'draft'] + $report))->assertNotFound();
        $this->postJson(route('services.publish', $draft))->assertNotFound();
        $this->deleteJson(route('services.discard', $draft))->assertNotFound();

        // Another department's published record can be read, never changed.
        $this->get(route('services.show', $published))->assertOk();
        $this->putJson(route('services.update', $published), $this->fullPayload(['intent' => 'publish', 'title' => 'Renamed'] + $report))->assertForbidden();

        // Their own department is allowed.
        $own = $this->recordOf($this->ccis);
        $this->putJson(route('services.update', $own), $this->fullPayload(['intent' => 'draft', 'title' => 'Renamed', 'department_id' => $this->ccis->id] + $report))->assertOk();
        $this->postJson(route('services.publish', $own))->assertOk();
        $this->assertSame(ServiceState::Published, $own->fresh()->state);
        $this->assertSame('Mushroom growing for farmers', $draft->fresh()->title);
    }

    public function test_department_uploader_sees_only_their_departments_drafts(): void
    {
        $mine = $this->recordOf($this->ccis, ServiceState::Draft, ['title' => 'CCIS own draft']);
        $theirs = $this->recordOf($this->ctas, ServiceState::Draft, ['title' => 'CTAS other draft']);
        $published = $this->recordOf($this->ctas, ServiceState::Published, ['title' => 'CTAS published work', 'code' => 'BAL-2026-001']);

        foreach ([$mine, $theirs, $published] as $service) {
            Storage::disk('local')->put($service->documents()->first()->path, '%PDF-1.4');
        }

        $this->actingAs($this->ccisUploader);

        // Repository: drafts are not listed there; the scope is what hides them from queries.
        $this->assertTrue(Service::whereKey($mine->id)->exists());
        $this->assertFalse(Service::whereKey($theirs->id)->exists());
        $this->assertTrue(Service::whereKey($published->id)->exists());
        $this->get(route('services.index'))->assertOk()->assertSee('CTAS published work')->assertDontSee('CTAS other draft');

        // Dashboard: "Your drafts" lists only their department's.
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Your drafts')->assertSee('CCIS own draft')->assertDontSee('CTAS other draft');

        // Record page and its files.
        $this->get(route('services.show', $mine))->assertOk();
        $this->get(route('services.show', $theirs))->assertNotFound();
        $this->get(route('documents.show', $mine->documents()->first()))->assertOk();
        $this->get(route('documents.show', $theirs->documents()->first()))->assertForbidden();
        $this->get(route('documents.show', $published->documents()->first()))->assertOk();
    }

    public function test_extension_director_works_on_every_department_of_their_campus(): void
    {
        $director = User::factory()->extensionDirector($this->balilihan)->create();
        $ccisDraft = $this->recordOf($this->ccis, ServiceState::Draft, ['title' => 'CCIS draft']);
        $ctasDraft = $this->recordOf($this->ctas, ServiceState::Draft, ['title' => 'CTAS draft']);

        $this->actingAs($director)->get(route('dashboard'))->assertOk()->assertSee('CCIS draft')->assertSee('CTAS draft');
        $this->get(route('services.create'))->assertOk()->assertSee('<select id="department_id"', false);

        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $this->ctas->id]))->assertOk();
        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft', 'department_id' => $this->ccis->id]))->assertOk();

        $this->putJson(route('services.update', $ctasDraft), $this->fullPayload(['intent' => 'draft', 'title' => 'Renamed', 'department_id' => $this->ctas->id, 'report_file' => null, 'report_copy_type' => null]))->assertOk();
        $this->postJson(route('services.publish', $ccisDraft))->assertOk();
        $this->deleteJson(route('services.discard', $ctasDraft->fresh()))->assertOk();
    }

    public function test_publish_notifies_the_campus_extension_director(): void
    {
        $president = User::factory()->president()->create();
        $campusDirector = User::factory()->campusDirector($this->balilihan)->create();
        $extension = User::factory()->extensionDirector($this->balilihan)->create();
        $otherCampus = User::factory()->extensionDirector($this->calape)->create();
        $inactive = User::factory()->extensionDirector($this->balilihan)->inactive()->create();

        $service = $this->recordOf($this->ccis);

        Notification::fake();
        app(PublishService::class)->handle($this->ccisUploader, $service);

        Notification::assertSentTo([$president, $campusDirector, $extension], RecordPublished::class);
        Notification::assertNotSentTo([$otherCampus, $inactive, $this->ccisUploader], RecordPublished::class);
    }

    public function test_invite_requires_a_department_of_the_chosen_campus_for_department_uploaders_only(): void
    {
        $this->actingAs(User::factory()->president()->create());
        $calapeDepartment = Department::create(['campus_id' => $this->calape->id, 'code' => 'CF', 'name' => 'College of Fisheries']);
        $hidden = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'OLD', 'name' => 'Old college', 'is_hidden' => true]);
        $base = ['name' => 'Dee Uploader', 'email' => 'dee@example.com', 'role' => 'department_uploader', 'campus_id' => $this->balilihan->id];

        $message = 'Choose a department of this campus.';
        $this->post('/users', $base)->assertSessionHasErrors(['department_id' => $message]);
        $this->post('/users', $base + ['department_id' => $calapeDepartment->id])->assertSessionHasErrors(['department_id' => $message]);
        $this->post('/users', $base + ['department_id' => $hidden->id])->assertSessionHasErrors(['department_id' => $message]);
        $this->post('/users', $base + ['department_id' => 999999])->assertSessionHasErrors(['department_id' => $message]);

        // Other roles must not send one.
        foreach (['extension_director', 'campus_director'] as $role) {
            $this->post('/users', ['role' => $role, 'email' => "$role@example.com", 'department_id' => $this->ccis->id] + $base)
                ->assertSessionHasErrors('department_id');
            $this->post('/users', ['role' => $role, 'email' => "$role@example.com"] + $base)->assertSessionHasNoErrors();
        }

        $this->post('/users', $base + ['department_id' => $this->ccis->id])->assertSessionHasNoErrors();
        $invited = User::where('email', 'dee@example.com')->firstOrFail();
        $this->assertSame(Role::DepartmentUploader, $invited->role);
        $this->assertSame($this->ccis->id, $invited->department_id);
        $this->assertNull(User::where('email', 'extension_director@example.com')->value('department_id'));

        // Changing the department is logged through user_updated; so is leaving the role.
        $this->put("/users/{$invited->id}", ['name' => 'Dee Uploader', 'role' => 'department_uploader', 'campus_id' => $this->balilihan->id, 'department_id' => $this->ctas->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->ctas->id, $invited->fresh()->department_id);
        $this->assertSame(['department_id' => ['from' => $this->ccis->id, 'to' => $this->ctas->id]], ActivityLog::where('action', 'user_updated')->latest('id')->first()->changes);

        // The list reads "Balilihan · CTAS" (and "Balilihan · CCIS" for the setUp uploader).
        $this->get('/users')->assertOk()->assertSee('Balilihan · CTAS', false)->assertSee('Balilihan · CCIS', false);

        $this->put("/users/{$invited->id}", ['name' => 'Dee Uploader', 'role' => 'extension_director', 'campus_id' => $this->balilihan->id])
            ->assertSessionHasNoErrors();
        $this->assertNull($invited->fresh()->department_id);

    }

    public function test_users_form_offers_the_new_roles_and_a_department_per_campus(): void
    {
        $this->actingAs(User::factory()->president()->create());

        $this->get('/users/create')->assertOk()
            ->assertSeeInOrder(['Department Uploader', 'Extension Director', 'Campus Director'])
            ->assertDontSee('University President</option>', false)
            ->assertSee('optgroup label="Balilihan Campus"', false)
            ->assertSee('CCIS · College of Computing and Information Sciences');
        $this->get("/users/{$this->ccisUploader->id}/edit")->assertOk()
            ->assertSee('<option value="'.$this->ccis->id.'" selected>', false);
    }

    public function test_department_uploader_without_a_valid_department_cannot_add_records(): void
    {
        $calapeDepartment = Department::create(['campus_id' => $this->calape->id, 'code' => 'CF', 'name' => 'College of Fisheries']);
        $hidden = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'OLD', 'name' => 'Old college', 'is_hidden' => true]);
        $note = 'Your account has no department yet. Ask the University President to set it.';
        $draft = $this->recordOf($this->ccis);
        $report = ['report_file' => null, 'report_copy_type' => null];

        $without = User::factory()->departmentUploader($this->ccis)->create(['department_id' => null]);
        $wrongCampus = User::factory()->departmentUploader($this->ccis)->create(['department_id' => $calapeDepartment->id]);

        foreach ([$without, $wrongCampus] as $user) {
            $this->actingAs($user);
            $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft']))->assertForbidden();
            $this->putJson(route('services.update', $draft), $this->fullPayload(['intent' => 'draft'] + $report))->assertNotFound();
            $this->postJson(route('services.publish', $draft))->assertNotFound();
            $this->deleteJson(route('services.discard', $draft))->assertNotFound();
            $this->get(route('services.create'))->assertForbidden();
            $this->get(route('dashboard'))->assertOk()->assertSee($note)->assertDontSee('Add completed service');
        }

        // A hidden department keeps its uploader's existing records, but takes no new ones.
        $hiddenUploader = User::factory()->departmentUploader($hidden)->create();
        $existing = $this->recordOf($hidden);
        $this->actingAs($hiddenUploader);
        $this->postJson(route('services.store'), $this->fullPayload(['intent' => 'draft']))->assertForbidden();
        $this->putJson(route('services.update', $existing), $this->fullPayload(['intent' => 'draft', 'department_id' => $hidden->id] + $report))->assertOk();
        $this->postJson(route('services.publish', $existing))->assertOk();
    }

    public function test_viewing_box_and_activity_wording(): void
    {
        $this->actingAs($this->ccisUploader)->get(route('dashboard'))
            ->assertSee('<span class="sidebar-scope">Balilihan Campus · CCIS</span>', false);
        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())->get(route('dashboard'))
            ->assertSee('<span class="sidebar-scope">Balilihan Campus</span>', false);

        // Old log rows still say campus_uploader; they read as Extension Director.
        $president = User::factory()->president()->create();
        $legacy = ActivityLog::create([
            'user_id' => $president->id, 'action' => 'user_invited', 'subject_type' => User::class, 'subject_id' => $this->ccisUploader->id,
            'changes' => ['email' => 'x@example.com', 'role' => 'campus_uploader', 'campus_id' => 1],
        ]);
        $current = ActivityLog::create([
            'user_id' => $president->id, 'action' => 'user_invited', 'subject_type' => User::class, 'subject_id' => $this->ccisUploader->id,
            'changes' => ['email' => 'y@example.com', 'role' => 'department_uploader', 'campus_id' => 1],
        ]);

        $presented = app(ActivityPresenter::class)->present(ActivityLog::whereKey([$legacy->id, $current->id])->get(), $president);

        $this->assertSame('Invited as Extension Director.', $presented[$legacy->id]['details']);
        $this->assertSame('Invited as Department Uploader.', $presented[$current->id]['details']);
    }
}
