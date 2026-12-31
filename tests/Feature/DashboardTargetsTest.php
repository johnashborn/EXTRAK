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
 * The dashboard's targets: the bar inside the target tile, and the President's "Campus targets" panel.
 */
class DashboardTargetsTest extends TestCase
{
    use RefreshDatabase;

    private SchoolYear $year;

    private Campus $balilihan;

    private Campus $candijay;

    private Department $ccis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-30 09:00:00');
        $this->year = SchoolYear::factory()->create(['starts_on' => '2026-08-11']);
        $this->candijay = Campus::factory()->create(['name' => 'Candijay']);
        $this->balilihan = Campus::factory()->create(['name' => 'Balilihan']);
        $this->ccis = Department::factory()->for($this->balilihan)->create(['code' => 'CCIS']);
    }

    private function target(int $number, ?Campus $campus = null, ?Department $department = null): void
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

    /** The dashboard's HTML for one user. */
    private function dashboard(User $user, array $query = []): string
    {
        return $this->actingAs($user)->get(route('dashboard', $query))->assertOk()->getContent();
    }

    /** The target tile, from its opening tag to its end. */
    private function tile(string $html, string $label): string
    {
        preg_match_all('~<a href="[^"]*" class="tile[^"]*">.*?</a>~s', $html, $tiles);
        $found = array_values(array_filter($tiles[0], fn (string $tile) => str_contains($tile, $label)));
        $this->assertCount(1, $found, "Expected one tile labelled {$label}");

        return $found[0];
    }

    /** The President's panel, or '' when the page has none. */
    private function panel(string $html): string
    {
        return preg_match('~<section[^>]*aria-labelledby="targets-title".*?</section>~s', $html, $match) ? $match[0] : '';
    }

    public function test_president_tile_has_a_bar_for_the_university_target(): void
    {
        $this->target(4);
        $this->target(10, $this->balilihan);
        $this->completed(1);

        $html = $this->dashboard(User::factory()->president()->create());

        $this->assertStringContainsString('<progress class="tile-bar" max="100" value="25" aria-hidden="true">', $this->tile($html, 'University target'));
        $this->assertStringNotContainsString('<progress', $this->tile($html, 'Services completed'));
    }

    public function test_campus_users_tile_has_a_bar_for_the_campus_target(): void
    {
        $this->target(4, $this->balilihan);
        $this->completed(3);

        foreach (['extensionDirector', 'campusDirector'] as $role) {
            $html = $this->dashboard(User::factory()->{$role}($this->balilihan)->create());

            $this->assertStringContainsString('value="75"', $this->tile($html, 'Campus target'));
        }
    }

    public function test_uploader_tile_bar_is_their_departments(): void
    {
        $this->target(14, $this->balilihan);
        $this->target(5, $this->balilihan, $this->ccis);
        $this->completed(1, $this->ccis);
        $this->completed(2);

        $html = $this->dashboard(User::factory()->departmentUploader($this->ccis)->create());

        $this->assertStringContainsString('value="20"', $this->tile($html, 'CCIS target'));
    }

    public function test_tile_has_an_empty_bar_when_nothing_is_completed_yet(): void
    {
        $this->target(4, $this->balilihan);

        $html = $this->dashboard(User::factory()->campusDirector($this->balilihan)->create());

        $this->assertStringContainsString('value="0"', $this->tile($html, 'Campus target'));
    }

    public function test_tile_has_no_bar_without_a_target_or_a_school_year(): void
    {
        $director = User::factory()->campusDirector($this->balilihan)->create();
        $this->assertStringNotContainsString('<progress', $this->tile($this->dashboard($director), 'Campus target'));

        $this->year->delete();
        $this->assertStringNotContainsString('<progress', $this->tile($this->dashboard($director), 'Campus target'));
    }

    public function test_president_panel_lists_every_campus_with_its_progress_and_tags(): void
    {
        $this->target(40);
        $this->target(10, $this->balilihan);
        $this->completed(1, ended: '2026-08-11'); // long enough ago to be quiet and behind

        $panel = $this->panel($this->dashboard(User::factory()->president()->create()));

        $this->assertStringContainsString("Campus targets, SY 2026\u{2013}2027", $panel);
        $this->assertStringContainsString('href="'.route('tracking.campus', $this->balilihan).'"', $panel);
        $this->assertStringContainsString('href="'.route('tracking.campus', $this->candijay).'"', $panel);
        $this->assertMatchesRegularExpression(
            '~Balilihan.*1 of 10 services completed, 9 to go.*value="10".*Behind pace.*Quiet.*Candijay.*No target set for this school year~s',
            $panel,
        );
        $this->assertStringNotContainsString('of 40', $panel); // the university figure is the tile's
    }

    public function test_president_panel_shows_with_only_a_university_target(): void
    {
        $this->target(40);

        $panel = $this->panel($this->dashboard(User::factory()->president()->create()));

        $this->assertStringContainsString('Balilihan', $panel);
        $this->assertStringNotContainsString('No targets set', $panel);
    }

    public function test_president_panel_says_when_no_targets_are_set(): void
    {
        $this->target(5, $this->balilihan, $this->ccis); // a department share alone is not a university or campus target

        $panel = $this->panel($this->dashboard(User::factory()->president()->create()));

        $this->assertStringContainsString("No targets set for SY 2026\u{2013}2027", $panel);
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('targets.index'), '~').'" class="btn[^"]*">.*Set targets~s', $panel);
        $this->assertStringNotContainsString('Balilihan', $panel);
    }

    public function test_president_panel_says_when_there_is_no_school_year(): void
    {
        $this->year->delete();

        $panel = $this->panel($this->dashboard(User::factory()->president()->create()));

        $this->assertStringContainsString('No school year set yet', $panel);
        $this->assertStringContainsString('href="'.route('targets.index').'"', $panel);
        $this->assertStringNotContainsString('SY 20', $panel);
    }

    public function test_president_panel_says_when_no_school_year_is_current(): void
    {
        $this->travelTo('2027-08-11 09:00:00');

        $panel = $this->panel($this->dashboard(User::factory()->president()->create()));

        $this->assertStringContainsString('No current school year', $panel);
        $this->assertStringNotContainsString('No school year set yet', $panel);
        $this->assertMatchesRegularExpression('~href="'.preg_quote(route('targets.index'), '~').'" class="btn[^"]*">.*Add the next school year~s', $panel);
    }

    public function test_the_calendar_year_picker_does_not_change_the_panel(): void
    {
        $this->target(10, $this->balilihan);
        $this->completed(2);
        $this->completed(3, ended: '2025-03-01');
        $president = User::factory()->president()->create();

        $panel = $this->panel($this->dashboard($president, ['year' => 2025]));

        $this->assertStringContainsString("Campus targets, SY 2026\u{2013}2027", $panel);
        $this->assertStringContainsString('2 of 10 services completed, 8 to go', $panel);
        $this->assertSame($this->panel($this->dashboard($president)), $panel);
    }

    public function test_campus_dashboards_have_no_panel(): void
    {
        $this->target(10, $this->balilihan);

        foreach ([User::factory()->extensionDirector($this->balilihan)->create(), User::factory()->departmentUploader($this->ccis)->create()] as $user) {
            $this->assertSame('', $this->panel($this->dashboard($user)));
        }
    }
}
