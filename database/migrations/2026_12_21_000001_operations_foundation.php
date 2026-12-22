<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 6: shared versioned definitions and workflow history, plus identity cards and verification.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('definitions', function (B $t) {
            $t->id();
            $t->string('family', 32);
            $t->string('code', 64);
            $t->foreignId('unit_id')->constrained();
            $t->unsignedInteger('version');
            $t->string('title', 120);
            $t->json('body');
            $t->string('state', 12);
            $t->date('effective');
            $t->foreignId('officer')->constrained('users');
            $t->foreignId('publisher')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['family', 'code', 'unit_id', 'version']);
            $t->index(['family', 'state', 'unit_id']);
        });
        Schema::create('workflow_steps', function (B $t) {
            $t->id();
            $t->string('subject', 32);
            $t->unsignedBigInteger('subject_id');
            $t->string('from_stage', 20)->nullable();
            $t->string('to_stage', 20);
            $t->string('comment', 500)->nullable();
            $t->json('snapshot')->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject', 'subject_id']);
        });
        Schema::create('id_cards', function (B $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('definition_id')->constrained('definitions');
            $t->char('handle_hash', 64)->unique();
            $t->text('handle');
            $t->json('snapshot');
            $t->uuid('photo_id')->nullable();
            $t->foreignId('issued_by')->constrained('users');
            $t->date('valid_until');
            $t->string('state', 12);
            $t->boolean('current')->nullable()->default(true);
            $t->foreignId('revoked_by')->nullable()->constrained('users');
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('reason')->nullable()->constrained('catalog');
            $t->foreignId('replaced_by')->nullable()->constrained('id_cards');
            $t->timestamps();
            $t->unique(['person_id', 'current']);
            $t->index(['unit_id', 'state']);
        });
        Schema::create('card_checks', function (B $t) {
            $t->id();
            $t->foreignId('card_id')->nullable()->constrained('id_cards');
            $t->string('result', 12);
            $t->foreignId('user_id')->nullable()->constrained();
            $t->char('client', 64);
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['card_checks', 'id_cards', 'workflow_steps', 'definitions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
