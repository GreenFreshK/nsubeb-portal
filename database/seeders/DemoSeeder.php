<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends DatabaseSeeder
{
    public function run(): void
    {
        if (! app()->environment('local') || DB::connection()->getDatabaseName() !== 'nsubebdev') {
            throw new \LogicException;
        }
        DB::transaction(function () {
            $hq = DB::table('units')->where('code', 'HQ')->value('id');
            $dept = $this->unit('DEV-D', 'Demo Education Department', 'department', $hq);
            $this->unit('DEV-U', 'Demo Planning Unit', 'unit', $dept);
            $class = DB::table('classifications')->where('code', 'primary')->value('id');
            foreach (['A' => 'Lafia', 'B' => 'Keffi'] as $key => $place) {
                $area[$key] = $this->unit("DEV-$key", "Demo Authority $key", 'lgea', $hq);
                $lga = DB::table('lgas')->where('name', $place)->value('id');
                $schools[$key] = $this->unit("DEV-{$key}1", "Demo School {$key}1", 'school', $area[$key], $lga, $class);
                if ($key === 'A') {
                    $this->unit('DEV-A2', 'Demo School A2', 'school', $area[$key], $lga, $class);
                }
            }
            $passwords = [];
            foreach (['platform' => ['platform-super-administrator', $hq], 'hq' => ['subeb-administrator', $hq],
                'area' => ['lgea-administrator', $area['A']], 'school' => ['school-administrator', $schools['A']],
                'teacher' => ['teacher', $schools['A']], 'other' => ['school-administrator', $schools['B']]] as $alias => [$role,$unit]) {
                $email = $alias.'@example.invalid';
                if (User::whereEmail($email)->exists()) {
                    continue;
                }
                $passwords[$alias] = bin2hex(random_bytes(16));
                $user = User::factory()->create(['name' => 'Demo '.ucfirst($alias), 'email' => $email, 'password' => $passwords[$alias]]);
                DB::table('assignments')->insert(['user_id' => $user->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'unit_id' => $unit, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (getenv('NSUBEB_INITIAL_BROWSER_QA') === '1' && count($passwords) === 6) {
                fwrite(fopen(storage_path('demo.json'), 'x'), json_encode($passwords));
            }
        });
    }
}
