<?php

namespace Database\Factories;

use App\Models\ScanSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ScanSession>
 */
class ScanSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token_hash' => hash('sha256', Str::random(48)),
            'status' => ScanSession::OPEN,
            'pages' => [],
        ];
    }

    /** A session whose link is /scan/{$token}. */
    public function withToken(string $token): static
    {
        return $this->state(fn () => ['token_hash' => hash('sha256', $token)]);
    }
}
