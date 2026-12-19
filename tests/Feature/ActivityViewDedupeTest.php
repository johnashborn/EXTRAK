<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class ActivityViewDedupeTest extends TestCase
{
    use RefreshDatabase;
    use ServiceFixtures;

    private function document(): Document
    {
        Storage::fake('local');
        $campus = Campus::create(['name' => 'Balilihan', 'municipality' => 'Balilihan']);
        $service = Service::factory()->for($campus)->create(['state' => ServiceState::Published]);
        $document = Document::factory()->for($service)->create(['path' => "documents/{$service->id}/a.pdf"]);
        Storage::disk('local')->put($document->path, '%PDF-1.4');

        return $document;
    }

    private function logCount(string $action): int
    {
        return ActivityLog::where('action', $action)->count();
    }

    public function test_two_quick_views_make_one_row(): void
    {
        $document = $this->document();
        $user = User::factory()->president()->create();

        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();
        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();

        $this->assertSame(1, $this->logCount('document_viewed'));
    }

    public function test_a_view_after_the_window_is_logged_again(): void
    {
        $document = $this->document();
        $user = User::factory()->president()->create();

        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();
        $this->travel(config('extrack.activity.view_repeat_minutes') + 1)->minutes();
        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();

        $this->assertSame(2, $this->logCount('document_viewed'));
    }

    public function test_another_user_s_view_is_logged_separately(): void
    {
        $document = $this->document();

        $this->actingAs(User::factory()->president()->create())->get(route('documents.show', $document))->assertOk();
        $this->actingAs(User::factory()->president()->create())->get(route('documents.show', $document))->assertOk();

        $this->assertSame(2, $this->logCount('document_viewed'));
    }

    public function test_downloads_are_never_deduplicated(): void
    {
        $document = $this->document();
        $user = User::factory()->president()->create();

        $this->actingAs($user)->get(route('documents.download', $document))->assertOk();
        $this->actingAs($user)->get(route('documents.download', $document))->assertOk();

        $this->assertSame(2, $this->logCount('document_downloaded'));
    }

    public function test_the_app_runs_on_philippine_time(): void
    {
        $this->assertSame('Asia/Manila', config('app.timezone'));
        $this->assertSame('Asia/Manila', now()->timezoneName);
    }

    public function test_a_deleted_reason_ending_in_a_full_stop_gets_no_second_one(): void
    {
        $this->withoutVite();
        $this->setUpReferenceData();
        $president = User::factory()->president()->create();
        foreach (['Entered by mistake.' => 'a', 'Entered by mistake' => 'b', 'Is this right?' => 'c'] as $reason => $unused) {
            ActivityLog::create([
                'user_id' => $president->id, 'action' => 'deleted', 'subject_type' => 'App\Models\Service', 'subject_id' => 1,
                'changes' => ['reason' => $reason],
            ]);
        }

        $html = $this->actingAs($president)->get('/activity')->assertOk()->getContent();

        $this->assertStringContainsString('Reason: Entered by mistake.', $html);
        $this->assertStringContainsString('Reason: Is this right?', $html);
        $this->assertStringNotContainsString('mistake..', $html);
        $this->assertStringNotContainsString('right?.', $html);
    }
}
