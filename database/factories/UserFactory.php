<?php

namespace Database\Factories;

class UserFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    public function definition(): array
    {
        return ['name' => 'Test officer', 'email' => bin2hex(random_bytes(8)).'@example.invalid', 'password' => bin2hex(random_bytes(24))];
    }
}
