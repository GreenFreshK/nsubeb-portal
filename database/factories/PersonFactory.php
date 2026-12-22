<?php

namespace Database\Factories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PersonFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    public function definition(): array
    {
        return ['kind' => 'learner', 'identifier' => 'L-'.Str::ulid(), 'first_name' => 'Synthetic', 'surname' => fake()->lastName(), 'birth' => '2018-01-01', 'gender' => DB::table('catalog')->where(['type' => 'gender', 'active' => 1])->firstOrFail()->id];
    }

    public function staff(): static
    {
        return $this->state(fn () => ['kind' => 'staff', 'identifier' => 'S-'.Str::ulid(), 'birth' => '1980-01-01']);
    }
}
