<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Campus;
use App\Models\Municipality;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolYearFilterTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = "SY 2026\u{2013}2027";

    private SchoolYear $year;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();

        // SY 2026–2027 runs 2026-08-10 to 2027-08-08: it ends the day before the next one starts.
        $this->year = SchoolYear::factory()->create(['starts_on' => '2026-08-10']);
        SchoolYear::factory()->create(['starts_on' => '2027-08-09']);
        $this->campus = Campus::factory()->create();

        $this->actingAs(User::factory()->president()->create());
    }

    private function published(string $title, ?string $end): Service
    {
        return Service::factory()->published()->for($this->campus)->create(['title' => $title, 'end_date' => $end]);
    }

    private function boundaryRecords(): void
    {
        $this->published('Day before', '2026-08-09');
        $this->published('First day', '2026-08-10');
        $this->published('Last day', '2027-08-08');
        $this->published('Day after', '2027-08-09');
        $this->published('No end date', null);
    }

    public function test_repository_school_year_filter_includes_both_boundary_days(): void
    {
        $this->boundaryRecords();

        $this->get(route('services.index', ['school_year' => $this->year->id]))
            ->assertOk()
            ->assertSee('First day')
            ->assertSee('Last day')
            ->assertDontSee('Day before')
            ->assertDontSee('Day after')
            ->assertDontSee('No end date');
    }

    public function test_repository_school_year_chip_is_named_kept_and_removable(): void
    {
        $this->get(route('services.index', ['school_year' => $this->year->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee(self::NAME)
            ->assertSee('<input type="hidden" name="school_year" value="'.$this->year->id.'">', false)
            ->assertSee('href="'.route('services.index', ['year' => 2026]).'"', false);
    }

    public function test_repository_month_filter_lists_that_month_and_shows_a_removable_chip(): void
    {
        $this->published('Late January', '2027-01-31');
        $this->published('Early February', '2027-02-01');
        $this->published('End of February', '2027-02-28');
        $this->published('Early March', '2027-03-01');
        $this->published('Another February', '2026-02-15');

        // The 31st: a month parsed without resetting the day would roll February over into March.
        $this->travelTo(CarbonImmutable::parse('2027-01-31'));

        $this->get(route('services.index', ['month' => '2027-02', 'year' => 2027]))
            ->assertOk()
            ->assertSee('Early February')
            ->assertSee('End of February')
            ->assertDontSee('Late January')
            ->assertDontSee('Early March')
            ->assertDontSee('Another February')
            ->assertSee('Month: Feb 2027')
            ->assertSee('<input type="hidden" name="month" value="2027-02">', false)
            ->assertSee('href="'.route('services.index', ['year' => 2027]).'"', false);
    }

    public function test_school_year_month_and_year_combine(): void
    {
        $this->published('In all three', '2027-02-10');
        $this->published('Outside the month', '2027-03-10');

        $query = ['school_year' => $this->year->id, 'month' => '2027-02', 'year' => 2027];
        $this->get(route('services.index', $query))
            ->assertSee('In all three')
            ->assertDontSee('Outside the month');

        $this->get(route('services.index', ['year' => 2026] + $query))->assertDontSee('In all three');
    }

    public function test_bad_school_year_or_month_goes_back_with_errors(): void
    {
        foreach (['school_year=999999', 'school_year=abc', 'month=2027-13', 'month=2027-2', 'month[]=x'] as $query) {
            $this->get('/services?'.$query)->assertRedirect(route('services.index'))->assertSessionHasErrors();
        }
        $this->get('/map?school_year=999999')->assertRedirect(route('map.index'))->assertSessionHasErrors('school_year');
        $this->getJson(route('map.data', ['school_year' => 999999]))->assertStatus(422);
    }

    public function test_map_school_year_filter_limits_the_pins_and_shows_a_removable_chip(): void
    {
        $town = Municipality::create(['psgc_code' => '1', 'name' => 'Carmen', 'latitude' => 9.8, 'longitude' => 124.1]);
        $barangay = Barangay::create(['psgc_code' => '2', 'municipality_id' => $town->id, 'name' => 'Poblacion']);
        $this->boundaryRecords();
        Service::all()->each(fn (Service $s) => $s->barangays()->attach($barangay));

        $titles = collect($this->getJson(route('map.data', ['school_year' => $this->year->id]))->assertOk()->json('data'))
            ->pluck('services')->flatten(1)->pluck('title')->sort()->values()->all();
        $this->assertSame(['First day', 'Last day'], $titles);

        $this->get(route('map.index', ['school_year' => $this->year->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee(self::NAME)
            ->assertSee('<input type="hidden" name="school_year" value="'.$this->year->id.'">', false)
            ->assertSee('href="'.route('map.index', ['year' => 2026]).'"', false)
            ->assertSee('First day')
            ->assertDontSee('Last day');

        $this->get(route('map.index'))->assertDontSee('name="school_year"', false);
    }

    public function test_export_period_is_the_school_year(): void
    {
        $this->boundaryRecords();

        $this->get(route('exports.consolidated', ['school_year' => $this->year->id, 'year' => 2026]))
            ->assertOk()
            ->assertSeeInOrder(['Reporting period', self::NAME])
            ->assertSee('First day')
            ->assertDontSee('Last day')
            ->assertViewHas('report', fn (array $report) => $report['period'] === self::NAME && $report['totals']['services'] === 1);

        $this->get(route('exports.consolidated.csv', ['school_year' => $this->year->id]))
            ->assertOk()
            ->assertSee('"Reporting period","'.self::NAME.'"', false);
    }

    public function test_export_period_prefers_the_month(): void
    {
        $this->published('February talk', '2027-02-10');

        $this->get(route('exports.consolidated', ['month' => '2027-02', 'school_year' => $this->year->id, 'year' => 2027]))
            ->assertOk()
            ->assertViewHas('report', fn (array $report) => $report['period'] === 'Feb 2027' && $report['totals']['services'] === 1);
    }
}
