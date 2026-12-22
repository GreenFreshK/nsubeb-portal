<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Learner IDs such as STU/2026/MYA/00001 (owner decision, 19 December 2026). Additive only.
// - school_numbers: each school's short code and the last number it gave.
// - LGEA administrators register arms directly (owner decision). On a new database the seeder grants this.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_numbers', function (B $t) {
            $t->foreignId('unit_id')->primary()->constrained('units');
            $t->string('code', 5)->unique();
            $t->unsignedBigInteger('last')->default(0);
        });
        foreach (DB::table('units')->where('kind', 'school')->orderByDesc('active')->orderBy('id')->pluck('id') as $school) {
            App\LearnerNumber::code((int) $school);
        }
        $right = DB::table('permissions')->where('code', 'arms.manage')->value('id');
        $role = DB::table('roles')->where('code', 'lgea-administrator')->value('id');
        if ($right && $role) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $right]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('school_numbers');
    }
};
