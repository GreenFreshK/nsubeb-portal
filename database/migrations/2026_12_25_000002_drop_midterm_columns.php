<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Owner decision of 18 December 2026: a term records only vacation, resumption and times school opened, so the
// Phase 4A mid-term calendar dates are dropped. The mid-term report card options (Standards::OPTIONS) are unrelated
// and stay. Backup before the dev run: storage/app/private/restore5bff813357c9.sql.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog', fn (B $t) => $t->dropColumn(['midterm_starts', 'midterm_ends', 'midterm_report']));
    }

    public function down(): void
    {
        Schema::table('catalog', function (B $t) {
            $t->date('midterm_starts')->nullable();
            $t->date('midterm_ends')->nullable();
            $t->date('midterm_report')->nullable();
        });
    }
};
