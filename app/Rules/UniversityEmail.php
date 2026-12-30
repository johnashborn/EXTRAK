<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Accounts are the university's own accounts: the email must end in @ plus config('extrack.email_domain')
 * (bisu.edu.ph), ignoring case. A null domain lets any email through.
 */
class UniversityEmail implements ValidationRule
{
    public static function domain(): ?string
    {
        $domain = config('extrack.email_domain');

        return filled($domain) ? Str::lower((string) $domain) : null;
    }

    public static function matches(string $email): bool
    {
        $domain = self::domain();

        return $domain === null || Str::endsWith(Str::lower($email), '@'.$domain);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::matches($value)) {
            $fail('Use the person\'s BISU email, ending in @'.self::domain().'. For a special case, tick "Not a BISU email" and give the reason.');
        }
    }
}
