<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner decision of 19 December 2026: each education level has one result format (App\ResultFormat). The Phase 4A
// formats and their assignments per session are removed. A former format that a result sheet uses is kept, archived,
// so that result stays readable. Restore from the backup taken before the run to undo.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('definitions')->where('family', 'format_assignment')->delete();
        $former = DB::table('definitions')->where('family', 'assessment_scheme')->where('body', 'like', '%"grading":%')->where('code', 'not like', 'result-format.%');
        (clone $former)->whereNotIn('id', DB::table('result_sheets')->select('scheme_id'))->delete();
        $former->update(['state' => 'archived', 'updated_at' => now()]);
        DB::table('scope_rules')->where('policy', 'school_format_choice')->delete();
    }

    public function down(): void {}
};
