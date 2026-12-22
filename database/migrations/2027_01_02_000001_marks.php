<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks entry: option subjects of learners, exempt marks, batches waiting for confirmation and one private file store. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learner_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('person_id')->constrained('people');
            $t->foreignId('session')->constrained('catalog');
            $t->string('choice', 80);
            $t->foreignId('subject')->constrained('catalog');
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->unique(['person_id', 'session', 'subject']);
        });
        Schema::create('private_files', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('purpose', 24);
            $t->foreignId('unit_id')->constrained('units');
            $t->string('name', 160);
            $t->string('mime', 80);
            $t->unsignedInteger('size');
            $t->char('sha', 64);
            $t->string('alt', 200)->nullable();
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->index(['purpose', 'sha']);
        });
        Schema::create('mark_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sheet_id')->constrained('result_sheets');
            $t->foreignId('subject')->nullable()->constrained('catalog');
            $t->string('method', 8);
            $t->string('state', 10)->default('preview');
            $t->longText('payload');
            $t->foreignUuid('file_id')->nullable()->constrained('private_files');
            $t->string('name', 160)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->unsignedInteger('saved')->default(0);
            $t->foreignId('officer')->constrained('users');
            $t->dateTime('created_at');
            $t->dateTime('closed_at')->nullable();
            $t->index(['sheet_id', 'state']);
        });
        Schema::table('scores', function (Blueprint $t) {
            $t->boolean('exempt')->default(false)->after('absent');
            $t->foreignId('batch_id')->nullable()->after('source')->constrained('mark_batches');
        });
        Schema::table('result_revisions', function (Blueprint $t) {
            $t->boolean('old_exempt')->default(false);
            $t->boolean('new_exempt')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('result_revisions', fn (Blueprint $t) => $t->dropColumn(['old_exempt', 'new_exempt']));
        Schema::table('scores', function (Blueprint $t) {
            $t->dropConstrainedForeignId('batch_id');
            $t->dropColumn('exempt');
        });
        Schema::dropIfExists('mark_batches');
        Schema::dropIfExists('private_files');
        Schema::dropIfExists('learner_options');
    }
};
