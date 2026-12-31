<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class CampusTargetsTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private SchoolYear $year;

    private Campus $balilihan;

    private Campus $bilar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-26 09:00:00');
        $this->president = User::factory()->president()->create();
        $this->year = SchoolYear::factory()->create(['starts_on' => '2026-08-11']);
        $this->balilihan = Campus::factory()->create(['name' => 'Balilihan']);
        $this->bilar = Campus::factory()->create(['name' => 'Bilar']);
    }

    private function save(mixed $university, array $shares)
    {
        return $this->actingAs($this->president)
            ->put(route('targets.update', $this->year), ['university' => $university, 'shares' => $shares]);
    }

    private function target(?Campus $campus): ?Target
    {
        return Target::where('school_year_id', $this->year->id)->where('campus_id', $campus?->id)->whereNull('department_id')->first();
    }

    private function page()
    {
        return $this->actingAs($this->president)->get(route('targets.index', ['school_year' => $this->year->id]))->assertOk();
    }

    /** The summary's "Unassigned" figure as the server renders it. */
    private function unassigned(int $number): string
    {
        return '<dd data-figure="unassigned" x-text="Math.max(unassigned, 0)">'.$number.'</dd>';
    }

    public function test_the_save_bar_starts_clean(): void
    {
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 50]);

        $this->page()
            ->assertSee('data-dirty="false"', false)
            ->assertDontSee('data-dirty="true"', false)
            ->assertSeeInOrder(['Unsaved changes', 'Discard changes', 'Save targets'])
            // Where the CSS cannot hide the bar, these still follow the form's state.
            ->assertSee('<p class="unsaved-note" x-show="dirty" x-cloak>Unsaved changes</p>', false)
            ->assertSee('x-on:click="discard()" x-show="dirty" x-cloak>Discard changes</button>', false)
            ->assertDontSee('Not saved yet');
    }

    public function test_the_save_bar_is_only_hidden_once_the_script_has_started(): void
    {
        $this->page()
            ->assertSee('x-init="$el.setAttribute(\'data-ready\', \'\')"', false)
            ->assertDontSee('data-ready=', false);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.save-bar[data-ready][data-dirty="false"] { display: none; }', $css);
        // Before the script starts the bar waits unseen, so it does not flash; if it never starts, the bar comes back.
        $this->assertMatchesRegularExpression('~@media \(scripting: enabled\) \{\s*\.save-bar\[data-dirty="false"\]:not\(\[data-ready\]\) \{ visibility: hidden; animation: save-bar-fallback 0s linear 3s forwards; \}~', $css);
        $this->assertStringContainsString('@keyframes save-bar-fallback { to { visibility: visible; } }', $css);
    }

    public function test_president_sets_university_and_campus_targets(): void
    {
        $this->save('120', [$this->balilihan->id => '70', $this->bilar->id => '50'])
            ->assertRedirect(route('targets.index', ['school_year' => $this->year->id]).'#targets-form')
            ->assertSessionHasNoErrors();

        $this->assertSame(3, Target::count());
        foreach ([[null, 120], [$this->balilihan, 70], [$this->bilar, 50]] as [$campus, $number]) {
            $this->assertSame($number, $this->target($campus)->services_target);
            $this->assertSame($this->president->id, (int) $this->target($campus)->set_by);
        }

        $this->page()
            ->assertSee('action="'.route('targets.update', $this->year).'"', false)
            ->assertSeeInOrder(['Balilihan', 'value="70"', 'Bilar', 'value="50"'], false)
            ->assertSee($this->unassigned(0), false)
            ->assertSee('data-mismatch hidden', false);
    }

    public function test_a_mismatch_is_saved_with_a_warning(): void
    {
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 49])->assertSessionHasNoErrors();

        $this->assertSame(49, $this->target($this->bilar)->services_target);
        $this->page()
            ->assertSee($this->unassigned(1), false)
            ->assertSee('The campus shares add up to 119, 1 less than the university target.')
            ->assertDontSee('data-mismatch hidden', false);

        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 53])->assertSessionHasNoErrors();

        $this->page()
            ->assertSee($this->unassigned(0), false)
            ->assertSee('The campus shares add up to 123, 3 more than the university target.');
    }

    public function test_a_year_without_targets_shows_no_warning(): void
    {
        $this->page()->assertSee($this->unassigned(0), false)->assertSee('data-mismatch hidden', false);
    }

    public function test_the_page_says_when_and_by_whom_the_targets_were_saved(): void
    {
        $this->president->update(['name' => 'Mr. Anthony M. Penaso']);
        $this->page()->assertSee('id="targets-form"', false)->assertDontSee('Saved today')->assertDontSee('Saved 2');

        $this->travelTo('2026-12-26 21:38:00');
        $response = $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 50]);
        $this->assertStringEndsWith('#targets-form', $response->headers->get('Location'));
        $this->page()->assertSee('Saved today at 9:38 PM by Mr. Anthony M. Penaso');

        // The newest of the rows counts, and a later day is written out.
        $this->travelTo('2026-12-27 08:05:00');
        $this->save(120, [$this->balilihan->id => 71, $this->bilar->id => 50]);
        $this->travelTo('2026-12-28 09:00:00');
        $this->page()->assertSee('Saved 27 Dec 2026, 8:05 AM by Mr. Anthony M. Penaso');

        // A department's target is the campus's own saving, not the President's.
        $department = Department::factory()->for($this->bilar)->create();
        Target::create(['school_year_id' => $this->year->id, 'campus_id' => $this->bilar->id, 'department_id' => $department->id, 'services_target' => 9]);
        $this->page()->assertSee('Saved 27 Dec 2026, 8:05 AM');

        Target::query()->toBase()->update(['set_by' => null]);
        $this->page()->assertSee('Saved 27 Dec 2026, 8:05 AM')->assertDontSee('8:05 AM by');
    }

    public function test_a_save_that_only_removes_a_share_still_counts_as_saved(): void
    {
        $director = User::factory()->campusDirector($this->balilihan)->create();
        $successor = User::factory()->president()->create(['name' => 'Ana Cruz']);

        $this->travelTo('2026-12-26 09:00:00');
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 50]);
        DatabaseNotification::query()->delete();

        // Saving the same numbers again writes nothing.
        $this->travelTo('2026-12-26 10:00:00');
        $this->actingAs($successor)->put(route('targets.update', $this->year), [
            'university' => 120, 'shares' => [$this->balilihan->id => 70, $this->bilar->id => 50],
        ]);
        $this->assertSame('09:00', $this->target(null)->updated_at->format('H:i'));
        $this->assertSame($this->president->id, (int) $this->target(null)->set_by);
        $this->page()->assertSee('Saved today at 9:00 AM');

        $this->travelTo('2026-12-26 11:00:00');
        $this->actingAs($successor)->put(route('targets.update', $this->year), [
            'university' => 120, 'shares' => [$this->balilihan->id => 70, $this->bilar->id => ''],
        ]);
        $this->assertSame($successor->id, (int) $this->target(null)->set_by);
        $this->page()->assertSee('Saved today at 11:00 AM by Ana Cruz');

        // Only the removed share is a change: no log for the university, no word to the other campus.
        $this->assertSame(4, ActivityLog::where('action', 'target_set')->count());
        $this->assertSame(0, $director->notifications()->count());
    }

    public function test_blank_share_removes_that_campus_target(): void
    {
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 50]);
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => ''])->assertSessionHasNoErrors();

        $this->assertNull($this->target($this->bilar));
        $this->assertSame(2, Target::count());

        $removed = ActivityLog::where('action', 'target_set')->latest('id')->first();
        $this->assertSame(SchoolYear::class, $removed->subject_type);
        $this->assertSame(
            ['school_year' => "SY 2026\u{2013}2027", 'campus' => 'Bilar', 'from' => 50, 'to' => null],
            $removed->getAttribute('changes'),
        );
    }

    public function test_a_campus_left_out_of_the_request_keeps_its_target_and_department_targets_are_untouched(): void
    {
        $department = Department::factory()->for($this->bilar)->create();
        Target::create(['school_year_id' => $this->year->id, 'campus_id' => $this->bilar->id, 'department_id' => $department->id, 'services_target' => 9]);
        $this->save(120, [$this->balilihan->id => 70, $this->bilar->id => 50]);
        $this->save(120, [$this->balilihan->id => 60])->assertSessionHasNoErrors();

        $this->assertSame(50, $this->target($this->bilar)->services_target);
        $this->assertSame(60, $this->target($this->balilihan)->services_target);
        $this->assertSame(9, Target::where('department_id', $department->id)->sole()->services_target);
    }

    public function test_changes_are_logged_and_only_changed_campuses_notified(): void
    {
        $director = User::factory()->campusDirector($this->balilihan)->create();
        $extension = User::factory()->extensionDirector($this->balilihan)->create();
        $inactive = User::factory()->extensionDirector($this->balilihan)->inactive()->create();
        $other = User::factory()->extensionDirector($this->bilar)->create();

        $this->save(120, [$this->balilihan->id => 15, $this->bilar->id => 50]);
        $this->assertSame(3, ActivityLog::where('action', 'target_set')->count());
        DatabaseNotification::query()->delete();

        $this->save(120, [$this->balilihan->id => 17, $this->bilar->id => 50]);

        $this->assertSame(4, ActivityLog::where('action', 'target_set')->count());
        $logged = ActivityLog::where('action', 'target_set')->latest('id')->first();
        $this->assertSame(Target::class, $logged->subject_type);
        $this->assertSame($this->target($this->balilihan)->id, (int) $logged->subject_id);
        $this->assertSame($this->president->id, (int) $logged->user_id);
        $this->assertSame(
            ['school_year' => "SY 2026\u{2013}2027", 'campus' => 'Balilihan', 'from' => 15, 'to' => 17],
            $logged->getAttribute('changes'),
        );

        $this->assertSame(1, $director->notifications()->count());
        $this->assertSame(1, $extension->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertSame(0, $this->president->notifications()->count());
        $this->assertSame([
            'message' => "Your campus's target for SY 2026\u{2013}2027 is now 17 services.",
            'url' => '/campuses/'.$this->balilihan->id.'?school_year='.$this->year->id,
        ], $director->notifications()->first()->data);

        DatabaseNotification::query()->delete();
        $this->save(120, [$this->balilihan->id => '', $this->bilar->id => 50]);
        $this->assertSame(
            "Your campus for SY 2026\u{2013}2027 no longer has a target.",
            $director->notifications()->first()->data['message'],
        );

        $this->actingAs($this->president)->get(route('activity.index'))->assertOk()
            ->assertSee("Set the university target for SY 2026\u{2013}2027 to 120 services.")
            ->assertSee("Set Balilihan's target for SY 2026\u{2013}2027 to 15 services.")
            ->assertSee("Set Balilihan's target for SY 2026\u{2013}2027 to 17 services (was 15).")
            ->assertSee("Removed Balilihan's target for SY 2026\u{2013}2027 (was 17 services).")
            ->assertSee('Balilihan target')
            ->assertSee('University target')
            ->assertDontSee('Target #')
            ->assertDontSee('no longer exists');
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        $good = [$this->balilihan->id => 10, $this->bilar->id => 10];

        foreach (['', '0', '-1', '10000', 'abc', '1.5'] as $bad) {
            $this->save($bad, $good)->assertSessionHasErrors('university');
        }
        foreach (['-1', '10000', 'abc', '1.5'] as $bad) {
            $this->save(20, [$this->balilihan->id => $bad] + $good)->assertSessionHasErrors('shares.'.$this->balilihan->id);
        }
        $this->save(20, [9999 => 5] + $good)->assertSessionHasErrors('shares');
        $this->save(20, ['abc' => 5])->assertSessionHasErrors('shares');

        $this->assertSame(0, Target::count());
        $this->assertSame(0, ActivityLog::count());
        $this->assertSame(0, DatabaseNotification::count());

        // What was typed comes back with the errors.
        $this->from(route('targets.index'))->followingRedirects();
        $this->save(20, [$this->balilihan->id => 10000, $this->bilar->id => 7])
            ->assertSee('value="10000"', false)
            ->assertSee('value="7"', false)
            ->assertSee('data-dirty="true"', false)
            ->assertSee("Balilihan's share");
    }

    public function test_other_roles_cannot_save(): void
    {
        $department = Department::factory()->for($this->balilihan)->create();
        $others = [
            User::factory()->extensionDirector($this->balilihan)->create(),
            User::factory()->departmentUploader($department)->create(),
            User::factory()->campusDirector($this->balilihan)->create(),
        ];

        foreach ($others as $user) {
            $this->actingAs($user)
                ->put(route('targets.update', $this->year), ['university' => 20, 'shares' => [$this->balilihan->id => 20]])
                ->assertForbidden();
        }

        $this->assertSame(0, Target::count());
    }
}
