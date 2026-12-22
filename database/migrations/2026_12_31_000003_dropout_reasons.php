<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Dropout reasons are chosen from a list and never typed (owner request, 19 December 2026). "Other" said nothing that
// can be compared, so it is no longer offered; "Not known" is. No record changes, and headquarters edits the list in the
// Configuration Centre. A new database gets the list from the seeder.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('catalog')->where(['type' => 'dropout_reason', 'code' => 'dropout_reason-other'])->update(['active' => 0]);
        if (DB::table('catalog')->where('type', 'dropout_reason')->exists()) {
            DB::table('catalog')->insertOrIgnore(['type' => 'dropout_reason', 'code' => 'dropout_reason-not-known', 'name' => 'Not known', 'eligible' => 0]);
        }
    }

    public function down(): void
    {
        DB::table('catalog')->where(['type' => 'dropout_reason', 'code' => 'dropout_reason-other'])->update(['active' => 1]);
    }
};
