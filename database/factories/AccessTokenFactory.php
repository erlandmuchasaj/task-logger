<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AccessToken> */
final class AccessTokenFactory extends Factory
{
    protected $model = AccessToken::class;

    public function definition(): array
    {
        return [
            'tokenable_type' => (new User)->getMorphClass(),
            'tokenable_id' => User::factory(),
            'name' => 'Claude Code',
            'token' => hash('sha256', Str::random(40)),
            'abilities' => ['*'],
        ];
    }
}
