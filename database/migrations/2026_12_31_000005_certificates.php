<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Graduation certificates with a code anybody can check (owner request, 19 December 2026). Additive only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (B $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('education')->constrained('catalog');
            $t->foreignId('session')->constrained('catalog');
            $t->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            // The check code is found by its hash; the encrypted copy is for printing again.
            $t->char('code_hash', 64)->unique();
            $t->text('code');
            // Everything printed, as it was on the day: later changes never reach an issued certificate.
            $t->json('snapshot');
            $t->string('state', 10)->default('valid');
            $t->boolean('live')->nullable()->default(true);
            $t->string('reason', 200)->nullable();
            $t->foreignId('issued_by')->constrained('users');
            $t->foreignId('replaced_by')->nullable()->constrained('certificates');
            $t->timestamps();
            $t->unique(['person_id', 'education', 'live']);
            $t->index(['unit_id', 'session']);
        });
        Schema::create('certificate_checks', function (B $t) {
            $t->id();
            $t->foreignId('certificate_id')->nullable()->constrained('certificates');
            $t->string('result', 12);
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->char('client', 64);
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_checks');
        Schema::dropIfExists('certificates');
    }
};
