<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Accounts are BISU accounts (an @bisu.edu.ph email); the President can let in another address for a special case,
 * with a reason that goes to the activity log.
 */
class BisuEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->president = User::factory()->president()->create();
        $this->campus = Campus::factory()->create();
    }

    private function invite(array $overrides)
    {
        return $this->actingAs($this->president)->from(route('users.create'))->post(route('users.store'), $overrides + [
            'name' => 'Dee Cruz', 'role' => 'campus_director', 'campus_id' => $this->campus->id,
        ]);
    }

    public function test_a_bisu_email_is_invited(): void
    {
        $this->invite(['email' => 'bal_584473@bisu.edu.ph'])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));
        $this->invite(['email' => 'CAL_100@BISU.EDU.PH'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'bal_584473@bisu.edu.ph']);
    }

    public function test_another_email_is_refused_with_a_clear_message(): void
    {
        foreach (['dee@gmail.com', 'dee@bisu.edu.ph.example.com', 'dee@mail.bisu.edu.ph', 'dee@notbisu.edu.ph'] as $email) {
            $this->invite(['email' => $email])
                ->assertRedirect(route('users.create'))
                ->assertSessionHasErrors(['email' => "Use the person's BISU email, ending in @bisu.edu.ph. For a special case, tick \"Not a BISU email\" and give the reason."]);
            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
    }

    public function test_a_special_case_needs_a_reason_and_the_reason_is_logged(): void
    {
        $this->invite(['email' => 'guest@partner.org', 'outside_email' => '1'])->assertSessionHasErrors('outside_reason');
        $this->assertDatabaseMissing('users', ['email' => 'guest@partner.org']);

        $this->invite(['email' => 'guest@partner.org', 'outside_email' => '1', 'outside_reason' => 'Visiting researcher with no BISU account'])
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'guest@partner.org')->firstOrFail();
        $entry = ActivityLog::where('action', 'user_invited')->where('subject_id', $user->id)->firstOrFail();
        $this->assertSame('Visiting researcher with no BISU account', $entry->changes['outside_email']);

        $this->get(route('activity.index'))->assertSee('Not a BISU email: Visiting researcher with no BISU account.');
    }

    public function test_a_bisu_email_ignores_the_special_case_box(): void
    {
        $this->invite(['email' => 'bil_1@bisu.edu.ph', 'outside_email' => '1', 'outside_reason' => 'No need'])->assertSessionHasNoErrors();

        $user = User::where('email', 'bil_1@bisu.edu.ph')->firstOrFail();
        $this->assertArrayNotHasKey('outside_email', ActivityLog::where('action', 'user_invited')->where('subject_id', $user->id)->firstOrFail()->changes);
    }

    public function test_correcting_an_unused_invite_follows_the_same_rule(): void
    {
        $this->invite(['email' => 'bal_2@bisu.edu.ph'])->assertSessionHasNoErrors();
        $user = User::where('email', 'bal_2@bisu.edu.ph')->firstOrFail();
        $base = ['name' => 'Dee Cruz', 'role' => 'campus_director', 'campus_id' => $this->campus->id];

        $this->put(route('users.update', $user), $base + ['email' => 'dee@gmail.com'])->assertSessionHasErrors('email');
        $this->assertSame('bal_2@bisu.edu.ph', $user->fresh()->email);

        $this->put(route('users.update', $user), $base + ['email' => 'dee@gmail.com', 'outside_email' => '1', 'outside_reason' => 'Uses a partner address'])
            ->assertSessionHasNoErrors();
        $this->assertSame('dee@gmail.com', $user->fresh()->email);
        $this->assertSame('Uses a partner address', ActivityLog::where('action', 'user_updated')->latest('id')->firstOrFail()->changes['outside_email']);
    }

    public function test_the_form_explains_the_rule_and_offers_the_special_case(): void
    {
        $this->actingAs($this->president)->get(route('users.create'))->assertOk()
            ->assertSee('Their BISU email, ending in @bisu.edu.ph.')
            ->assertSee('name="outside_email"', false)
            ->assertSee('name="outside_reason"', false);
    }

    public function test_the_domain_can_be_switched_off_in_config(): void
    {
        config(['extrack.email_domain' => null]);

        $this->invite(['email' => 'dee@gmail.com'])->assertSessionHasNoErrors();
    }

    public function test_the_president_command_wants_a_bisu_email_unless_told_otherwise(): void
    {
        $this->artisan('extrack:president', ['email' => 'new@gmail.com', '--name' => 'Cara Lim', '--force' => true])
            ->expectsOutputToContain('not a BISU email')->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'new@gmail.com']);

        $this->artisan('extrack:president', ['email' => 'new@gmail.com', '--name' => 'Cara Lim', '--any-email' => true, '--force' => true])
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'new@gmail.com']);

        // An account that already exists keeps its email: handing over to it needs no check.
        $this->artisan('extrack:president', ['email' => $this->president->email, '--force' => true])->assertSuccessful();
    }

    public function test_an_unchanged_outside_email_saves_without_the_special_case_box(): void
    {
        $this->invite(['email' => 'guest@partner.org', 'outside_email' => '1', 'outside_reason' => 'Visiting researcher'])
            ->assertSessionHasNoErrors();
        $user = User::where('email', 'guest@partner.org')->firstOrFail();
        $base = ['name' => 'Dee C. Cruz', 'role' => 'extension_director', 'campus_id' => $this->campus->id];

        $this->get(route('users.edit', $user))->assertOk()
            ->assertSee('name="outside_email"', false)->assertDontSee('checked', false);

        $this->put(route('users.update', $user), $base + ['email' => 'Guest@Partner.org', 'outside_reason' => ''])
            ->assertSessionHasNoErrors()->assertRedirect(route('users.index'))
            ->assertSessionHas('status', 'User updated.')->assertSessionMissing('invite_url');
        // Only the capitals differ, so it is the same email: nothing is corrected and the link sent before still stands.
        $this->assertSame('guest@partner.org', $user->fresh()->email);
        $this->assertSame(0, ActivityLog::where('action', 'sign_in_link_made')->count());
        $this->assertArrayNotHasKey('email', ActivityLog::where('action', 'user_updated')->sole()->changes);
        $this->assertSame('Dee C. Cruz', $user->fresh()->name);
        $this->assertSame('extension_director', $user->fresh()->role->value);

        $this->put(route('users.update', $user), $base + ['email' => 'guest@partner.org'])->assertSessionHasNoErrors();
    }

    public function test_changing_one_outside_email_for_another_needs_the_box_and_reason_and_logs_it(): void
    {
        $this->invite(['email' => 'guest@partner.org', 'outside_email' => '1', 'outside_reason' => 'Visiting researcher'])
            ->assertSessionHasNoErrors();
        $user = User::where('email', 'guest@partner.org')->firstOrFail();
        $base = ['name' => 'Dee Cruz', 'role' => 'campus_director', 'campus_id' => $this->campus->id];

        $this->put(route('users.update', $user), $base + ['email' => 'other@partner.org'])->assertSessionHasErrors('email');
        $this->put(route('users.update', $user), $base + ['email' => 'other@partner.org', 'outside_email' => '1'])
            ->assertSessionHasErrors('outside_reason');
        $this->assertSame('guest@partner.org', $user->fresh()->email);

        $this->put(route('users.update', $user), $base + ['email' => 'other@partner.org', 'outside_email' => '1', 'outside_reason' => 'New partner address'])
            ->assertSessionHasNoErrors();
        $this->assertSame('New partner address', ActivityLog::where('action', 'user_updated')->latest('id')->firstOrFail()->changes['outside_email']);

        // Back to a BISU account: no box, no reason.
        $this->put(route('users.update', $user), $base + ['email' => 'dee_9@bisu.edu.ph'])->assertSessionHasNoErrors();
        $this->assertSame('dee_9@bisu.edu.ph', $user->fresh()->email);
        $this->assertArrayNotHasKey('outside_email', ActivityLog::where('action', 'user_updated')->latest('id')->firstOrFail()->changes);
    }
}
