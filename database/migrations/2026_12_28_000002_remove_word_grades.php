<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner decision of 19 December 2026: comment results use the grades of the level's grading system (A, B ... F). Grading
// systems made of words without marks ("comments") are removed; one that an approved result was graded with is kept,
// archived. HQ then ticks the level on a grading system. Restore from the backup taken before the run to undo.
return new class extends Migration
{
    public function up(): void
    {
        $words = DB::table('definitions')->where('family', 'grading_system')->where('body', 'like', '%"type":"comments"%');
        $used = DB::table('result_sheets')->whereNotNull('grading_id')->pluck('grading_id')->merge(DB::table('result_sheets')->pluck('scheme_id'))->unique();
        (clone $words)->whereNotIn('id', $used)->delete();
        $words->update(['state' => 'archived', 'updated_at' => now()]);
    }

    public function down(): void {}
};
