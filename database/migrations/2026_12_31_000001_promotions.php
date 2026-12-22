<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Promotion and enrolment data (owner request, 19 December 2026). Additive only.
// - promotions: one decision for each learner at the end of a session: promoted, double, repeated, dropout or completed.
// - people.orphan: whether the learner's parents are alive, for the enrolment figures.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (B $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('from_class')->constrained('class_groups');
            $t->foreignId('from_session')->constrained('catalog');
            $t->foreignId('from_level')->constrained('catalog');
            $t->string('outcome', 12);
            $t->string('state', 10);
            $t->boolean('live')->nullable()->default(true);
            $t->foreignId('to_session')->nullable()->constrained('catalog');
            $t->foreignId('to_level')->nullable()->constrained('catalog');
            $t->foreignId('to_arm')->nullable()->constrained('school_arms')->nullOnDelete();
            $t->foreignId('reason_id')->nullable()->constrained('catalog');
            $t->string('note', 300)->nullable();
            $t->foreignId('next_school')->nullable()->constrained('units');
            $t->unsignedBigInteger('old_placement')->nullable();
            $t->unsignedBigInteger('new_placement')->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->foreignId('approver')->nullable()->constrained('users');
            $t->dateTime('done_at')->nullable();
            $t->dateTime('accepted_at')->nullable();
            $t->timestamps();
            // One live decision for a learner in a session. A refused one is kept with live = null.
            $t->unique(['person_id', 'from_session', 'live']);
            $t->index(['unit_id', 'state']);
            $t->index(['to_session', 'unit_id', 'outcome']);
        });
        // No class has a minimum or maximum age (owner, 19 December 2026). The columns stay empty.
        DB::table('catalog')->where('type', 'level')->update(['age_min' => null, 'age_max' => null]);
        Schema::table('people', fn (B $t) => $t->foreignId('orphan')->nullable()->after('religion')->constrained('catalog'));
    }

    public function down(): void
    {
        Schema::table('people', fn (B $t) => $t->dropConstrainedForeignId('orphan'));
        Schema::dropIfExists('promotions');
    }
};
