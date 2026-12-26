<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weeks of the NSUBEB scheme a class has completed in a subject (owner request, 26 December 2026). The teacher ticks a
 * week on the page Schemes of work; the class arm belongs to one session, so the session is the class's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheme_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('subject')->constrained('catalog');
            $t->unsignedTinyInteger('term');
            $t->unsignedTinyInteger('week');
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('done_at');
            $t->unique(['class_id', 'subject', 'term', 'week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheme_progress');
    }
};
