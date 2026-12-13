<?php

namespace App\Console\Commands;

use App\Actions\Users\HandOverPresidency;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('extrack:president {email : Email of the new University President} {--name= : Name, needed when the email has no account yet} {--force : Do not ask for confirmation}')]
#[Description('Hand the University President role over to one account and switch off the other President accounts')]
class HandOverPresidencyCommand extends Command
{
    public function handle(HandOverPresidency $handOver): int
    {
        $email = (string) $this->argument('email');
        $name = $this->option('name');
        $target = User::where('email', $email)->first();

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error("{$email} is not a valid email address.");

            return self::FAILURE;
        }

        if ($target === null && blank($name)) {
            $this->error("No account has the email {$email}. Run again with --name to create and invite them.");

            return self::FAILURE;
        }

        $switchedOff = $handOver->toSwitchOff($target);

        if ($target?->role === Role::President && $target->is_active && $switchedOff->isEmpty()) {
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

        $result = $handOver->handle($email, $name);

        $this->info("{$result['user']->name} is now the University President.");
        if ($result['url'] !== null) {
            $this->line("Send this invite link: {$result['url']}");
        }

        return self::SUCCESS;
    }
}
