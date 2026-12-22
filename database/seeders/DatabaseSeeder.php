<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends \Illuminate\Database\Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $refs = [
                'lgas' => ['Akwanga', 'Awe', 'Doma', 'Karu', 'Keana', 'Keffi', 'Kokona', 'Lafia', 'Nasarawa', 'Nasarawa Eggon', 'Obi', 'Toto', 'Wamba'],
                'classifications' => ['Primary', 'Junior Secondary', 'Integrated'],
                'employment_categories' => ['Permanent', 'Temporary', 'PTA', 'NYSC', 'Contract', 'Volunteer', 'Other'],
                'roles' => ['Platform Super Administrator', 'SUBEB Administrator', 'SUBEB Management Officer', 'LGEA Administrator', 'Education Inspector', 'School Administrator', 'Head Teacher', 'Teacher', 'Store Officer', 'Library Officer', 'Content Manager', 'Learner'],
                'permissions' => ['Directory read', 'Structure manage', 'Access manage', 'Private image'],
            ];
            foreach ($refs as $table => $names) {
                foreach ($names as $name) {
                    $code = str($name)->slug()->toString();
                    $ids[$table][$code] = DB::table($table)->where('code', $code)->value('id')
                        ?? DB::table($table)->insertGetId(compact('code', 'name') + ['created_at' => now(), 'updated_at' => now()]);
                }
            }
            $hq = $this->unit('HQ', 'Nasarawa SUBEB', 'hq');
            $platform = $ids['roles']['platform-super-administrator'];
            $image = $ids['permissions']['private-image'];
            if (! DB::table('permission_role')->where(['role_id' => $platform, 'permission_id' => $image])->exists()) {
                DB::table('permission_role')->insert(['role_id' => $platform, 'permission_id' => $image]);
            }
            if (! DB::table('audit_events')->where('action', 'baseline')->exists()) {
                foreach ($ids['roles'] as $role => $rid) {
                    $rights = ['directory-read'];
                    if (in_array($role, ['platform-super-administrator', 'subeb-administrator'])) {
                        $rights[] = 'structure-manage';
                    }
                    if ($role === 'platform-super-administrator') {
                        $rights[] = 'access-manage';
                    }
                    foreach ($rights as $right) {
                        DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $ids['permissions'][$right]]);
                    }
                }
                DB::table('audit_events')->insert(['action' => 'baseline', 'details' => '{}']);
            }
        });
        $this->call(WebsiteSeeder::class);
        $this->call(EducationSeeder::class);
        $this->call(OperationsSeeder::class);
    }

    protected function unit($code, $name, $kind, $parent = null, $lga = null, $class = null)
    {
        return DB::table('units')->where('code', $code)->value('id') ?? DB::table('units')->insertGetId(
            compact('code', 'name', 'kind') + ['parent_id' => $parent, 'lga_id' => $lga, 'classification_id' => $class, 'created_at' => now(), 'updated_at' => now()]
        );
    }
}
