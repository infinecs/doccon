<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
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
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => User::ROLE_USER,
            'notify_email_pending_approval' => true,
            'notify_email_document_reviewed' => true,
            'notify_email_folder_access_granted' => true,
            'notify_email_document_commented' => true,
            'notify_email_read_request' => true,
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

    public function role(string $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);
    }

    public function superadmin(): static
    {
        return $this->role(User::ROLE_SUPERADMIN);
    }

    public function admin(): static
    {
        return $this->role(User::ROLE_ADMIN);
    }

    public function manager(): static
    {
        return $this->role(User::ROLE_MANAGER);
    }

    public function staff(): static
    {
        return $this->role(User::ROLE_STAFF);
    }
}
