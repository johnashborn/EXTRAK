<?php

namespace Tests\Feature;

use App\Models\Barangay;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use App\Models\User;
use App\Notifications\TargetChanged;
use App\Services\TargetProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $director;

    private SchoolYear $year;

    private Campus $balilihan;

    private Campus $bilar;

    private Department $ccis;

    private Department $cte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-26 09:00:00');
        $this->year = SchoolYear::factory()->create(['starts_on' => '2026-08-11']);
        $this->balilihan = Campus::factory()->create(['name' => 'Balilihan']);
        $this->bilar = Campus::factory()->create(['name' => 'Bilar']);
        $this->ccis = Department::factory()->for($this->balilihan)->create(['code' => 'CCIS']);
        $this->cte = Department::factory()->for($this->balilihan)->create(['code' => 'CTE']);
        $this->president = User::factory()->president()->create();
        $this->director = User::factory()->extensionDirector($this->balilihan)->create();
    }

    public function test_the_overview_lists_every_campus_with_progress_and_tags(): void
    {
        $this->target(17, $this->balilihan);
        $this->target(9, $this->bilar);
        $this->target(40);
        $this->published('Mangrove training', '2026-12-04');

        $response = $this->actingAs($this->president)->get(route('tracking.index'))->assertOk();

        $response->assertSeeInOrder([
            'Balilihan', 'Mangrove training', "CCIS \u{00B7} ended 4 Dec 2026", '1 of 17 services completed, 16 to go',
            'Bilar', 'Nothing completed in the last 60 days', '0 of 9 services completed, 9 to go', 'Behind pace', 'Quiet',
            'All campuses', '1 of 40 services completed, 39 to go',
        ]);
        $response->assertSee('href="'.e(route('tracking.campus', [$this->balilihan, 'school_year' => $this->year->id])).'"', false);
        $response->assertSee('href="'.e(route('services.index', ['campus_id' => $this->balilihan->id, 'school_year' => $this->year->id])).'"', false);
        $response->assertSee('href="'.e(route('services.index', ['school_year' => $this->year->id])).'"', false);
    }

    public function test_the_overview_counts_drafts_without_naming_them(): void
    {
        Service::factory()->for($this->balilihan)->count(3)->create(['title' => 'Secret draft']);

        $this->actingAs($this->president)->get(route('tracking.index'))->assertOk()
            ->assertSee('<td class="num" data-label="Drafts">3</td>', false)
            ->assertDontSee('Secret draft');
    }

    public function test_campus_users_opening_the_overview_land_on_their_own_campus(): void
    {
        foreach ($this->campusUsers() as $user) {
            $this->actingAs($user)->get('/campuses')->assertRedirect(route('tracking.campus', $this->balilihan));
        }

        $this->actingAs($this->director)->get('/campuses?school_year='.$this->year->id)
            ->assertRedirect(route('tracking.campus', [$this->balilihan, 'school_year' => $this->year->id]));
    }

    public function test_every_campus_user_opens_their_own_campus_pages_and_no_other(): void
    {
        $other = Department::factory()->for($this->bilar)->create();

        foreach ($this->campusUsers() as $user) {
            $this->actingAs($user)->get(route('tracking.campus', $this->balilihan))->assertOk();
            $this->actingAs($user)->get(route('tracking.department', [$this->balilihan, $this->cte]))->assertOk();
            $this->actingAs($user)->get(route('tracking.campus', $this->bilar))->assertNotFound();
            $this->actingAs($user)->get(route('tracking.department', [$this->bilar, $other]))->assertNotFound();
        }
    }

    public function test_a_department_of_another_campus_is_not_found(): void
    {
        $other = Department::factory()->for($this->bilar)->create();

        $this->actingAs($this->president)->get("/campuses/{$this->balilihan->id}/departments/{$other->id}")->assertNotFound();
        $this->actingAs($this->president)->get("/campuses/{$this->bilar->id}/departments/{$other->id}")->assertOk();
    }

    public function test_the_campus_page_shows_its_sections_in_order_and_every_number_opens_its_records(): void
    {
        $this->target(17, $this->balilihan);
        $this->target(5, $this->balilihan, $this->ccis);
        $record = $this->published('Mangrove training', '2026-12-04', ['beneficiaries' => 40, 'amount_spent' => 1500]);
        $town = Municipality::create(['psgc_code' => '071201000', 'name' => 'Balilihan', 'latitude' => 9.75, 'longitude' => 123.97]);
        $record->barangays()->attach(Barangay::create(['psgc_code' => '071201001', 'municipality_id' => $town->id, 'name' => 'Cabad', 'latitude' => 9.75, 'longitude' => 123.97])->id);
        $this->published('Last year', '2026-08-10');

        $scope = ['campus_id' => $this->balilihan->id, 'school_year' => $this->year->id];
        $response = $this->campusPage()->assertOk();

        $response->assertSeeInOrder([
            '1 of 17 services completed, 16 to go',
            'Services completed', 'Barangay served', 'Amount spent',
            'Recently completed', 'See all 1 in the repository', 'Mangrove training', 'CCIS', 'Cabad', '4 Dec 2026',
            'By department', 'CCIS', '1 of 5', 'CTE',
            'Month by month',
            'Drafts waiting to be published',
        ]);
        $response->assertDontSee('Last year');
        $response->assertSee('href="'.e(route('services.index', $scope)).'"', false);
        $response->assertSee('href="'.e(route('map.index', $scope)).'"', false);
        $response->assertSee('href="'.e(route('tracking.department', [$this->balilihan, $this->ccis, 'school_year' => $this->year->id])).'"', false);
        $response->assertSee('The department shares add up to 5, 12 less than the campus target.');
        $response->assertSee('Divide among departments')
            ->assertSee('href="'.e(route('department_targets.edit', [$this->balilihan, 'school_year' => $this->year->id])).'"', false);

        $this->campusPage($this->president)->assertOk()->assertDontSee('Divide among departments');
    }

    public function test_the_month_table_has_one_row_per_school_year_month(): void
    {
        $this->published('A', '2026-08-11');
        $this->published('B', '2026-12-04');
        $this->published('C', '2026-12-20');
        $this->published('Before the year', '2026-08-10');

        $html = $this->campusPage()->getContent();

        preg_match_all('/<tr data-month="(\d{4}-\d{2})">.*?<td class="num">\s*<a href="([^"]+)"[^>]*>(\d+)<\/a>/s', $html, $rows, PREG_SET_ORDER);

        $counts = array_column($rows, 3, 1);
        $this->assertSame($this->year->months(), array_keys($counts));
        $this->assertCount(13, $counts);
        $this->assertSame(['2026-08' => '1', '2026-09' => '0', '2026-12' => '2'], array_intersect_key($counts, array_flip(['2026-08', '2026-09', '2026-12'])));
        $this->assertSame(
            route('services.index', ['campus_id' => $this->balilihan->id, 'school_year' => $this->year->id, 'month' => '2026-12']),
            html_entity_decode(array_column($rows, 2, 1)['2026-12']),
        );
    }

    public function test_whoever_runs_the_campus_sees_all_its_drafts_counted(): void
    {
        $this->drafts();

        foreach ([$this->president, $this->director] as $user) {
            $this->campusPage($user)->assertOk()
                ->assertSee('<h2 id="drafts-title">Drafts waiting to be published</h2>', false)
                ->assertSee('<p class="track-drafts"><b>3</b> drafts</p>', false)
                ->assertDontSee('Secret draft');
        }

        $this->actingAs($this->president)->get(route('tracking.index'))
            ->assertSee('<td class="num" data-label="Drafts">3</td>', false)
            ->assertDontSee('Secret draft');
    }

    public function test_a_department_uploader_sees_only_their_own_departments_drafts_counted(): void
    {
        $this->drafts();

        $this->campusPage(User::factory()->departmentUploader($this->ccis)->create())->assertOk()
            ->assertSee('<h2 id="drafts-title">Drafts waiting to be published, CCIS</h2>', false)
            ->assertSee('<p class="track-drafts"><b>2</b> drafts</p>', false)
            ->assertDontSee('Secret draft');
    }

    public function test_a_department_uploader_with_no_department_gets_no_drafts_section(): void
    {
        $this->drafts();

        $this->campusPage(User::factory()->departmentUploader($this->ccis)->create(['department_id' => null]))->assertOk()
            ->assertDontSee('drafts-title')
            ->assertDontSee('Drafts waiting');
    }

    public function test_someone_who_may_not_see_drafts_gets_no_drafts_section(): void
    {
        $this->drafts();

        $this->campusPage(User::factory()->campusDirector($this->balilihan)->create())->assertOk()
            ->assertDontSee('drafts-title')
            ->assertDontSee('Drafts waiting')
            ->assertDontSee('Secret draft');
    }

    public function test_the_campuses_pages_leave_out_people_reached_which_the_dashboard_keeps(): void
    {
        $this->published('Mangrove training', '2026-12-04', ['beneficiaries' => 4321]);

        foreach ([
            route('tracking.index'),
            route('tracking.campus', $this->balilihan),
            route('tracking.department', [$this->balilihan, $this->ccis]),
        ] as $url) {
            $html = $this->actingAs($this->president)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsStringIgnoringCase('reached', $html);
            $this->assertStringNotContainsString('4,321', $html);
            $this->assertStringNotContainsString('4.3K', $html);
        }

        // "Recently published" prints the same number, so look in the department panel only.
        $dashboard = $this->actingAs($this->director)->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('4,321 reached', $this->departmentSection($dashboard));
    }

    public function test_the_department_page_shows_its_target_and_pages_its_services_newest_first(): void
    {
        $this->target(20, $this->balilihan, $this->ccis);
        foreach (range(1, 11) as $n) {
            $this->published(sprintf('Service %02d', $n), sprintf('2026-10-%02d', $n));
        }
        $this->published('Other department', '2026-10-30', ['department_id' => $this->cte->id]);

        $url = route('tracking.department', [$this->balilihan, $this->ccis, 'school_year' => $this->year->id]);
        $scope = ['campus_id' => $this->balilihan->id, 'department_id' => $this->ccis->id, 'school_year' => $this->year->id];

        $this->actingAs($this->director)->get($url)->assertOk()
            ->assertSeeInOrder(['11 of 20 services completed, 9 to go', 'Services completed', 'Month by month', 'Service 11', 'Service 02', 'Showing 1 to 10 of 11'])
            ->assertDontSee('Service 01')
            ->assertDontSee('Other department')
            ->assertSee('href="'.e(route('services.index', $scope)).'"', false)
            ->assertSee('href="'.e(route('services.index', $scope + ['month' => '2026-10'])).'"', false)
            ->assertSee('href="'.e(route('map.index', $scope)).'"', false);

        $this->actingAs($this->director)->get($url.'&page=2')->assertOk()->assertSee('Service 01')->assertDontSee('Service 02');
    }

    public function test_every_page_says_when_no_school_year_is_set(): void
    {
        SchoolYear::query()->delete();

        $this->actingAs($this->president)->get('/campuses')->assertOk()->assertSee('No school year set yet');
        $this->campusPage(null, null)->assertOk()->assertSee('No school year set yet');
        $this->actingAs($this->director)->get(route('tracking.department', [$this->balilihan, $this->ccis]))
            ->assertOk()->assertSee('No school year set yet');
    }

    public function test_a_past_school_year_picked_shows_no_quiet_tag(): void
    {
        $past = SchoolYear::factory()->create(['starts_on' => '2025-08-11']);

        $this->actingAs($this->president)->get(route('tracking.index'))->assertSee('>Quiet<', false);

        foreach ([
            route('tracking.index', ['school_year' => $past->id]),
            route('tracking.campus', [$this->balilihan, 'school_year' => $past->id]),
            route('tracking.department', [$this->balilihan, $this->ccis, 'school_year' => $past->id]),
        ] as $url) {
            $this->actingAs($this->president)->get($url)->assertOk()
                ->assertSee('<option value="'.$past->id.'" selected>', false)
                ->assertDontSee('>Quiet<', false)
                ->assertDontSee('in the last 60 days');
        }
    }

    public function test_a_hidden_department_with_a_target_still_shows_its_progress(): void
    {
        $this->target(4, $this->balilihan, $this->cte);
        $this->cte->update(['is_hidden' => true]);

        $this->campusPage()->assertOk()->assertSeeInOrder(['By department', 'CTE', '0 of 4']);
    }

    public function test_only_a_department_with_a_target_gets_a_bar_and_it_shows_progress_toward_the_target(): void
    {
        $this->target(4, $this->balilihan, $this->cte);
        $this->published('Ours', '2026-12-01', ['department_id' => $this->cte->id]);
        foreach (range(1, 3) as $n) {
            $this->published("Busy {$n}", '2026-12-02');
        }

        $html = $this->campusPage()->assertOk()->getContent();

        $targeted = $this->departmentRow($html, 'CTE');
        $this->assertStringContainsString('<i data-grow="right" style="width: 25%"></i>', $targeted);
        $this->assertStringContainsString('1 of 4', $targeted);

        $plain = $this->departmentRow($html, 'CCIS');
        $this->assertStringNotContainsString('data-grow', $plain);
        $this->assertStringNotContainsString('width:', $plain);
        $this->assertStringContainsString('3 completed', $plain);
    }

    public function test_the_unassigned_row_is_counted_but_not_linked(): void
    {
        $this->published('Old record', '2026-12-01', ['department_id' => null]);

        $row = $this->departmentRow($this->campusPage()->assertOk()->getContent(), 'Unassigned');

        $this->assertStringContainsString('1 completed', $row);
        $this->assertStringNotContainsString('href', $row);
    }

    public function test_a_department_row_behind_its_target_says_so(): void
    {
        $this->target(20, $this->balilihan, $this->cte);
        $this->target(1, $this->balilihan, $this->ccis);
        $this->published('Done', '2026-12-01');

        $html = $this->campusPage()->assertOk()->getContent();

        $this->assertStringContainsString('Behind pace', $this->departmentRow($html, 'CTE'));
        $this->assertStringNotContainsString('Behind pace', $this->departmentRow($html, 'CCIS'));
    }

    public function test_a_department_page_with_no_target_says_so(): void
    {
        $this->actingAs($this->director)->get(route('tracking.department', [$this->balilihan, $this->ccis]))
            ->assertOk()->assertSee('No target set for this school year')->assertDontSee('<progress', false);
    }

    public function test_the_sidebar_links_campuses_for_every_role(): void
    {
        $own = 'href="'.route('tracking.campus', $this->balilihan).'"';
        $all = 'href="'.route('tracking.index').'"';

        $this->actingAs($this->president)->get('/dashboard')->assertSeeInOrder(['Map', $all, 'Campuses'], false)->assertDontSee($own, false);

        foreach ($this->campusUsers() as $user) {
            $this->actingAs($user)->get('/dashboard')->assertSeeInOrder(['Map', $own, 'Campuses'], false)->assertDontSee($all, false);
        }

        $this->campusPage()->assertSee($own.' class="nav-item is-active"', false);
    }

    public function test_the_department_targets_breadcrumb_links_to_the_campus_page(): void
    {
        $this->actingAs($this->director)->get(route('department_targets.edit', $this->balilihan))
            ->assertSee('<a href="'.route('tracking.campus', $this->balilihan).'">Balilihan Campus</a>', false);
    }

    public function test_a_campus_target_notification_links_to_the_campus_page_of_that_year(): void
    {
        $url = TargetChanged::forCampus($this->year, $this->balilihan->id, 5)->toArray($this->director)['url'];

        $this->assertSame(route('tracking.campus', [$this->balilihan->id, 'school_year' => $this->year->id], false), $url);
    }

    public function test_one_request_shares_one_target_progress(): void
    {
        $this->assertSame(app(TargetProgress::class), app(TargetProgress::class));
    }

    /** Two CCIS drafts and one CTE draft, one of them from long before this school year. */
    private function drafts(): void
    {
        foreach ([[$this->ccis, '2026-12-01'], [$this->ccis, '2024-01-01'], [$this->cte, '2026-12-01']] as [$department, $ended]) {
            Service::factory()->for($this->balilihan)->create(['title' => 'Secret draft', 'department_id' => $department->id, 'end_date' => $ended]);
        }
    }

    /** The "By department" panel, on the dashboard or a campus page. */
    private function departmentSection(string $html): string
    {
        preg_match('/<section[^>]*aria-labelledby="dept-title".*?<\/section>/s', $html, $section);

        $this->assertNotEmpty($section);

        return $section[0];
    }

    /** The "By department" list item of one department. */
    private function departmentRow(string $html, string $code): string
    {
        preg_match_all('/<li>.*?<\/li>/s', $this->departmentSection($html), $items);
        $rows = array_values(array_filter($items[0], fn (string $item) => str_contains($item, "<b>{$code}</b>")));

        $this->assertCount(1, $rows, "one {$code} row");

        return $rows[0];
    }

    /**
     * @return list<User>
     */
    private function campusUsers(): array
    {
        return [
            $this->director,
            User::factory()->departmentUploader($this->ccis)->create(),
            User::factory()->campusDirector($this->balilihan)->create(),
        ];
    }

    public function test_a_month_that_comes_twice_is_labelled_with_its_year_in_the_chart(): void
    {
        $names = function (): array {
            preg_match_all('/<span class="cc-name">(.*?)<\/span>/s', $this->campusPage()->getContent(), $found);

            return array_map(fn (string $name) => trim(preg_replace('/\s+/', ' ', strip_tags($name))), $found[1]);
        };

        // 11 Aug 2026 to 10 Aug 2027.
        $this->assertSame(
            ['Aug 2026', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug 2027'],
            $names(),
        );

        // A year that ends on 31 July has no month twice.
        $this->year->update(['starts_on' => '2026-08-01']);
        $this->assertSame(['Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul'], $names());
    }

    private function campusPage(?User $as = null, ?SchoolYear $year = null)
    {
        return $this->actingAs($as ?? $this->director)
            ->get(route('tracking.campus', array_filter([$this->balilihan, 'school_year' => $year?->id])));
    }

    private function target(int $number, ?Campus $campus = null, ?Department $department = null): void
    {
        Target::create([
            'school_year_id' => $this->year->id, 'campus_id' => $campus?->id, 'department_id' => $department?->id,
            'services_target' => $number, 'set_by' => $this->president->id,
        ]);
    }

    /** A published Balilihan record of CCIS unless told otherwise. */
    private function published(string $title, string $endDate, array $overrides = []): Service
    {
        return Service::factory()->published()->for($this->balilihan)->create($overrides + [
            'title' => $title, 'start_date' => $endDate, 'end_date' => $endDate,
            'department_id' => $this->ccis->id, 'encoded_by' => $this->director->id,
        ]);
    }
}
