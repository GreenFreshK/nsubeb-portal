<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 9: central and locally adapted schemes of work, lesson notes with retained versions, and the e-diary.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schemes', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('level')->constrained('catalog');
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('term_id')->constrained('catalog');
            $t->foreignId('parent_id')->nullable()->constrained('schemes');
            $t->string('title', 160);
            $t->string('state', 12);
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
            $t->index(['level', 'subject', 'term_id', 'state']);
        });
        Schema::create('scheme_weeks', function (B $t) {
            $t->id();
            $t->foreignId('scheme_id')->constrained('schemes');
            $t->unsignedTinyInteger('week');
            $t->string('topic', 200);
            $t->text('subtopics')->nullable();
            $t->text('objectives')->nullable();
            $t->string('reference', 300)->nullable();
            $t->unsignedTinyInteger('periods')->default(1);
            $t->unique(['scheme_id', 'week']);
        });
        Schema::create('lesson_notes', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('term_id')->constrained('catalog');
            $t->unsignedTinyInteger('week');
            $t->foreignId('scheme_week_id')->nullable()->constrained('scheme_weeks');
            $t->foreignId('teacher')->constrained('people');
            $t->foreignId('author')->constrained('users');
            foreach (['topic', 'objectives', 'previous_knowledge', 'materials', 'method', 'presentation', 'activities', 'evaluation', 'conclusion', 'assignment'] as $k) {
                $t->text($k)->nullable();
            }
            $t->json('extra')->nullable();
            $t->string('state', 12);
            $t->unsignedSmallInteger('version')->default(1);
            $t->foreignId('reviewer')->nullable()->constrained('users');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['unit_id', 'term_id', 'state']);
        });
        Schema::create('lesson_versions', function (B $t) {
            $t->id();
            $t->foreignId('lesson_note_id')->constrained('lesson_notes');
            $t->unsignedSmallInteger('version');
            $t->json('content');
            $t->string('outcome', 12)->nullable();
            $t->string('comment', 500)->nullable();
            $t->foreignId('reviewer')->nullable()->constrained('users');
            $t->timestamp('submitted_at');
            $t->timestamp('reviewed_at')->nullable();
            $t->unique(['lesson_note_id', 'version']);
        });
        Schema::create('lesson_files', function (B $t) {
            $t->uuid('id')->primary();
            $t->foreignId('lesson_note_id')->constrained('lesson_notes');
            $t->string('name', 160);
            $t->string('mime', 80);
            $t->unsignedInteger('size');
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
        });
        Schema::create('diary_entries', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('subject')->constrained('catalog');
            $t->date('day');
            $t->string('period', 30);
            $t->foreignId('scheme_week_id')->nullable()->constrained('scheme_weeks');
            $t->foreignId('lesson_note_id')->nullable()->constrained('lesson_notes');
            $t->foreignId('delivery')->constrained('catalog');
            $t->text('progress')->nullable();
            $t->text('unfinished')->nullable();
            $t->text('remarks')->nullable();
            $t->text('supervisor_comment')->nullable();
            $t->foreignId('reviewer')->nullable()->constrained('users');
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('author')->constrained('users');
            $t->timestamps();
            $t->unique(['class_id', 'subject', 'day', 'period']);
            $t->index(['unit_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['diary_entries', 'lesson_files', 'lesson_versions', 'lesson_notes', 'scheme_weeks', 'schemes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
