<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 3A: per-user interface preferences (theme, sidebar rail, dashboard unit context). Additive only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (B $t) => $t->json('preferences')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (B $t) => $t->dropColumn('preferences'));
    }
};
