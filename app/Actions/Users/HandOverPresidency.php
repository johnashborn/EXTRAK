<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes one account the University President and switches off every other President account (their role stays,
 * so history still reads "President"). Run by IT with `php artisan extrack:president`, never from the Users page.
 *
 * An existing account is promoted, and reactivated if it was deactivated: naming someone President means they must
 * be able to sign in. An unknown email needs a name; the account is then created through InviteUser. A link to set a
 * password is returned whenever the account has none, or when a new link is asked for (a forgotten password).
 */
class HandOverPresidency
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly InviteUser $invite,
        private readonly MakeSignInLink $link,
    ) {}

    /**
     * The active Presidents other than the account that is about to hold the office.
     *
     * @return Collection<int, User>
     */
    public function toSwitchOff(?User $target): Collection
    {
        return User::where('role', Role::President->value)->where('is_active', true)
            ->when($target, fn ($q) => $q->whereKeyNot($target->getKey()))
            ->orderBy('name')->get();
    }

    /**
     * @return array{user: User, url: ?string, switched_off: Collection<int, User>}
     */
    public function handle(string $email, ?string $name, bool $newLink = false): array
    {
        return DB::transaction(function () use ($email, $name, $newLink) {
            $user = User::where('email', $email)->first();
            $url = null;

            if ($user === null) {
                ['user' => $user, 'url' => $url] = $this->invite->handle(null, [
                    'name' => (string) $name, 'email' => $email, 'role' => Role::President,
                ]);
            } else {
                $user->forceFill(['role' => Role::President, 'campus_id' => null, 'department_id' => null, 'is_active' => true])->save();
                if ($newLink || $user->password === null) {
                    $url = $this->link->handle(null, $user);
                }
            }

            $others = $this->toSwitchOff($user);
            User::whereKey($others->modelKeys())->update(['is_active' => false]);

            $this->log->log(null, 'president_changed', $user, [
                'from' => $others->pluck('name')->all(),
                'to' => $user->name,
            ]);

            return ['user' => $user, 'url' => $url, 'switched_off' => $others];
        });
    }
}
