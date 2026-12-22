<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

/** The old learner workbooks are closed by default (bulk admission replaced them). Tests of them open them first, as HQ would. */
trait OpensLearnerImports
{
    private function openLearnerImports(): void
    {
        foreach (\App\Scope::CLOSED_IMPORTS as $kind) {
            DB::table('scope_rules')->insert(['unit_id' => DB::table('units')->where('kind', 'hq')->value('id'), 'policy' => "allow_$kind", 'amount' => 1, 'locked' => 0, 'effective' => '2020-01-01',
                'officer' => DB::table('users')->min('id'), 'created_at' => now()]);
        }
    }
}
