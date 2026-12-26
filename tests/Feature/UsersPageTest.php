<?php

namespace Tests\Feature;

use App\Actions\Users\SetUserActive;
use App\Actions\Users\UpdateUser;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UsersPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_president_manages_users(): void
    {
        $campus = Campus::factory()->create();

        $this->actingAs(User::factory()->extensionDirector($campus)->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->campusDirector($campus)->create())->get('/users')->assertForbidden();
        $this->actingAs(User::factory()->president()->create(['name' => 'Boss']))->get('/users')->assertOk()->assertSee('Boss');
    }

    public function test_users_list_shows_ten_a_page_and_keeps_the_rest_on_later_pages(): void
    {
        $president = User::factory()->president()->create(['name' => 'Aaron Boss']);
        foreach (range(1, 11) as $i) {
            User::factory()->campusDirector(Campus::factory()->create())->create(['name' => sprintf('Person %02d', $i)]);
        }

        $first = $this->actingAs($president)->get('/users')->assertOk()
            ->assertSee('Aaron Boss')->assertSee('Showing 1 to 10 of 12')->assertDontSee('Person 10')
            ->assertSee('page=2', false);
        $this->assertCount(10, $first->viewData('users'));

        $this->get('/users?page=2')->assertOk()->assertSee('Person 10')->assertSee('Person 11')->assertDontSee('Person 09');
    }

    public function test_president_cannot_deactivate_self(): void
    {
        $president = User::factory()->president()->create();

        $this->actingAs($president)->patch("/users/{$president->id}/active", ['is_active' => 0])
            ->assertForbidden();

        $this->assertTrue($president->fresh()->is_active);
    }

    public function test_president_account_is_not_editable_from_the_users_page(): void
    {
        $president = User::factory()->president()->create(['name' => 'Boss']);

        $this->actingAs($president)->get("/users/{$president->id}/edit")->assertForbidden();
        $this->put("/users/{$president->id}", ['name' => 'Renamed Boss', 'role' => 'campus_director', 'campus_id' => Campus::factory()->create()->id])
            ->assertForbidden();
        $this->assertSame(Role::President, $president->fresh()->role);
        $this->assertSame('Boss', $president->fresh()->name);
    }

    public function test_last_user_manager_cannot_be_demoted_or_deactivated(): void
    {
        // Only reachable outside the UI now (the policy keeps the President out of it), so the actions' own guard is tested directly.
        $campus = Campus::factory()->create();
        $a = User::factory()->president()->create();
        $outsider = User::factory()->extensionDirector($campus)->create();
        $message = 'At least one active user must be able to manage users.';

        try {
            app(UpdateUser::class)->handle($outsider, $a, ['name' => $a->name, 'role' => 'campus_director', 'campus_id' => $campus->id]);
            $this->fail('Demotion of the last manager was allowed.');
        } catch (ValidationException $e) {
            $this->assertSame($message, $e->errors()['role'][0]);
        }

        try {
            app(SetUserActive::class)->handle($outsider, $a, false);
            $this->fail('Deactivation of the last manager was allowed.');
        } catch (ValidationException $e) {
            $this->assertSame($message, $e->errors()['is_active'][0]);
        }

        $this->assertSame(Role::President, $a->fresh()->role);
        $this->assertTrue($a->fresh()->is_active);
    }

    public function test_invite_shows_url_and_activity_is_logged(): void
    {
        $president = User::factory()->president()->create();
        $campus = Campus::factory()->create();

        $this->actingAs($president)->post('/users', [
            'name' => 'Dir', 'email' => 'dir@example.com', 'role' => 'campus_director', 'campus_id' => $campus->id,
        ])->assertRedirect('/users')->assertSessionHas('invite_url');

        $this->get('/users')->assertSee('/invites/', false)->assertSee('Copy');
        $this->assertDatabaseHas('activity_log', ['action' => 'user_invited']);
    }

    public function test_update_and_toggle_active_are_logged(): void
    {
        $president = User::factory()->president()->create();
        $campus = Campus::factory()->create();
        $other = User::factory()->extensionDirector($campus)->create();

        $this->actingAs($president)->put("/users/{$other->id}", [
            'name' => 'Renamed', 'role' => 'campus_director', 'campus_id' => $campus->id,
        ])->assertRedirect('/users');
        $this->assertSame('Renamed', $other->fresh()->name);

        $this->patch("/users/{$other->id}/active", ['is_active' => 0])->assertRedirect('/users');
        $this->assertFalse($other->fresh()->is_active);
        $this->patch("/users/{$other->id}/active", ['is_active' => 1])->assertRedirect('/users');

        foreach (['user_updated', 'user_deactivated', 'user_reactivated'] as $a) {
            $this->assertTrue(ActivityLog::where('action', $a)->exists(), $a);
        }
    }
}
