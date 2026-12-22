<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Earlier schools and offices a member of staff tells about (owner request, 21 December 2026). Kept apart from
 * postings: a posting decides access and the figures of every session, so only an office moves somebody.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->string('place', 160);
            $t->string('role', 120)->nullable();
            $t->date('starts');
            $t->date('ends');
            $t->string('reason', 150)->nullable();
            $t->foreignId('added_by')->constrained('users');
            $t->foreignId('confirmed_by')->nullable()->constrained('users');
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
            $t->index(['person_id', 'starts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_history');
    }
};
