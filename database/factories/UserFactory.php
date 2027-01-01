<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password = null;

    public function definition(): array
    {
        return ['name' => fake()->name(), 'username' => 'qa.'.Str::lower(Str::random(14)), 'email' => fake()->unique()->safeEmail(), 'password' => static::$password ??= Hash::make('DemoPass123'),
            'role' => 'player', 'is_active' => true, 'must_change_password' => false, 'auth_version' => 1, 'locale' => 'en', 'theme' => 'light', 'remember_token' => Str::random(10)];
    }
}
