<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Management staff (owner request, 20 December 2026): a posting at headquarters or an LGEA also names the department. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('postings', fn (Blueprint $t) => $t->foreignId('department')->nullable()->after('unit_id')->constrained('catalog'));
        App\StaffLists::seed();
    }

    public function down(): void
    {
        Schema::table('postings', fn (Blueprint $t) => $t->dropConstrainedForeignId('department'));
        $types = ['subeb_department', 'lgea_department', 'office_designation'];
        DB::table('catalog')->whereIn('type', $types)->whereNotIn('id', DB::table('appointments')->whereNotNull('designation')->select('designation'))->delete();
    }
};
