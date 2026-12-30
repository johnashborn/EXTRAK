<?php

namespace App\Console\Commands;

use App\Actions\Users\HandOverPresidency;
use App\Actions\Users\MakeSignInLink;
use App\Enums\Role;
use App\Models\User;
use App\Rules\UniversityEmail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('extrack:president {email : Email of the new University President} {--name= : Name, needed when the email has no account yet} {--new-link : Make a new link to set a password, for a President who forgot theirs} {--any-email : Allow an email that is not a BISU account (a special case)} {--force : Do not ask for confirmation}')]
#[Description('Hand the University President role over to one account and switch off the other President accounts')]
class HandOverPresidencyCommand extends Command
{
    public function handle(HandOverPresidency $handOver, MakeSignInLink $link): int
    {
        $email = (string) $this->argument('email');
        $name = $this->option('name');
        $target = User::where('email', $email)->first();

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error("{$email} is not a valid email address.");

            return self::FAILURE;
        }

        // A new account is a BISU account unless IT says this is a special case; an existing account keeps its email.
        if ($target === null && ! $this->option('any-email') && ! UniversityEmail::matches($email)) {
            $this->error("{$email} is not a BISU email (@".UniversityEmail::domain().'). Use their BISU email, or add --any-email for a special case.');

            return self::FAILURE;
        }

        if ($target === null && blank($name)) {
            $this->error("No account has the email {$email}. Run again with --name to create and invite them.");

            return self::FAILURE;
        }

        $switchedOff = $handOver->toSwitchOff($target);

        $newLink = (bool) $this->option('new-link');

        if ($target?->role === Role::President && $target->is_active && $switchedOff->isEmpty()) {
            if ($newLink || $target->password === null) {
                return $this->giveNewLink($target, $link);
            }

            $this->info("{$target->name} is already the University President. Nothing was changed.");

            return self::SUCCESS;
        }

        $this->line($target
            ? "{$target->name} <{$email}> becomes University President".($target->is_active ? '.' : ' (the account is reactivated).')
            : "{$name} <{$email}> is invited as University President.");
        $this->line($switchedOff->isEmpty()
            ? 'No other President account is active.'
            : 'Switched off: '.$switchedOff->map(fn (User $user) => "{$user->name} <{$user->email}>")->implode(', '));

        if (! $this->option('force') && ! $this->confirm('Continue?')) {
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        }

        $result = $handOver->handle($email, $name, $newLink);

        $this->info("{$result['user']->name} is now the University President.");
        if ($result['url'] !== null) {
            $this->line("Send this invite link: {$result['url']}");
        }

        return self::SUCCESS;
    }

    /** The office stays where it is; only the way to sign in is renewed (a lost invite or a forgotten password). */
    private function giveNewLink(User $president, MakeSignInLink $link): int
    {
        $this->line("{$president->name} is already the University President and gets a new link to set a password. Any earlier link or password stops working.");

        if (! $this->option('force') && ! $this->confirm('Continue?')) {
            $this->warn('Nothing was changed.');

            return self::FAILURE;
        }

        $this->line('Send this invite link: '.$link->handle(null, $president));

        return self::SUCCESS;
    }
}
