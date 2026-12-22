<?php

use App\Zones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The zones become the political wards of each local government (owner, 20 December 2026). The sample zones take the names
 * of the first official wards and keep their schools, and the other wards are added. A zone an office named itself stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('units')->where(['kind' => 'lgea', 'active' => 1])->whereIn('code', array_keys(Zones::official()))->get(['id', 'code']) as $u) {
            Zones::fill((int) $u->id, $u->code);
        }
    }

    public function down(): void
    {
        // The names before are in the audit trail. Nothing to take back: wards are ordinary records of the office.
    }
};
