<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Why a learner repeats is chosen from a list too (owner request, 19 December 2026). Additive only. Headquarters edits the
// list at /promotion-reasons. A new database gets it from the seeder.
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('catalog')->where('type', 'dropout_reason')->exists()) {
            foreach (explode(',', config('education.references')['repeat_reason']) as $name) {
                DB::table('catalog')->insertOrIgnore(['type' => 'repeat_reason', 'code' => 'repeat_reason-'.Str::slug($name), 'name' => $name, 'eligible' => 0]);
            }
        }
    }

    public function down(): void
    {
        DB::table('catalog')->where('type', 'repeat_reason')->update(['active' => 0]);
    }
};
