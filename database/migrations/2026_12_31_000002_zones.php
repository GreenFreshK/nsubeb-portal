<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Zones of a local government, which group its schools for the enrolment figures (owner request, 19 December 2026).
// Additive only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained('units');
            $t->string('name', 60);
            $t->timestamps();
            $t->unique(['unit_id', 'name']);
        });
        Schema::table('units', fn (B $t) => $t->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('units', fn (B $t) => $t->dropConstrainedForeignId('zone_id'));
        Schema::dropIfExists('zones');
    }
};
