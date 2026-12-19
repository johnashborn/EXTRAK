<?php

namespace Tests\Feature;

use App\Actions\Users\InviteUser;
use App\Actions\Users\MakeSignInLink;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A lost invite, an expired one, or a forgotten password: the President makes a new link, IT makes the President's. */
class SignInLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->president = User::factory()->president()->create(['email' => 'p@example.test']);
        $this->uploader = User::factory()->extensionDirector(Campus::factory()->create())->create(['name' => 'Ben Cruz']);
    }

    private function newLink(User $user): string
    {
        $this->actingAs($this->president)->post(route('users.link', $user))->assertRedirect(route('users.index'));
        $url = session('invite_url');
        $this->assertIsString($url);

        return $url;
    }

    private function setPassword(string $url, string $password = 'brand-new-pass-1')
    {
        auth()->logout();

        return $this->post($url, ['password' => $password, 'password_confirmation' => $password]);
    }

    public function test_president_makes_a_new_link_for_a_forgotten_password(): void
    {
        $url = $this->newLink($this->uploader);

        $this->assertNull($this->uploader->refresh()->password);
        $log = ActivityLog::where('action', 'sign_in_link_made')->sole();
        $this->assertSame($this->uploader->id, $log->subject_id);
        $this->get('/activity')->assertSee('Made a new sign-in link.');

        $this->setPassword($url)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->uploader);
    }

    public function test_new_link_signs_out_whoever_is_using_the_old_password(): void
    {
        $url = $this->newLink($this->uploader);

        $this->actingAs($this->uploader->fresh())->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();

        // Being signed out must not spoil the link they were told to use.
        $this->get($url)->assertOk();
    }

    public function test_only_the_newest_link_works(): void
    {
        $first = $this->newLink($this->uploader);
        $second = $this->newLink($this->uploader);

        auth()->logout();
        $this->get($first)->assertStatus(410)->assertSee('replaced by a newer one');
        $this->setPassword($first)->assertStatus(410);
        $this->get($second)->assertOk();
        $this->setPassword($second)->assertRedirect('/dashboard');

        // A used link stays dead even after the password is cleared again.
        $this->newLink($this->uploader);
        auth()->logout();
        $this->get($second)->assertStatus(410);
    }

    public function test_expired_link_says_what_to_do(): void
    {
        $url = $this->newLink($this->uploader);
        auth()->logout();
        $this->travel(config('extrack.invite_days') + 1)->days();

        $this->get($url)->assertForbidden()->assertSee('Ask the University President for a new link');
    }

    public function test_only_the_president_may_make_links_and_never_for_the_president(): void
    {
        $this->actingAs($this->uploader)->post(route('users.link', $this->uploader))->assertForbidden();
        $this->actingAs($this->president)->post(route('users.link', $this->president))->assertForbidden();

        $this->uploader->update(['is_active' => false]);
        $this->post(route('users.link', $this->uploader))->assertForbidden();
        $this->assertNotNull($this->uploader->refresh()->password);
    }

    public function test_email_can_be_corrected_until_the_account_is_first_used(): void
    {
        $campus = Campus::factory()->create();
        ['user' => $invitee, 'url' => $firstLink] = app(InviteUser::class)->handle($this->president, [
            'name' => 'New Person', 'email' => 'typo@example.test', 'role' => 'campus_director', 'campus_id' => $campus->id,
        ]);
        $data = ['name' => 'New Person', 'role' => 'campus_director', 'campus_id' => $campus->id];

        $this->actingAs($this->president)->put(route('users.update', $invitee), $data + ['email' => 'p@example.test'])->assertSessionHasErrors('email');
        $this->put(route('users.update', $invitee), $data + ['email' => 'right@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('right@example.test', $invitee->refresh()->email);

        // Whoever got the first link at the wrong address can no longer use it; the President gets a new one to send.
        $newLink = session('invite_url');
        $this->assertIsString($newLink);
        $this->get($firstLink)->assertStatus(410);
        $this->get($newLink)->assertOk();

        $before = $this->uploader->email;
        $this->put(route('users.update', $this->uploader), [
            'name' => 'Ben Cruz', 'role' => 'extension_director', 'campus_id' => $this->uploader->campus_id, 'email' => 'other@example.test',
        ])->assertSessionHasNoErrors();
        $this->assertSame($before, $this->uploader->refresh()->email);
    }

    public function test_command_gives_a_president_without_a_password_a_new_link(): void
    {
        $this->artisan('extrack:president', ['email' => 'new@example.test', '--name' => 'Cara Lim', '--force' => true])->assertSuccessful();

        // The first link was lost or expired: running it again gives another one.
        $this->artisan('extrack:president', ['email' => 'new@example.test', '--force' => true])
            ->expectsOutputToContain('/invites/')->assertSuccessful();
    }

    public function test_command_resets_a_forgotten_president_password_only_when_asked(): void
    {
        $this->artisan('extrack:president', ['email' => 'p@example.test', '--force' => true])
            ->expectsOutputToContain('Nothing was changed.')->assertSuccessful();
        $this->assertNotNull($this->president->refresh()->password);

        $this->artisan('extrack:president', ['email' => 'p@example.test', '--new-link' => true, '--force' => true])
            ->expectsOutputToContain('/invites/')->assertSuccessful();
        $this->assertNull($this->president->refresh()->password);
        $this->assertTrue($this->president->is_active);
    }

    public function test_promoting_an_account_that_never_signed_in_prints_its_link(): void
    {
        app(InviteUser::class)->handle($this->president, [
            'name' => 'Dee Yu', 'email' => 'dee@example.test', 'role' => 'campus_director', 'campus_id' => $this->uploader->campus_id,
        ]);

        $this->artisan('extrack:president', ['email' => 'dee@example.test', '--force' => true])
            ->expectsOutputToContain('/invites/')->assertSuccessful();
        $this->assertSame(Role::President, User::where('email', 'dee@example.test')->sole()->role);
    }

    public function test_new_link_ends_the_sessions_kept_in_the_database(): void
    {
        config(['session.driver' => 'database']);
        $row = fn (string $id, User $user) => ['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()];
        DB::table('sessions')->insert([$row('a', $this->uploader), $row('b', $this->uploader), $row('c', $this->president)]);

        app(MakeSignInLink::class)->handle($this->president, $this->uploader);

        $this->assertSame(['c'], DB::table('sessions')->pluck('id')->all());
    }
}
