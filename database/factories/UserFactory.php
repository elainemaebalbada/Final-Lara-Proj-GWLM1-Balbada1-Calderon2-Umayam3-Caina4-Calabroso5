<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\StaffDesignation;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();

        return [
            'employee_number' => fake()->unique()->bothify('AQ-TEST-########'),
            'name' => $firstName . ' ' . $lastName,
            'first_name' => $firstName,
            'middle_name' => null,
            'last_name' => $lastName,
            'email' => fake()->unique()->safeEmail(),
            'contact_number' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::STAFF->value,
            'designation' => StaffDesignation::COLLECTOR->value,
            'status' => UserStatus::ACTIVE->value,
            'must_change_password' => false,
            'last_login_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::ADMIN->value,
            'designation' => null,
        ]);
    }

    public function collector(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::STAFF->value,
            'designation' => StaffDesignation::COLLECTOR->value,
        ]);
    }

    public function treasurer(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::STAFF->value,
            'designation' => StaffDesignation::TREASURER->value,
        ]);
    }

    public function meterReader(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::STAFF->value,
            'designation' => StaffDesignation::METER_READER->value,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::INACTIVE->value,
        ]);
    }

    public function requiresPasswordChange(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
