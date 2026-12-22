<?php

namespace Database\Seeders;

use App\Ops;
use Illuminate\Support\Facades\DB;

// Non-overwriting: a right and its default grants are inserted only when the right does not exist yet.
// Later changes made in Manage access are therefore preserved on reseeding.
class OperationsSeeder extends \Illuminate\Database\Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // Staff who do not teach sign in with this role, to keep their own record.
            if (! DB::table('roles')->where('code', 'staff-member')->exists()) {
                $role = DB::table('roles')->insertGetId(['code' => 'staff-member', 'name' => 'Staff member', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('permission_role')->insertOrIgnore(DB::table('permissions')->where('code', 'directory-read')->get()->map(fn ($p) => ['role_id' => $role, 'permission_id' => $p->id])->all());
            }
            // The KEMIS customer service team. They reach customer service and nothing else.
            foreach (['kemis-support' => 'KEMIS customer service', 'kemis-support-lead' => 'KEMIS customer service lead'] as $code => $name) {
                if (! DB::table('roles')->where('code', $code)->exists()) {
                    DB::table('roles')->insert(['code' => $code, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $lead = ! DB::table('permissions')->where('code', 'support.manage')->exists();
            foreach (Ops::RIGHTS as $code => $roles) {
                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('permissions')->insertGetId(['code' => $code, 'name' => Ops::NAMES[$code] ?? 'Operations / '.$code, 'created_at' => now(), 'updated_at' => now()]);
                foreach (DB::table('roles')->whereIn('code', array_merge(in_array($code, Ops::KEMIS, true) ? ['platform-super-administrator'] : Ops::ADMIN, $roles))->pluck('id') as $role) {
                    DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $id]);
                }
            }
            if ($lead) {
                WebsiteSeeder::share();
                // The lead also takes the report out as PDF, Excel or CSV.
                DB::table('permission_role')->insertOrIgnore(['role_id' => DB::table('roles')->where('code', 'kemis-support-lead')->value('id'), 'permission_id' => DB::table('permissions')->where('code', 'reports.export')->value('id')]);
            }
            \App\SupportBot::load();
            foreach (config('operations.references') as $type => $names) {
                foreach (array_filter(explode(',', $names)) as $entry) {
                    [$name, $flag] = array_pad(explode(':', $entry), 2, null);
                    DB::table('catalog')->insertOrIgnore(['type' => $type, 'code' => $type.'-'.str($name)->slug(), 'name' => $name, 'eligible' => $flag === '1']);
                }
            }
        });
    }
}
