<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

/*
 * Lesson notes teachers share with the whole state (owner, 20 December 2026). A shared note is a copy of an approved
 * lesson note, so nothing a teacher does later in class changes it. Teachers rate it and use it; the best one of a topic
 * becomes the official note of the state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_notes', function (B $t) {
            $t->id();
            $t->foreignId('lesson_note_id')->unique()->constrained('lesson_notes');
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('level')->constrained('catalog');
            $t->foreignId('subject')->constrained('catalog');
            $t->unsignedTinyInteger('term');
            $t->unsignedTinyInteger('week');
            $t->foreignId('item_id')->nullable()->constrained('scheme_items');
            $t->string('spot', 60)->index();
            $t->string('topic', 300);
            $t->json('content');
            $t->json('files');
            $t->foreignId('teacher')->constrained('people');
            $t->foreignId('author')->constrained('users');
            $t->string('state', 12)->index();
            $t->boolean('official')->default(false);
            $t->timestamp('official_at')->nullable();
            $t->foreignId('school_officer')->nullable()->constrained('users');
            $t->timestamp('school_at')->nullable();
            $t->foreignId('publisher')->nullable()->constrained('users');
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['level', 'subject', 'term', 'state']);
        });
        Schema::create('shared_note_ratings', function (B $t) {
            $t->id();
            $t->foreignId('shared_id')->constrained('shared_notes');
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->unsignedTinyInteger('stars');
            $t->string('words', 300)->nullable();
            $t->timestamps();
            $t->unique(['shared_id', 'user_id']);
        });
        Schema::create('shared_note_uses', function (B $t) {
            $t->id();
            $t->foreignId('shared_id')->constrained('shared_notes');
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('unit_id')->constrained('units');
            $t->foreignId('lesson_note_id')->constrained('lesson_notes');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['shared_id', 'user_id']);
        });
        // The shared note a lesson note was started from.
        Schema::table('lesson_notes', fn (B $t) => $t->foreignId('shared_id')->nullable()->constrained('shared_notes'));
    }

    public function down(): void
    {
        Schema::table('lesson_notes', fn (B $t) => $t->dropConstrainedForeignId('shared_id'));
        foreach (['shared_note_uses', 'shared_note_ratings', 'shared_notes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
