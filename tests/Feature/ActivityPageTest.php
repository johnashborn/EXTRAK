<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class ActivityPageTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpReferenceData();
    }

    private function entry(?User $user, string $action, string $when = 'now'): ActivityLog
    {
        $entry = ActivityLog::create([
            'user_id' => $user?->id, 'action' => $action, 'subject_type' => 'App\Models\Service', 'subject_id' => 1,
            'changes' => ['code' => 'BAL-2026-001'],
        ]);
        $entry->forceFill(['created_at' => $when])->save();

        return $entry;
    }

    public function test_president_filters_log_by_action(): void
    {
        $president = User::factory()->president()->create();
        $this->entry($president, 'published');
        $this->entry($president, 'document_viewed');

        $page = $this->actingAs($president)->get('/activity?action=published')->assertOk();
        $page->assertSee('Published')->assertSee('Published with reference code BAL-2026-001.');
        $this->assertCount(1, $page->viewData('entries'));
    }

    public function test_rows_show_record_title_link_and_readable_details(): void
    {
        $president = User::factory()->president()->create();
        $service = $this->completeService($this->balilihan, ServiceState::Published, ['code' => 'BAL-2026-001']);
        $gone = $this->completeService($this->balilihan, ServiceState::Published, ['title' => 'Gone service', 'code' => 'BAL-2026-002']);
        $gone->delete();
        $this->entry($president, 'published')->update(['subject_id' => $service->id]);
        $this->entry($president, 'updated')->update(['subject_id' => $service->id, 'changes' => ['category_id' => ['from' => 1, 'to' => 2], 'barangay_ids' => ['from' => [1], 'to' => [2]]]]);
        $this->entry($president, 'deleted')->update(['subject_id' => $gone->id, 'changes' => ['reason' => 'Duplicate', 'code' => 'BAL-2026-002']]);

        $page = $this->actingAs($president)->get('/activity')->assertOk();

        $page->assertSee('href="'.route('services.show', $service).'"', false)
            ->assertSee('Mushroom growing for farmers')
            ->assertSee('Changed category and barangays.')
            ->assertSee('Deleted. Reason: Duplicate.')
            ->assertSee('Gone service')
            ->assertDontSee('code: ')
            ->assertDontSee('Service #');
        $this->assertStringNotContainsString(route('services.show', $gone), $page->getContent());
    }

    public function test_filters_by_user_and_date_range_and_newest_first(): void
    {
        $president = User::factory()->president()->create();
        $other = User::factory()->extensionDirector($this->balilihan)->create();
        $old = $this->entry($other, 'created', '2026-01-10 08:00:00');
        $mid = $this->entry($president, 'updated', '2026-02-10 08:00:00');
        $new = $this->entry($other, 'deleted', '2026-03-10 08:00:00');
        $this->actingAs($president);

        $this->assertSame([$new->id, $old->id], $this->get("/activity?user_id={$other->id}")->viewData('entries')->pluck('id')->all());
        $this->assertSame([$mid->id], $this->get('/activity?from=2026-02-01&to=2026-02-28')->viewData('entries')->pluck('id')->all());
        $this->get('/activity?from=2026-03-01&to=2026-02-01')->assertSessionHasErrors('to');
    }

    public function test_log_is_paginated(): void
    {
        $president = User::factory()->president()->create();
        foreach (range(1, 60) as $i) {
            $this->entry($president, 'created');
        }

        $entries = $this->actingAs($president)->get('/activity')->viewData('entries');
        $this->assertSame(60, $entries->total());
        $this->assertCount(50, $entries);
    }

    public function test_others_get_403(): void
    {
        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())->get('/activity')->assertForbidden();
        $this->actingAs(User::factory()->campusDirector($this->balilihan)->create())->get('/activity')->assertForbidden();
    }
}
