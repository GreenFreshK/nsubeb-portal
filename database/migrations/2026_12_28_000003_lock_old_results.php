<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Owner rule, 19 December 2026: no later change may affect the results of an old session. App\Results::lockOld keeps, for
// each sheet, the grades (grading_id), the wording on the card (labels) and the school's name as they were.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_labels', function (B $t) {
            $t->id();
            $t->char('hash', 64)->unique();
            $t->longText('body');
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::table('result_sheets', function (B $t) {
            $t->foreignId('labels_id')->nullable()->constrained('result_labels');
            $t->string('school')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('result_sheets', function (B $t) {
            $t->dropConstrainedForeignId('labels_id');
            $t->dropColumn('school');
        });
        Schema::dropIfExists('result_labels');
    }
};
