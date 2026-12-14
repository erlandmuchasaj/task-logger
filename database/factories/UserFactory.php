<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Actions\AssignUserRole;
use App\Domain\Identity\Enums\EmploymentType;
use App\Domain\Identity\Enums\RoleName;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->firstName(),
            'surname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** D-99: a part-time employee with a daily working time in minutes (4 hours unless given). */
    public function partTime(int $dailyWorkingMinutes = 240): static
    {
        return $this->state(fn (): array => [
            'employment_type' => EmploymentType::PartTime,
            'daily_working_minutes' => $dailyWorkingMinutes,
        ]);
    }

    /** Requires RolesAndPermissionsSeeder to have run. */
    public function withRole(RoleName $role): static
    {
        return $this->afterCreating(fn (User $user) => app(AssignUserRole::class)->handle($user, $role));
    }
}
