<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Owner request of 20 December 2026: KEMIS and SUBEB both edit the website, and people and departments have an order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_entries', fn (Blueprint $t) => $t->unsignedInteger('position')->default(0)->after('type'));
        Database\Seeders\WebsiteSeeder::share();
    }

    public function down(): void
    {
        Schema::table('web_entries', fn (Blueprint $t) => $t->dropColumn('position'));
        $rights = DB::table('permissions')->where('code', 'like', 'cms.%')->pluck('id', 'code');
        $role = fn ($code) => DB::table('roles')->where('code', $code)->value('id');
        DB::table('permission_role')->where('role_id', $role('kemis-support-lead'))->whereIn('permission_id', $rights)->delete();
        DB::table('permission_role')->where('role_id', $role('subeb-administrator'))->whereIn('permission_id', $rights->except(['cms.view', 'cms.approve', 'cms.publish', 'cms.unpublish', 'cms.archive']))->delete();
    }
};
