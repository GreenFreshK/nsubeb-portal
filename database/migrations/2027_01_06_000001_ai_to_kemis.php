<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Owner decision of 20 December 2026: KEMIS, not head office, chooses the AI service and its model. Keys are only in .env. */
return new class extends Migration
{
    private function move(string $from, string $to): void
    {
        $right = DB::table('permissions')->where('code', 'ai.manage')->value('id');
        $role = fn ($code) => DB::table('roles')->where('code', $code)->value('id');
        if ($right && $role($to)) {
            DB::table('permission_role')->where(['permission_id' => $right, 'role_id' => $role($from)])->delete();
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $right, 'role_id' => $role($to)]);
        }
    }

    public function up(): void
    {
        $this->move('subeb-administrator', 'kemis-support-lead');
        DB::table('permissions')->where('code', 'ai.manage')->update(['name' => \App\Ops::NAMES['ai.manage']]);
        // Keys typed into the old page are not used any more, so they are not kept either.
        DB::table('ai_providers')->update(['secret' => null, 'hint' => null]);
    }

    public function down(): void
    {
        $this->move('kemis-support-lead', 'subeb-administrator');
    }
};
