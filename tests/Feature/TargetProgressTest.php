<?php

namespace Tests\Feature;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\Target;
use App\Models\User;
use App\Services\Progress;
use App\Services\TargetProgress;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ServiceFixtures;
use Tests\TestCase;

class TargetProgressTest extends TestCase
{
    use RefreshDatabase, ServiceFixtures;

    private SchoolYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReferenceData();
        // 11 Aug 2026 to 10 Aug 2027, 365 days; today is 182 days in.
        $this->year = SchoolYear::create(['starts_on' => '2026-08-11']);
        $this->travelTo(CarbonImmutable::parse('2027-02-09 09:00', 'Asia/Manila'));
    }

    private function published(Campus $campus, string $end, ?Department $department = null): Service
    {
        return $this->completeService($campus, ServiceState::Published, [
            'end_date' => $end,
            'department_id' => $department?->id,
        ]);
    }

    private function target(?Campus $campus, int $number, ?Department $department = null, ?SchoolYear $year = null): void
    {
        Target::create([
            'school_year_id' => ($year ?? $this->year)->id,
            'campus_id' => $campus?->id,
            'department_id' => $department?->id,
            'services_target' => $number,
        ]);
    }

    private function progress(): TargetProgress
    {
        return new TargetProgress;
    }

    public function test_counts_only_published_records_inside_the_school_year(): void
    {
        $this->published($this->balilihan, '2026-08-11'); // first day
        $this->published($this->balilihan, '2027-08-10'); // last day
        $this->published($this->calape, '2026-09-01');
        $this->published($this->balilihan, '2026-08-10');
        $this->published($this->balilihan, '2027-08-11');
        $this->completeService($this->balilihan, ServiceState::Draft, ['end_date' => '2026-09-01']);
        $this->published($this->balilihan, '2026-09-01')->delete();
        $this->target(null, 10);
        $this->target($this->balilihan, 4);

        $campuses = $this->progress()->campuses($this->year);

        $this->assertSame([$this->balilihan->id, $this->calape->id], array_keys($campuses));
        $this->assertSame(2, $campuses[$this->balilihan->id]->done);
        $this->assertSame(4, $campuses[$this->balilihan->id]->target);
        $this->assertSame(1, $campuses[$this->calape->id]->done);
        $this->assertNull($campuses[$this->calape->id]->target);
        $this->assertSame(2, $this->progress()->campus($this->year, $this->balilihan)->done);

        $university = $this->progress()->university($this->year);
        $this->assertSame(3, $university->done);
        $this->assertSame(10, $university->target);

        $this->assertSame('2027-08-10', $this->progress()->latestEnd($this->year, $this->balilihan)->toDateString());
        $this->assertSame('2026-09-01', $this->progress()->latestEnd($this->year, $this->calape)->toDateString());
    }

    public function test_campuses_takes_no_more_queries_for_more_campuses(): void
    {
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->progress()->campuses($this->year);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $before = $count();
        Campus::create(['name' => 'Candijay', 'municipality' => 'Candijay', 'code' => 'CAN']);

        $this->assertSame($before, $count());
    }

    public function test_line_copy(): void
    {
        $this->assertSame('7 of 20 services completed, 13 to go', (new Progress(7, 20, false, false))->line());
        $this->assertSame('22 of 20 services completed. Target met.', (new Progress(22, 20, false, false))->line());
        $this->assertSame('No target set for this school year', (new Progress(7, null, false, false))->line());
        $this->assertSame('1 of 1 service completed. Target met.', (new Progress(1, 1, false, false))->line());
        $this->assertSame('0 of 1 service completed, 1 to go', (new Progress(0, 1, false, false))->line());
    }

    public function test_left_met_and_percent(): void
    {
        $part = new Progress(7, 20, false, false);
        $this->assertSame([13, false, 35], [$part->left(), $part->met(), $part->percent()]);

        $over = new Progress(22, 20, false, false);
        $this->assertSame([0, true, 100], [$over->left(), $over->met(), $over->percent()]);

        $none = new Progress(7, null, false, false);
        $this->assertSame([0, false, 0], [$none->left(), $none->met(), $none->percent()]);

        $zero = new Progress(0, 0, false, false);
        $this->assertSame([0, true, 100], [$zero->left(), $zero->met(), $zero->percent()]);
    }

    public function test_behind_pace_in_the_current_year(): void
    {
        // floor(20 x 182 / 365) = 9
        $this->target($this->balilihan, 20);
        $this->target($this->calape, 20);
        foreach (range(1, 9) as $i) {
            $this->published($this->balilihan, '2027-02-01');
        }
        foreach (range(1, 8) as $i) {
            $this->published($this->calape, '2027-02-01');
        }

        $campuses = $this->progress()->campuses($this->year);

        $this->assertFalse($campuses[$this->balilihan->id]->behind);
        $this->assertTrue($campuses[$this->calape->id]->behind);
    }

    public function test_behind_in_a_finished_year_means_target_not_met(): void
    {
        $finished = SchoolYear::create(['starts_on' => '2025-08-11']);
        $this->target($this->balilihan, 1, year: $finished);
        $this->target($this->calape, 2, year: $finished);
        $this->published($this->balilihan, '2025-09-01');
        $this->published($this->calape, '2025-09-01');

        $campuses = $this->progress()->campuses($finished);

        $this->assertFalse($campuses[$this->balilihan->id]->behind);
        $this->assertTrue($campuses[$this->calape->id]->behind);
    }

    public function test_never_behind_without_a_target_or_before_the_year_starts(): void
    {
        $next = SchoolYear::create(['starts_on' => '2027-08-11']);
        $this->target($this->balilihan, 20, year: $next);

        $this->assertFalse($this->progress()->campus($this->year, $this->balilihan)->behind);
        $this->assertFalse($this->progress()->campus($next, $this->balilihan)->behind);
        $this->assertFalse($this->progress()->campus($next, $this->balilihan)->quiet);
    }

    public function test_quiet_after_sixty_days_without_a_completed_service(): void
    {
        $candijay = Campus::create(['name' => 'Candijay', 'municipality' => 'Candijay', 'code' => 'CAN']);
        $this->published($this->balilihan, '2026-12-10'); // 61 days ago
        $this->published($this->balilihan, '2027-03-01'); // not ended yet
        $this->published($this->calape, '2026-12-11'); // 60 days ago
        $this->published($candijay, '2027-02-09'); // today

        $campuses = $this->progress()->campuses($this->year);

        $this->assertTrue($campuses[$this->balilihan->id]->quiet);
        $this->assertFalse($campuses[$this->calape->id]->quiet);
        $this->assertFalse($campuses[$candijay->id]->quiet);
        $this->assertFalse($this->progress()->university($this->year)->quiet);

        config(['extrack.tracking.quiet_days' => 30]);
        $this->assertTrue($this->progress()->campus($this->year, $this->calape)->quiet);

        $finished = SchoolYear::create(['starts_on' => '2025-08-11']);
        $this->assertFalse($this->progress()->campus($finished, $this->balilihan)->quiet);
    }

    public function test_a_service_of_the_previous_year_still_counts_as_recent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-20 09:00', 'Asia/Manila'));
        $this->published($this->balilihan, '2026-08-01');

        $progress = $this->progress()->campus($this->year, $this->balilihan);

        $this->assertSame(0, $progress->done);
        $this->assertFalse($progress->quiet);
    }

    public function test_department_progress_and_unassigned(): void
    {
        $base = $this->baseDepartment();
        $hiddenWithTarget = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'HT', 'name' => 'Hidden target', 'is_hidden' => true]);
        $hiddenWithRecord = Department::create(['campus_id' => $this->balilihan->id, 'code' => 'HR', 'name' => 'Hidden record', 'is_hidden' => true]);
        Department::create(['campus_id' => $this->balilihan->id, 'code' => 'HX', 'name' => 'Hidden empty', 'is_hidden' => true]);
        $elsewhere = Department::create(['campus_id' => $this->calape->id, 'code' => 'EL', 'name' => 'Elsewhere']);

        $this->target($this->balilihan, 10);
        $this->target($this->balilihan, 5, $base);
        $this->target($this->balilihan, 2, $hiddenWithTarget);
        foreach (['2027-01-05', '2027-01-06', '2027-01-07'] as $end) {
            $this->published($this->balilihan, $end, $base);
        }
        $this->published($this->balilihan, '2026-09-01', $hiddenWithRecord);
        $this->published($this->balilihan, '2027-02-01');
        $this->published($this->calape, '2027-02-01', $elsewhere);

        $departments = $this->progress()->departments($this->year, $this->balilihan);

        $this->assertSame([$base->id, $hiddenWithRecord->id, $hiddenWithTarget->id, ''], array_keys($departments));
        $this->assertSame('3 of 5 services completed, 2 to go', $departments[$base->id]->line());
        $this->assertSame(1, $departments[$hiddenWithRecord->id]->done);
        $this->assertSame(0, $departments[$hiddenWithTarget->id]->done);
        $this->assertSame(2, $departments[$hiddenWithTarget->id]->target);
        $this->assertSame(1, $departments['']->done);
        $this->assertNull($departments['']->target);
        $this->assertFalse($departments['']->quiet);

        // The record with no department counts for the campus, and the department rows are not the campus's row.
        $campus = $this->progress()->campus($this->year, $this->balilihan);
        $this->assertSame([5, 10], [$campus->done, $campus->target]);

        $one = $this->progress()->department($this->year, $base);
        $this->assertSame([3, 5, false, false], [$one->done, $one->target, $one->behind, $one->quiet]);
        $this->assertSame('2027-01-07', $this->progress()->latestEnd($this->year, $this->balilihan, $base)->toDateString());
        $this->assertNull($this->progress()->latestEnd($this->year, $this->balilihan, $hiddenWithTarget));
    }

    public function test_the_targets_page_shows_what_each_campus_has_done(): void
    {
        foreach (range(1, 4) as $i) {
            $this->published($this->balilihan, '2027-01-05');
        }
        $this->published($this->calape, '2027-01-06');
        $this->target($this->balilihan, 17);

        $this->actingAs(User::factory()->president()->create())
            ->get(route('targets.index'))
            ->assertOk()
            ->assertSeeInOrder(['Completed so far', '<dd data-figure="done">5</dd>'], false)
            ->assertSeeInOrder(['Balilihan', '4 of 17', '<progress max="100" value="23"', 'Calape', '1 completed'], false)
            ->assertDontSee('1 of ');
    }
}
