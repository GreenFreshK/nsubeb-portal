<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner decisions of 19 December 2026. Grading systems are used as soon as they are saved, so an approved result sheet
// records the grading version it was approved with. The mid-term standing bands are removed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('result_sheets', fn (B $t) => $t->foreignId('grading_id')->nullable()->after('scheme_id')->constrained('definitions'));
        DB::table('definitions')->where('family', 'standing_bands')->delete();
    }

    public function down(): void
    {
        Schema::table('result_sheets', fn (B $t) => $t->dropConstrainedForeignId('grading_id'));
    }
};
