<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Comment results (owner request, 19 December 2026): the teacher writes a comment for each subject, beside the grade.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scores', function (B $t) {
            $t->string('note', 300)->nullable()->after('score');
        });
        Schema::table('result_revisions', function (B $t) {
            $t->string('old_note', 300)->nullable();
            $t->string('new_note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('scores', function (B $t) {
            $t->dropColumn('note');
        });
        Schema::table('result_revisions', function (B $t) {
            $t->dropColumn(['old_note', 'new_note']);
        });
    }
};
