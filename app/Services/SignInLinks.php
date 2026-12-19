<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The signed link that lets an account set its password. Only the newest link of an account works: each one carries a key
 * made from the account's remember_token, which changes with every new link (EXTRACK has no "remember me").
 */
class SignInLinks
{
    public function make(User $user): string
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return URL::temporarySignedRoute(
            'invites.show',
            now()->addDays((int) config('extrack.invite_days')),
            ['user' => $user->id, 'key' => $this->key($user)],
        );
    }

    public function isNewest(User $user, mixed $key): bool
    {
        return is_string($key) && filled($user->remember_token) && hash_equals($this->key($user), $key);
    }

    private function key(User $user): string
    {
        return substr(hash('sha256', (string) $user->remember_token), 0, 20);
    }
}
