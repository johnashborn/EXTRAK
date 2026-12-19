<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SignInLinks;
use Illuminate\Support\Facades\DB;

/**
 * For a lost or expired invite, or a forgotten password: clears the password, so the old one and every earlier link
 * stop working, and returns a new link to set one. Nothing is sent. `$by` is null for a server command.
 */
class MakeSignInLink
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly SignInLinks $links,
    ) {}

    public function handle(?User $by, User $target): string
    {
        return DB::transaction(function () use ($by, $target) {
            $target->forceFill(['password' => null])->save();
            if (config('session.driver') === 'database') {
                // Anyone signed in with the old password is out at once, also if the new one is set before their next click.
                DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->delete();
            }
            $this->log->log($by, 'sign_in_link_made', $target);

            return $this->links->make($target);
        });
    }
}
