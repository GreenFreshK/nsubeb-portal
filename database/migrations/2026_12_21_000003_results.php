<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 8: result sheets per class and term with a frozen assessment scheme version, scores, behaviour ratings,
// comments, reasoned revisions, a question bank and computer-based tests.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_sheets', function (B $t) {
            $t->id();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('term_id')->constrained('catalog');
            $t->foreignId('scheme_id')->constrained('definitions');
            $t->string('state', 12);
            $t->foreignId('submitted_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
            $t->unique(['class_id', 'term_id']);
        });
        Schema::create('scores', function (B $t) {
            $t->id();
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('subject')->constrained('catalog');
            $t->string('component', 32);
            $t->decimal('score', 6, 1)->nullable();
            $t->boolean('absent')->default(false);
            $t->string('source', 8)->default('manual');
            $t->foreignId('entered_by')->constrained('users');
            $t->timestamps();
            $t->unique(['sheet_id', 'person_id', 'subject', 'component']);
        });
        Schema::create('behaviour_ratings', function (B $t) {
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('behaviour')->constrained('catalog');
            $t->unsignedTinyInteger('rating');
            $t->primary(['sheet_id', 'person_id', 'behaviour']);
        });
        Schema::create('result_comments', function (B $t) {
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->foreignId('person_id')->constrained('people');
            $t->string('kind', 10);
            $t->string('body', 500);
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
            $t->primary(['sheet_id', 'person_id', 'kind']);
        });
        Schema::create('result_revisions', function (B $t) {
            $t->id();
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('subject')->constrained('catalog');
            $t->string('component', 32);
            $t->decimal('old_score', 6, 1)->nullable();
            $t->decimal('new_score', 6, 1)->nullable();
            $t->boolean('old_absent')->default(false);
            $t->boolean('new_absent')->default(false);
            $t->string('reason', 240);
            $t->foreignId('officer')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('questions', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('level')->nullable()->constrained('catalog');
            $t->text('body');
            $t->json('options');
            $t->unsignedTinyInteger('answer');
            $t->decimal('marks', 4, 1)->default(1);
            $t->boolean('active')->default(true);
            $t->foreignId('author')->constrained('users');
            $t->timestamps();
            $t->index(['unit_id', 'subject', 'active']);
        });
        Schema::create('cbt_tests', function (B $t) {
            $t->id();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('term_id')->constrained('catalog');
            $t->foreignId('subject')->constrained('catalog');
            $t->string('title', 120);
            $t->dateTime('opens_at');
            $t->dateTime('closes_at');
            $t->unsignedSmallInteger('minutes');
            $t->json('questions');
            $t->string('component', 32)->nullable();
            $t->string('state', 12);
            $t->foreignId('author')->constrained('users');
            $t->timestamps();
        });
        Schema::create('cbt_attempts', function (B $t) {
            $t->id();
            $t->foreignId('test_id')->constrained('cbt_tests');
            $t->foreignId('person_id')->constrained('people');
            $t->unsignedTinyInteger('attempt');
            $t->dateTime('started_at');
            $t->dateTime('deadline');
            $t->dateTime('submitted_at')->nullable();
            $t->json('order');
            $t->json('answers')->nullable();
            $t->decimal('score', 6, 1)->nullable();
            $t->decimal('maximum', 6, 1);
            $t->unique(['test_id', 'person_id', 'attempt']);
        });
    }

    public function down(): void
    {
        foreach (['cbt_attempts', 'cbt_tests', 'questions', 'result_revisions', 'result_comments', 'behaviour_ratings', 'scores', 'result_sheets'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
