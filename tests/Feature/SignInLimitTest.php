<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SignInLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['extrack.sign_in' => ['attempts' => 3, 'attempts_per_address' => 6, 'wait_minutes' => 5]]);
    }

    private function attempt(string $email, string $password = 'wrong', array $server = []): TestResponse
    {
        return $this->withServerVariables($server)->from('/login')->post('/login', ['email' => $email, 'password' => $password]);
    }

    public function test_too_many_wrong_passwords_lock_the_account_for_a_while(): void
    {
        $user = User::factory()->president()->create(['email' => 'pat@example.com']);

        foreach (range(1, 3) as $i) {
            $this->attempt('pat@example.com')->assertSessionHasErrors(['email' => "These details don't match an active account."]);
        }

        // Even the right password waits, and a different spelling of the email is the same account.
        $this->attempt('PAT@example.com', 'password')
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 5 minutes.']);
        $this->assertGuest();

        $this->travel(6)->minutes();
        $this->attempt('pat@example.com', 'password')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_signing_in_clears_the_count(): void
    {
        User::factory()->president()->create(['email' => 'pat@example.com']);

        $this->attempt('pat@example.com');
        $this->attempt('pat@example.com');
        $this->attempt('pat@example.com', 'password')->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->attempt('pat@example.com');
        $this->attempt('pat@example.com');
        $this->attempt('pat@example.com', 'password')->assertRedirect('/dashboard');
    }

    public function test_one_computer_cannot_try_many_accounts(): void
    {
        foreach (range(1, 6) as $i) {
            $this->attempt("person{$i}@example.com");
        }

        $this->attempt('person7@example.com')
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 5 minutes.']);
    }

    public function test_another_computer_is_not_locked_out(): void
    {
        User::factory()->president()->create(['email' => 'pat@example.com']);
        foreach (range(1, 4) as $i) {
            $this->attempt('pat@example.com');
        }

        $this->attempt('pat@example.com', 'password', ['REMOTE_ADDR' => '10.0.0.9'])->assertRedirect('/dashboard');
    }

    public function test_without_a_trusted_proxy_a_made_up_address_does_not_help(): void
    {
        config(['trustedproxy.proxies' => null]);
        User::factory()->president()->create(['email' => 'pat@example.com']);

        foreach (range(1, 3) as $i) {
            $this->attempt('pat@example.com', 'wrong', ['HTTP_X_FORWARDED_FOR' => "10.0.0.{$i}"]);
        }

        $this->attempt('pat@example.com', 'password', ['HTTP_X_FORWARDED_FOR' => '10.0.0.99'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Try again in 5 minutes.']);
    }
}
