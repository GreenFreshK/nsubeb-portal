<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 4A: HQ academic standards. Additive only.
// - catalog keeps sessions, terms, class levels and subjects (no parallel tables). The new nullable columns are
//   type-specific, like the existing starts/ends/days columns: lifecycle status for sessions and terms, the
//   term's report dates, a subject short name and an optional age-for-grade range for class levels.
// - classification_levels is the one new table: school types (classifications) map to many education levels,
//   which a single column cannot hold. It is pure reference data managed by HQ.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog', function (B $t) {
            $t->string('status', 10)->nullable();
            $t->date('midterm_starts')->nullable();
            $t->date('midterm_ends')->nullable();
            $t->date('midterm_report')->nullable();
            $t->date('vacation')->nullable();
            $t->date('resumption')->nullable();
            $t->string('short_name', 40)->nullable();
            $t->unsignedTinyInteger('age_min')->nullable();
            $t->unsignedTinyInteger('age_max')->nullable();
        });
        Schema::create('classification_levels', function (B $t) {
            $t->foreignId('classification_id')->constrained('classifications');
            $t->foreignId('education')->constrained('catalog');
            $t->primary(['classification_id', 'education']);
        });
    }

    public function down(): void
    {
        Schema::drop('classification_levels');
        // The mid-term columns may already be gone (2026_12_25_000002).
        $cols = array_values(array_filter(['status', 'midterm_starts', 'midterm_ends', 'midterm_report', 'vacation', 'resumption', 'short_name', 'age_min', 'age_max'], fn ($c) => Schema::hasColumn('catalog', $c)));
        Schema::table('catalog', fn (B $t) => $t->dropColumn($cols));
    }
};
