<?php

namespace App\Auth;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Slows down password guessing: a few wrong passwords for one account from one address, or many wrong ones from one
 * address, and sign-in waits. The limits are in config('extrack.sign_in').
 */
class SignInLimiter
{
    public function __construct(private readonly RateLimiter $limiter) {}

    /** @throws ValidationException when this account or address has to wait */
    public function ensureAllowed(Request $request, string $email): void
    {
        $wait = 0;
        foreach ($this->limits($request, $email) as $key => $attempts) {
            if ($this->limiter->tooManyAttempts($key, $attempts)) {
                $wait = max($wait, $this->limiter->availableIn($key));
            }
        }

        if ($wait > 0) {
            $minutes = (int) ceil($wait / 60);

            throw ValidationException::withMessages([
                'email' => "Too many sign-in attempts. Try again in {$minutes} ".Str::plural('minute', $minutes).'.',
            ]);
        }
    }

    public function failed(Request $request, string $email): void
    {
        foreach (array_keys($this->limits($request, $email)) as $key) {
            $this->limiter->hit($key, (int) config('extrack.sign_in.wait_minutes') * 60);
        }
    }

    /** The right password clears the account's count, but not the address's: it may still be trying others. */
    public function succeeded(Request $request, string $email): void
    {
        $this->limiter->clear($this->accountKey($request, $email));
    }

    /** @return array<string, int> */
    private function limits(Request $request, string $email): array
    {
        return [
            $this->accountKey($request, $email) => (int) config('extrack.sign_in.attempts'),
            'sign-in-address:'.$request->ip() => (int) config('extrack.sign_in.attempts_per_address'),
        ];
    }

    private function accountKey(Request $request, string $email): string
    {
        return 'sign-in:'.sha1(Str::lower(trim($email))).'|'.$request->ip();
    }
}
