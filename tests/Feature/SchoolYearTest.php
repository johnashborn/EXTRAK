<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Target;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolYearTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-26 09:00:00');
        $this->president = User::factory()->president()->create();
    }

    private function year(string $startsOn): SchoolYear
    {
        return SchoolYear::factory()->create(['starts_on' => $startsOn]);
    }

    public function test_name_and_end_follow_the_next_start(): void
    {
        $first = $this->year('2025-08-04');
        $second = $this->year('2026-08-11');

        $this->assertSame("SY 2025\u{2013}2026", $first->name());
        $this->assertSame('2026-08-10', $first->endsOn()->toDateString());
        $this->assertSame('2027-08-10', $second->endsOn()->toDateString());
        $this->assertSame('2025-08', $first->months()[0]);
        $this->assertSame('2026-08', $first->months()[12]);
        $this->assertCount(13, $first->months());
    }

    public function test_a_date_belongs_to_exactly_one_school_year(): void
    {
        $first = $this->year('2025-08-04');
        $second = $this->year('2026-08-11');

        $last = CarbonImmutable::parse('2026-08-10');
        $this->assertTrue($first->contains($last));
        $this->assertFalse($second->contains($last));
        $this->assertTrue(SchoolYear::containing($last)->is($first));

        $start = CarbonImmutable::parse('2026-08-11');
        $this->assertFalse($first->contains($start));
        $this->assertTrue($second->contains($start));
        $this->assertTrue(SchoolYear::containing($start)->is($second));
    }

    public function test_current_is_null_before_the_first_and_after_the_newest_end(): void
    {
        $this->assertNull(SchoolYear::current());
        $this->assertNull(SchoolYear::resolve(null));

        $first = $this->year('2025-08-04');
        $second = $this->year('2026-08-11');

        $this->assertTrue(SchoolYear::current()->is($second));
        $this->assertTrue(SchoolYear::resolve($first->id)->is($first));
        $this->assertTrue(SchoolYear::resolve('999')->is($second));
        $this->assertTrue(SchoolYear::resolve(['x'])->is($second));

        $this->travelTo('2025-08-03 12:00:00');
        $this->assertNull(SchoolYear::current());
        $this->assertTrue(SchoolYear::resolve(null)->is($second));

        $this->travelTo('2027-08-10 23:00:00');
        $this->assertTrue(SchoolYear::current()->is($second));

        $this->travelTo('2027-08-11 00:30:00');
        $this->assertNull(SchoolYear::current());
    }

    public function test_president_adds_changes_and_removes_a_school_year(): void
    {
        $this->actingAs($this->president);

        $response = $this->post(route('school_years.store'), ['starts_on' => '2026-08-11']);
        $year = SchoolYear::sole();
        $response->assertRedirect(route('targets.index', ['school_year' => $year->id]))->assertSessionHasNoErrors();
        $added = ActivityLog::where('action', 'school_year_added')->sole();
        $this->assertSame(['name' => "SY 2026\u{2013}2027", 'starts_on' => '2026-08-11'], $added->getAttribute('changes'));
        $this->get(route('targets.index'))->assertOk()
            ->assertSee("SY 2026\u{2013}2027")->assertSee('11 Aug 2026')->assertSee('10 Aug 2027')->assertSee('>current</span>', false);

        // Saving the same date is not a change.
        $this->patch(route('school_years.update', $year), ['starts_on' => '2026-08-11'])->assertSessionHasNoErrors();
        $this->assertSame(0, ActivityLog::where('action', 'school_year_changed')->count());

        $this->patch(route('school_years.update', $year), ['starts_on' => '2026-08-04'])
            ->assertRedirect(route('targets.index', ['school_year' => $year->id]));
        $this->assertSame('2026-08-04', $year->fresh()->starts_on->toDateString());
        $changed = ActivityLog::where('action', 'school_year_changed')->sole();
        $this->assertSame(['from' => '2026-08-11', 'to' => '2026-08-04'], $changed->getAttribute('changes'));

        $this->get(route('activity.index'))->assertOk()
            ->assertSee("Added SY 2026\u{2013}2027, starting 11 Aug 2026.")
            ->assertSee('Moved the start from 11 Aug 2026 to 4 Aug 2026.');

        $this->delete(route('school_years.destroy', $year))->assertRedirect(route('targets.index'));
        $this->assertSame(0, SchoolYear::count());
        $this->assertSame(1, ActivityLog::where('action', 'school_year_removed')->count());
        $this->get(route('activity.index'))->assertOk()
            ->assertSee("Removed SY 2026\u{2013}2027.")
            ->assertDontSee('SchoolYear #');
    }

    public function test_two_school_years_cannot_start_in_the_same_calendar_year(): void
    {
        $first = $this->year('2025-08-04');
        $this->year('2026-08-11');
        $this->actingAs($this->president);

        $this->post(route('school_years.store'), ['starts_on' => '2026-01-05'])->assertSessionHasErrors('starts_on');
        $this->assertSame(2, SchoolYear::count());

        $this->patch(route('school_years.update', $first), ['starts_on' => '2026-01-05'])->assertSessionHasErrors('starts_on');
        $this->assertSame('2025-08-04', $first->fresh()->starts_on->toDateString());

        foreach (['', 'soon', '1999-12-31', '2101-01-01'] as $bad) {
            $this->post(route('school_years.store'), ['starts_on' => $bad])->assertSessionHasErrors('starts_on');
        }
        $this->assertSame(2, SchoolYear::count());
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_a_start_date_cannot_move_past_a_neighbouring_school_year(): void
    {
        $first = $this->year('2025-08-04');
        $second = $this->year('2026-08-11');
        $third = $this->year('2027-08-09');
        $this->actingAs($this->president);

        $cases = [
            [$first, '2028-08-02', "The new start date must be before SY 2026\u{2013}2027 starts (11 Aug 2026)."],
            [$second, '2028-08-07', "The new start date must be after SY 2025\u{2013}2026 starts (4 Aug 2025) and before SY 2027\u{2013}2028 starts (9 Aug 2027)."],
            [$third, '2024-08-05', "The new start date must be after SY 2026\u{2013}2027 starts (11 Aug 2026)."],
        ];
        foreach ($cases as [$year, $date, $message]) {
            $before = $year->starts_on->toDateString();
            $this->patch(route('school_years.update', $year), ['starts_on' => $date])->assertSessionHasErrors(['starts_on' => $message]);
            $this->assertSame($before, $year->fresh()->starts_on->toDateString());
        }
        $this->assertSame(0, ActivityLog::count());

        // A move that stays between the neighbours is still fine.
        $this->patch(route('school_years.update', $second), ['starts_on' => '2026-08-03'])->assertSessionHasNoErrors();
        $this->assertSame('2026-08-03', $second->fresh()->starts_on->toDateString());
    }

    public function test_a_school_year_with_targets_cannot_be_removed(): void
    {
        $year = $this->year('2026-08-11');
        Target::create(['school_year_id' => $year->id, 'services_target' => 20]);
        $this->actingAs($this->president);

        $this->assertTrue($year->hasTargets());
        $this->get(route('targets.index'))->assertSee('Has targets')->assertDontSee('>Remove<', false);
        $this->delete(route('school_years.destroy', $year))->assertSessionHasErrors('starts_on');
        $this->assertSame(1, SchoolYear::count());
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_only_the_president_can_open_or_change_targets(): void
    {
        $campus = Campus::factory()->create();
        $department = Department::factory()->for($campus)->create();
        $year = $this->year('2026-08-11');

        $this->actingAs($this->president)->get('/dashboard')->assertSee('href="'.route('targets.index').'"', false);

        $others = [
            User::factory()->extensionDirector($campus)->create(),
            User::factory()->departmentUploader($department)->create(),
            User::factory()->campusDirector($campus)->create(),
        ];

        foreach ($others as $user) {
            $this->actingAs($user);
            $this->get(route('targets.index'))->assertForbidden();
            $this->post(route('school_years.store'), ['starts_on' => '2027-08-09'])->assertForbidden();
            $this->patch(route('school_years.update', $year), ['starts_on' => '2026-08-04'])->assertForbidden();
            $this->delete(route('school_years.destroy', $year))->assertForbidden();
            $this->get('/dashboard')->assertDontSee('href="'.route('targets.index').'"', false);
        }

        $this->assertSame('2026-08-11', SchoolYear::sole()->starts_on->toDateString());
    }

    public function test_targets_page_without_school_years_says_so(): void
    {
        $this->actingAs($this->president)->get(route('targets.index'))
            ->assertOk()
            ->assertSee('No school year set yet')
            ->assertSee('action="'.route('school_years.store').'"', false);
    }
}
