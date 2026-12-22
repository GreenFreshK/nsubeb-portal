<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

class WebsiteSeeder extends \Illuminate\Database\Seeder
{
    /** KEMIS and SUBEB both look after the website (owner request, 20 December 2026). Once; later changes are made in Manage access. */
    public static function share(): void
    {
        $rights = DB::table('permissions')->where('code', 'like', 'cms.%')->pluck('id');
        foreach (DB::table('roles')->whereIn('code', ['kemis-support-lead', 'subeb-administrator'])->pluck('id') as $role) {
            DB::table('permission_role')->insertOrIgnore($rights->map(fn ($id) => ['role_id' => $role, 'permission_id' => $id])->all());
        }
    }

    public function run(): void
    {
        DB::transaction(function () {
            foreach (config('website.rights') as $right) {
                $code = "cms.$right";
                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('permissions')->insertGetId(['code' => $code, 'name' => 'Website / '.ucfirst($right), 'created_at' => now(), 'updated_at' => now()]);
                $roles = ['platform-super-administrator'];
                if (in_array($right, ['view', 'create', 'edit', 'upload', 'submit'])) {
                    $roles[] = 'content-manager';
                }
                if (in_array($right, ['view', 'approve', 'publish', 'unpublish', 'archive'])) {
                    $roles[] = 'subeb-administrator';
                }
                foreach (DB::table('roles')->whereIn('code', $roles)->pluck('id') as $rid) {
                    DB::table('permission_role')->insert(['permission_id' => $id, 'role_id' => $rid]);
                }
            }
        });
    }
}
