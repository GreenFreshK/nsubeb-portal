<?php

namespace Database\Factories;

class WebEntryFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    public function definition(): array
    {
        return ['unit_id' => \Illuminate\Support\Facades\DB::table('units')->where('code', 'HQ')->value('id'), 'slug' => 'sample-'.bin2hex(random_bytes(8)), 'type' => 'news'];
    }
}
