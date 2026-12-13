<?php

namespace Tests\Feature;

use App\Actions\Services\PublishService;
use App\Enums\ServiceState;
use App\Models\User;
use App\Notifications\RecordPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpReferenceData();
    }

    public function test_publish_notifies_president_and_campus_director_only(): void
    {
        $president = User::factory()->president()->create();
        $director = User::factory()->campusDirector($this->balilihan)->create();
        $otherDirector = User::factory()->campusDirector($this->calape)->create();
        $inactivePresident = User::factory()->president()->inactive()->create();
        $inactiveDirector = User::factory()->campusDirector($this->balilihan)->inactive()->create();
        $uploader = User::factory()->campusUploader($this->balilihan)->create();

        $service = $this->completeService($this->balilihan, ServiceState::Draft, ['department_id' => $this->baseDepartment()->id]);

        Notification::fake();
        app(PublishService::class)->handle($uploader, $service);

        Notification::assertSentTo([$president, $director], RecordPublished::class);
        Notification::assertNotSentTo([$otherDirector, $inactivePresident, $inactiveDirector, $uploader], RecordPublished::class);
    }

    public function test_publish_notification_text_and_link_show_in_the_header_center(): void
    {
        $president = User::factory()->president()->create();
        $uploader = User::factory()->campusUploader($this->balilihan)->create();
        $service = $this->completeService($this->balilihan, ServiceState::Draft, ['department_id' => $this->baseDepartment()->id]);

        app(PublishService::class)->handle($uploader, $service);
        $service->refresh();

        $this->actingAs($president)->get('/dashboard')
            ->assertSee("Balilihan Campus published Mushroom growing for farmers ({$service->code}).", false)
            ->assertSee(route('services.show', $service, false), false);
    }
}
