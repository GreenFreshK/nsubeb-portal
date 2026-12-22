<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 10: e-library items with licence and audience rules and usage logs, plus moderated e-learning courses.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_items', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('category')->constrained('catalog');
            $t->foreignId('subject')->nullable()->constrained('catalog');
            $t->foreignId('level')->nullable()->constrained('catalog');
            $t->string('title', 200);
            $t->string('creator', 160)->nullable();
            $t->text('description')->nullable();
            $t->string('format', 8);
            $t->longText('body')->nullable();
            $t->uuid('file_id')->nullable();
            $t->string('mime', 80)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->string('audience', 8);
            $t->string('licence', 10);
            $t->date('licence_expires')->nullable();
            $t->string('state', 12);
            $t->foreignId('author')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['state', 'unit_id']);
        });
        Schema::create('library_access', function (B $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('library_items');
            $t->foreignId('user_id')->constrained();
            $t->string('action', 10);
            $t->timestamp('created_at')->useCurrent()->index();
        });
        Schema::create('courses', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('level')->nullable()->constrained('catalog');
            $t->string('title', 200);
            $t->text('summary')->nullable();
            $t->string('state', 12);
            $t->foreignId('author')->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('course_lessons', function (B $t) {
            $t->id();
            $t->foreignId('course_id')->constrained('courses');
            $t->unsignedSmallInteger('position');
            $t->string('title', 200);
            $t->longText('body')->nullable();
            $t->foreignId('library_item_id')->nullable()->constrained('library_items');
            $t->timestamps();
        });
        Schema::create('course_classes', function (B $t) {
            $t->foreignId('course_id')->constrained('courses');
            $t->foreignId('class_id')->constrained('class_groups');
            $t->foreignId('officer')->constrained('users');
            $t->foreignId('test_id')->nullable()->constrained('cbt_tests');
            $t->timestamp('created_at')->useCurrent();
            $t->primary(['course_id', 'class_id']);
        });
        Schema::create('course_assignments', function (B $t) {
            $t->id();
            $t->foreignId('course_id')->constrained('courses');
            $t->foreignId('class_id')->constrained('class_groups');
            $t->string('title', 200);
            $t->text('instructions');
            $t->date('due');
            $t->decimal('maximum', 5, 1);
            $t->foreignId('officer')->constrained('users');
            $t->timestamps();
        });
        Schema::create('submissions', function (B $t) {
            $t->id();
            $t->foreignId('assignment_id')->constrained('course_assignments');
            $t->foreignId('person_id')->constrained('people');
            $t->text('body');
            $t->decimal('score', 5, 1)->nullable();
            $t->text('feedback')->nullable();
            $t->foreignId('marked_by')->nullable()->constrained('users');
            $t->timestamp('marked_at')->nullable();
            $t->timestamps();
            $t->unique(['assignment_id', 'person_id']);
        });
        Schema::create('lesson_progress', function (B $t) {
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('lesson_id')->constrained('course_lessons');
            $t->dateTime('opened_at');
            $t->dateTime('completed_at')->nullable();
            $t->primary(['person_id', 'lesson_id']);
        });
    }

    public function down(): void
    {
        foreach (['lesson_progress', 'submissions', 'course_assignments', 'course_classes', 'course_lessons', 'courses', 'library_access', 'library_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
