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
use Illuminate\Support\Js;
use Tests\TestCase;

class DepartmentTargetsTest extends TestCase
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
        $this->director = User::factory()->extensionDirector($this->balilihan)->create(['name' => 'Ana Cruz']);
    }

    public function test_sidebar_links_the_extension_director_to_their_own_campus_department_targets(): void
    {
        $link = 'href="'.route('department_targets.edit', $this->balilihan).'"';

        $this->actingAs($this->director)->get('/dashboard')->assertOk()->assertSee($link, false)->assertSee('Department targets');
        $this->page()->assertSee($link.' class="nav-item is-active"', false);

        foreach ([$this->president, User::factory()->campusDirector($this->balilihan)->create()] as $other) {
            $this->actingAs($other)->get('/dashboard')->assertOk()->assertDontSee($link, false);
        }
    }

    public function test_a_hidden_department_is_left_out_of_the_even_split(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 6, $this->cte->id => 6])->assertSessionHasNoErrors();
        $this->cte->update(['is_hidden' => true]);

        $this->page()->assertOk()->assertSeeInOrder(['CCIS', 'CTE', 'hidden'])
            ->assertSee('skip: '.Js::from([false, true])->toHtml(), false);
    }

    private function campusShare(?int $number): void
    {
        $this->actingAs($this->president)->put(route('targets.update', $this->year), [
            'university' => 100, 'shares' => [$this->balilihan->id => $number],
        ])->assertSessionHasNoErrors();
    }

    private function save(array $shares, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->director)
            ->put(route('department_targets.update', [$this->balilihan, $this->year]), ['shares' => $shares]);
    }

    private function page(?User $as = null)
    {
        return $this->actingAs($as ?? $this->director)
            ->get(route('department_targets.edit', [$this->balilihan, 'school_year' => $this->year->id]));
    }

    private function target(Department $department): ?Target
    {
        return Target::where('school_year_id', $this->year->id)->where('department_id', $department->id)->first();
    }

    private function unassigned(int $number): string
    {
        return '<dd data-figure="unassigned" x-text="Math.max(unassigned, 0)">'.$number.'</dd>';
    }

    /** Without the split's Alpine component, its bindings would be read against the page's own and fail. */
    private function assertNoSplitScripting(string $html): void
    {
        preg_match('/<section id="targets-form".*?<\/section>/s', $html, $section);

        $this->assertNotEmpty($section);
        $this->assertDoesNotMatchRegularExpression('/\sx-(data|text|bind|model|on|show)\b/', $section[0]);
    }

    public function test_extension_director_divides_the_campus_target(): void
    {
        $this->campusShare(17);

        $this->page()->assertOk()
            ->assertSee("SY 2026\u{2013}2027: Balilihan campus target")
            ->assertSee('set by the University President')
            ->assertSeeInOrder(['Split evenly', 'CCIS', 'CTE', 'Save department targets'])
            ->assertSee('action="'.route('department_targets.update', [$this->balilihan, $this->year]).'"', false)
            ->assertSee('for="share-'.$this->ccis->id.'"', false)
            ->assertSee('x-data="targetSplit(', false);

        $this->save([$this->ccis->id => '9', $this->cte->id => '8'])
            ->assertRedirect(route('department_targets.edit', [$this->balilihan, 'school_year' => $this->year->id]).'#targets-form')
            ->assertSessionHasNoErrors();

        foreach ([[$this->ccis, 9], [$this->cte, 8]] as [$department, $number]) {
            $row = $this->target($department);
            $this->assertSame($number, $row->services_target);
            $this->assertSame($this->balilihan->id, (int) $row->campus_id);
            $this->assertSame($this->director->id, (int) $row->set_by);
        }

        $this->page()
            ->assertSeeInOrder(['CCIS', 'value="9"', 'CTE', 'value="8"'], false)
            ->assertSee($this->unassigned(0), false)
            ->assertSee('data-mismatch hidden', false)
            ->assertSee('data-dirty="false"', false)
            ->assertSee('Saved today at 9:00 AM by Ana Cruz');

        $this->assertSame(2, ActivityLog::where('action', 'department_target_set')->count());
        $this->assertSame(
            ['school_year' => "SY 2026\u{2013}2027", 'campus' => 'Balilihan', 'department' => 'CCIS', 'from' => null, 'to' => 9],
            ActivityLog::where('action', 'department_target_set')->oldest('id')->first()->getAttribute('changes'),
        );

        // Saving the same numbers again writes nothing; a blank removes that department's number.
        $this->save([$this->ccis->id => 9, $this->cte->id => 8]);
        $this->assertSame(2, ActivityLog::where('action', 'department_target_set')->count());
        $this->save([$this->ccis->id => 9, $this->cte->id => '']);
        $this->assertNull($this->target($this->cte));

        $this->actingAs($this->president)->get(route('activity.index'))->assertOk()
            ->assertSee("Set CCIS's target for SY 2026\u{2013}2027 to 9 services.")
            ->assertSee("Removed CTE's target for SY 2026\u{2013}2027 (was 8 services).")
            ->assertSee('CCIS target')
            ->assertDontSee('Target #');
    }

    public function test_a_removal_only_save_still_counts_as_saved(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 9, $this->cte->id => 8]);
        $successor = User::factory()->extensionDirector($this->balilihan)->create(['name' => 'Ben Reyes']);

        $this->travelTo('2026-12-26 11:00:00');
        $this->save([$this->ccis->id => 9, $this->cte->id => ''], $successor);

        $this->page()->assertSee('Saved today at 11:00 AM by Ben Reyes');
    }

    public function test_clearing_shares_deletes_their_rows(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 9, $this->cte->id => 8]);

        // The first row, by id: a removal-only save must not write it back.
        $this->save([$this->ccis->id => '', $this->cte->id => 8])->assertSessionHasNoErrors();

        $this->assertNull($this->target($this->ccis));
        $this->assertSame(8, $this->target($this->cte)->services_target);

        $this->save([$this->ccis->id => 9]);
        $this->save([$this->ccis->id => '', $this->cte->id => ''])->assertSessionHasNoErrors();

        $this->assertSame(0, Target::whereNotNull('department_id')->count());
        $this->page()->assertOk()->assertDontSee('Saved today')->assertDontSee('Saved 2');
    }

    public function test_form_is_closed_until_the_president_sets_the_campus_share(): void
    {
        $this->page()->assertOk()
            ->assertSee("The University President has not set Balilihan's target for SY 2026\u{2013}2027 yet.", false)
            ->assertDontSee('Save department targets')
            ->assertDontSee('name="shares', false);

        $this->save([$this->ccis->id => 5])->assertSessionHasErrors('shares');
        $this->assertSame(0, Target::count());
    }

    public function test_without_a_school_year_the_page_says_so(): void
    {
        $this->year->delete();

        $this->actingAs($this->director)->get(route('department_targets.edit', $this->balilihan))
            ->assertOk()->assertSee('No school year set yet');
    }

    public function test_mismatch_warns_and_still_saves(): void
    {
        $this->campusShare(17);

        $this->save([$this->ccis->id => 9, $this->cte->id => 5])->assertSessionHasNoErrors();

        $this->assertSame(5, $this->target($this->cte)->services_target);
        $this->page()
            ->assertSee($this->unassigned(3), false)
            ->assertSee('The department shares add up to 14, 3 less than the campus target.')
            ->assertDontSee('data-mismatch hidden', false);

        // A campus share of 0 is a target too.
        $this->campusShare(0);
        $this->page()->assertSee('The department shares add up to 14, 14 more than the campus target.');
    }

    public function test_split_evenly_is_disabled_without_a_total(): void
    {
        $this->campusShare(0);
        $this->page()->assertSee('x-bind:disabled="! canSplit" x-cloak disabled>Split evenly', false);

        $this->campusShare(17);
        $this->page()->assertSee('x-bind:disabled="! canSplit" x-cloak>Split evenly', false);

        $this->actingAs($this->president)
            ->get(route('targets.index', ['school_year' => SchoolYear::factory()->create(['starts_on' => '2027-08-11'])->id]))
            ->assertSee('x-bind:disabled="! canSplit" x-cloak disabled>Split evenly', false);
    }

    public function test_another_campus_extension_director_is_refused(): void
    {
        $this->campusShare(17);
        $other = User::factory()->extensionDirector($this->bilar)->create();

        $this->page($other)->assertNotFound();
        $this->save([$this->ccis->id => 5], $other)->assertForbidden();

        $this->assertNull($this->target($this->ccis));
    }

    public function test_department_uploader_and_campus_director_cannot_save(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 9]);
        $others = [
            User::factory()->departmentUploader($this->ccis)->create(),
            User::factory()->campusDirector($this->balilihan)->create(),
            $this->president,
        ];

        foreach ($others as $user) {
            $this->save([$this->ccis->id => 1], $user)->assertForbidden();

            // Read-only: the numbers, without the means to change them.
            $response = $this->page($user)->assertOk()
                ->assertSeeInOrder(['CCIS', '<span class="share-number">9</span>', 'CTE', '<span class="share-number">No target</span>'], false)
                ->assertSee('<dd data-figure="unassigned">8</dd>', false)
                ->assertDontSee('data-mismatch hidden', false)
                ->assertSee('The department shares add up to 9, 8 less than the campus target.')
                ->assertDontSee('name="shares', false)
                ->assertDontSee('Split evenly')
                ->assertDontSee('Save department targets')
                ->assertDontSee('class="save-bar"', false);
            $this->assertNoSplitScripting($response->getContent());
        }

        $this->assertSame(9, $this->target($this->ccis)->services_target);

        // Balanced shares: no warning.
        $this->save([$this->cte->id => 8]);
        foreach ($others as $user) {
            $response = $this->page($user)->assertOk()
                ->assertSee('<dd data-figure="unassigned">0</dd>', false)
                ->assertSee('data-mismatch hidden', false);
            $this->assertNoSplitScripting($response->getContent());
        }
    }

    public function test_department_of_another_campus_is_rejected(): void
    {
        $this->campusShare(17);
        $foreign = Department::factory()->for($this->bilar)->create();
        DatabaseNotification::query()->delete();

        $this->save([$this->ccis->id => 5, $foreign->id => 5])->assertSessionHasErrors('shares');
        $this->save(['abc' => 5])->assertSessionHasErrors('shares');
        foreach (['-1', '10000', 'abc', '1.5'] as $bad) {
            $this->save([$this->ccis->id => $bad])->assertSessionHasErrors('shares.'.$this->ccis->id);
        }

        $this->assertSame(0, Target::whereNotNull('department_id')->count());
        $this->assertSame(0, ActivityLog::where('action', 'department_target_set')->count());
    }

    public function test_hidden_department_with_a_target_still_shows_and_can_be_cleared(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 9, $this->cte->id => 8]);
        $this->cte->update(['is_hidden' => true]);
        $untouched = Department::factory()->for($this->balilihan)->hidden()->create(['code' => 'OLD']);

        $this->page()
            ->assertSeeInOrder(['CCIS', 'CTE', '<span class="chip">hidden</span>', 'value="8"'], false)
            ->assertDontSee('OLD');
        $this->save([$untouched->id => 3])->assertSessionHasErrors('shares');

        $this->save([$this->ccis->id => 17, $this->cte->id => ''])->assertSessionHasNoErrors();

        $this->assertNull($this->target($this->cte));
        $this->page()->assertDontSee('CTE');
    }

    public function test_only_that_department_uploaders_are_notified(): void
    {
        $this->campusShare(17);
        $uploader = User::factory()->departmentUploader($this->ccis)->create();
        $inactive = User::factory()->departmentUploader($this->ccis)->inactive()->create();
        $other = User::factory()->departmentUploader($this->cte)->create();
        DatabaseNotification::query()->delete();

        $this->save([$this->ccis->id => 5]);

        $this->assertSame(1, DatabaseNotification::count());
        $this->assertSame([
            'message' => "CCIS's target for SY 2026\u{2013}2027 is now 5 services.",
            'url' => '/campuses/'.$this->balilihan->id.'/targets?school_year='.$this->year->id,
        ], $uploader->notifications()->first()->data);
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());

        DatabaseNotification::query()->delete();
        $this->save([$this->ccis->id => '']);
        $this->assertNull($this->target($this->ccis));
        $this->assertSame(
            "CCIS no longer has a target for SY 2026\u{2013}2027.",
            $uploader->notifications()->first()->data['message'],
        );
    }

    public function test_changing_the_campus_share_keeps_department_numbers(): void
    {
        $this->campusShare(17);
        $this->save([$this->ccis->id => 9, $this->cte->id => 8]);

        $this->campusShare(20);
        $this->assertSame(9, $this->target($this->ccis)->services_target);
        $this->assertSame(8, $this->target($this->cte)->services_target);
        $this->page()->assertSee('The department shares add up to 17, 3 less than the campus target.');

        $this->campusShare(null);
        $this->assertSame(2, Target::whereNotNull('department_id')->count());
    }
}
