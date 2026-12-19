<?php

namespace Tests\Feature;

use App\Actions\Users\HandOverPresidency;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresidentTest extends TestCase
{
    use RefreshDatabase;

    private function activePresidents(): int
    {
        return User::where('role', Role::President->value)->where('is_active', true)->count();
    }

    public function test_users_pages_never_offer_or_accept_president(): void
    {
        $president = User::factory()->president()->create();
        $campus = Campus::factory()->create();
        $uploader = User::factory()->extensionDirector($campus)->create();

        $this->actingAs($president)->get('/users/create')->assertOk()->assertDontSee('value="president"', false);
        $this->get("/users/{$uploader->id}/edit")->assertOk()->assertDontSee('value="president"', false);

        $this->post('/users', ['name' => 'P', 'email' => 'p@example.com', 'role' => 'president'])->assertSessionHasErrors('role');
        $this->put("/users/{$uploader->id}", ['name' => 'X', 'role' => 'president'])->assertSessionHasErrors('role');
        $this->assertSame(Role::ExtensionDirector, $uploader->fresh()->role);
        $this->assertSame(1, $this->activePresidents());
    }

    public function test_president_account_cannot_be_updated_or_toggled_from_the_ui(): void
    {
        $actor = User::factory()->extensionDirector(Campus::factory()->create())->create();
        $president = User::factory()->president()->create(['name' => 'Ana Reyes']);

        // Even an account that holds manage_users cannot touch it; the actor here proves the policy, not the role.
        $this->actingAs($president)->get("/users/{$president->id}/edit")->assertForbidden();
        $this->put("/users/{$president->id}", ['name' => 'Renamed', 'role' => 'campus_director', 'campus_id' => 1])->assertForbidden();
        $this->patch("/users/{$president->id}/active", ['is_active' => 0])->assertForbidden();

        $this->assertFalse(auth()->user()->can('update', $president));
        $this->assertFalse($actor->can('setActive', $president));

        $this->get('/users')->assertOk()->assertSee('Changed by IT with the handover command');
        $this->assertSame('Ana Reyes', $president->fresh()->name);
        $this->assertSame(1, $this->activePresidents());
    }

    public function test_command_promotes_existing_user_and_switches_off_the_old_president(): void
    {
        $old = User::factory()->president()->create(['name' => 'Ana Reyes']);
        $campus = Campus::factory()->create();
        $new = User::factory()->campusDirector($campus)->inactive()->create(['name' => 'Ben Cruz', 'email' => 'ben@example.test']);

        $this->artisan('extrack:president', ['email' => 'ben@example.test', '--force' => true])
            ->expectsOutputToContain('Ben Cruz is now the University President.')->assertSuccessful();

        $new->refresh();
        $this->assertSame(Role::President, $new->role);
        $this->assertNull($new->campus_id);
        $this->assertTrue($new->is_active);
        $this->assertFalse($old->fresh()->is_active);
        $this->assertSame(Role::President, $old->fresh()->role);
        $this->assertSame(1, $this->activePresidents());

        $log = ActivityLog::where('action', 'president_changed')->sole();
        $this->assertNull($log->user_id);
        $this->assertSame($new->id, $log->subject_id);
        $this->assertSame(['from' => ['Ana Reyes'], 'to' => 'Ben Cruz'], $log->changes);

        $page = $this->actingAs($new)->get('/activity')->assertOk();
        $page->assertSee('Server command')->assertSee('Made University President (handed over from Ana Reyes).');
    }

    public function test_command_creates_and_invites_a_new_president(): void
    {
        $old = User::factory()->president()->create(['name' => 'Ana Reyes']);

        $this->artisan('extrack:president', ['email' => 'new@example.test', '--name' => 'Cara Lim', '--force' => true])
            ->expectsOutputToContain('/invites/')->assertSuccessful();

        $new = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame(Role::President, $new->role);
        $this->assertNull($new->password);
        $this->assertTrue($new->is_active);
        $this->assertFalse($old->fresh()->is_active);
        $this->assertSame(1, $this->activePresidents());
    }

    public function test_command_refuses_unknown_email_without_name_and_does_nothing_if_declined(): void
    {
        $old = User::factory()->president()->create();

        $this->artisan('extrack:president', ['email' => 'nobody@example.test', '--force' => true])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'nobody@example.test']);

        $other = User::factory()->extensionDirector(Campus::factory()->create())->create(['email' => 'o@example.test']);
        $this->artisan('extrack:president', ['email' => 'o@example.test'])->expectsConfirmation('Continue?', 'no')->assertFailed();

        $this->assertSame(Role::ExtensionDirector, $other->fresh()->role);
        $this->assertTrue($old->fresh()->is_active);
        $this->assertSame(1, $this->activePresidents());
    }

    public function test_handing_over_to_the_current_president_changes_nothing_else(): void
    {
        $president = User::factory()->president()->create(['email' => 'p@example.test']);

        app(HandOverPresidency::class)->handle('p@example.test', null);

        $this->assertTrue($president->fresh()->is_active);
        $this->assertSame(1, $this->activePresidents());
    }

    public function test_command_leaves_the_sole_president_alone_and_rejects_a_malformed_email(): void
    {
        User::factory()->president()->create(['name' => 'Ana Reyes', 'email' => 'p@example.test']);

        $this->artisan('extrack:president', ['email' => 'p@example.test', '--force' => true])
            ->expectsOutputToContain('Ana Reyes is already the University President. Nothing was changed.')->assertSuccessful();
        $this->artisan('extrack:president', ['email' => 'not-an-email', '--name' => 'X', '--force' => true])->assertFailed();

        $this->assertSame(0, ActivityLog::count());
        $this->assertSame(1, User::count());
    }
}
