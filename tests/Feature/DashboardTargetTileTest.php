<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard's target tile: where People reached used to be. It always shows the current school year.
 */
class DashboardTargetTileTest extends TestCase
{
    use RefreshDatabase;

    private SchoolYear $year;

    private Campus $balilihan;

    private Department $ccis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-26 09:00:00');
        $this->year = SchoolYear::factory()->create(['starts_on' => '2026-08-11']);
        $this->balilihan = Campus::factory()->create(['name' => 'Balilihan']);
        $this->ccis = Department::factory()->for($this->balilihan)->create(['code' => 'CCIS']);
    }

    private function target(?int $number, ?Campus $campus = null, ?Department $department = null): void
    {
        Target::create([
            'school_year_id' => $this->year->id, 'campus_id' => $campus?->id, 'department_id' => $department?->id,
            'services_target' => $number,
        ]);
    }

    private function completed(int $count, ?Department $department = null, string $ended = '2026-10-01'): void
    {
        Service::factory()->published()->for($this->balilihan)->count($count)
            ->create(['end_date' => $ended, 'department_id' => $department?->id]);
    }

    public function test_president_leads_with_the_university_target(): void
    {
        $this->target(120);
        $this->completed(2);
        $this->completed(1, ended: '2026-08-10'); // the day before the school year: not counted

        $this->actingAs(User::factory()->president()->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['tile is-lead', 'University target', '2 of 120', '118 to go in SY 2026–2027',
                'Services completed', 'served', 'Amount spent'], false)
            ->assertSee('href="'.e(route('services.index', ['school_year' => $this->year->id])).'"', false);
    }

    public function test_campus_dashboard_shows_the_campus_target_after_services_completed(): void
    {
        $this->target(14, $this->balilihan);
        $this->completed(14);

        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['tile is-lead', 'Services completed', 'Campus target', '14 of 14', 'Met for SY 2026–2027',
                'served', 'Amount spent'], false)
            ->assertSee('href="'.route('tracking.campus', $this->balilihan).'" class="tile"', false);
    }

    public function test_department_uploader_sees_their_department_target_and_the_campus_figure(): void
    {
        $this->target(14, $this->balilihan);
        $this->target(5, $this->balilihan, $this->ccis);
        $this->completed(1, $this->ccis);
        $this->completed(2);

        $this->actingAs(User::factory()->departmentUploader($this->ccis)->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['CCIS target', '1 of 5', '4 to go in SY 2026–2027. Balilihan: 3 of 14.'])
            ->assertSee('href="'.route('tracking.department', [$this->balilihan, $this->ccis]).'" class="tile"', false);
    }

    public function test_no_target_yet_says_so(): void
    {
        $this->actingAs(User::factory()->campusDirector($this->balilihan)->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Campus target', 'Not set', 'None set for SY 2026–2027']);
    }

    public function test_no_school_year_says_so_and_the_president_is_sent_to_targets(): void
    {
        $this->year->delete();

        $this->actingAs(User::factory()->president()->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['tile is-lead', 'University target', 'Not set', 'No school year set yet'], false)
            ->assertSee('href="'.route('targets.index').'" class="tile is-lead"', false);

        $this->actingAs(User::factory()->extensionDirector($this->balilihan)->create())->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Campus target', 'Not set', 'No school year set yet'])
            ->assertSee('href="'.e(route('services.index', ['campus_id' => $this->balilihan->id])).'" class="tile"', false);
    }

    public function test_school_years_that_do_not_cover_today_are_not_called_unset(): void
    {
        // Before the first one starts, then after the newest one ends.
        foreach (['2026-08-01 09:00:00', '2027-08-11 09:00:00'] as $today) {
            $this->travelTo($today);

            $this->actingAs(User::factory()->president()->create())->get('/dashboard')->assertOk()
                ->assertSeeInOrder(['tile is-lead', 'University target', 'Not set', 'No current school year'], false)
                ->assertDontSee('No school year set yet');
        }
    }
}
