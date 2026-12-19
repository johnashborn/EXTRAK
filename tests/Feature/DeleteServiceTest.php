<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_president_deletes_published_with_reason(): void
    {
        $campus = Campus::create(['name' => 'Main', 'municipality' => 'Main']);
        $service = Service::factory()->published()->for($campus)->create(['title' => 'Going away']);
        $president = User::factory()->president()->create();
        $url = route('services.delete', $service);
        $reason = 'Entered by mistake, duplicate of another record';

        $this->actingAs($president)->deleteJson($url, ['reason' => 'short'])->assertStatus(422);
        $this->actingAs($president)->deleteJson($url)->assertStatus(422);

        $this->actingAs(User::factory()->extensionDirector($campus)->create())
            ->delete($url, ['reason' => $reason])->assertForbidden();
        $this->assertNotSoftDeleted($service);

        $this->actingAs($president)->delete($url, ['reason' => $reason])
            ->assertRedirect(route('services.index'))
            ->assertSessionHas('status');

        $this->assertSoftDeleted($service);
        $this->assertSame($president->id, Service::withTrashed()->find($service->id)->deleted_by);
        $this->assertSame($reason, Service::withTrashed()->find($service->id)->delete_reason);
        $this->get(route('services.index'))->assertDontSee('Going away');
        $this->get(route('services.show', $service))->assertRedirect(route('deleted_services.show', $service));

        $log = ActivityLog::where('action', 'deleted')->where('subject_id', $service->id)->firstOrFail();
        $this->assertSame($reason, $log->changes['reason']);
    }

    public function test_drafts_cannot_be_deleted_through_the_published_route(): void
    {
        $campus = Campus::create(['name' => 'Main', 'municipality' => 'Main']);
        $draft = Service::factory()->for($campus)->create();

        $this->actingAs(User::factory()->president()->create())
            ->delete(route('services.delete', $draft), ['reason' => 'Trying to remove a draft'])
            ->assertNotFound();
    }
}
