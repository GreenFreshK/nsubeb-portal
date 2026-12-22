<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

class EducationSeeder extends \Illuminate\Database\Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (explode(' ', config('education.rights')) as $code) {
                if (DB::table('permissions')->where('code', $code)->exists()) {
                    continue;
                }
                $id = DB::table('permissions')->insertGetId(['code' => $code, 'name' => 'Registry / '.$code]);
                $roles = ['platform-super-administrator', 'subeb-administrator'];
                if (! in_array($code, ['references.manage', 'forms.manage', 'workflow.manage', 'staff.approve', 'learner.approve'])) {
                    array_push($roles, 'lgea-administrator', 'school-administrator');
                }
                if (in_array($code, ['learner.view', 'learner.create', 'learner.enrol'])) {
                    $roles[] = 'head-teacher';
                }
                foreach (DB::table('roles')->whereIn('code', $roles)->pluck('id') as $role) {
                    DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $id]);
                }
            }
            $add = function ($type, $name, $parent_id = null, $days = null) {
                $code = $type.'-'.str($name)->slug();
                DB::table('catalog')->insertOrIgnore(compact('type', 'name', 'parent_id', 'code', 'days') + ['eligible' => in_array($code, ['work-teaching', 'employment-active', 'operation-open', 'enrolment-enrolled', 'orphan-father-died', 'orphan-mother-died', 'orphan-both-parents-died'])]);

                return DB::table('catalog')->where('code', $code)->value('id');
            };
            foreach (config('education.references') as $type => $names) {
                foreach (array_filter(explode(',', $names)) as $name) {
                    $ids[$name] = $add($type, $name, null, $name === 'Fixed term' ? 365 : null);
                }
            }
            foreach (['Permanent teaching', 'Permanent non teaching', 'PTA', 'NYSC', 'Contract', 'Volunteer', 'Other'] as $i => $name) {
                $add('category', $name, $ids[$i < 2 ? 'Permanent' : 'Temporary'], in_array($i, [3, 4]) ? 365 : null);
            }
            foreach (['Early childhood' => 1, 'Primary' => 6, 'Junior secondary' => 3] as $name => $count) {
                for ($i = 1; $i <= $count; $i++) {
                    $add('level', "$name $i", $ids[$name]);
                }
            }
            \App\StaffLists::seed();
            foreach (['Early childhood', 'Combined basic', 'Special education'] as $name) {
                DB::table('classifications')->insertOrIgnore(['code' => str($name)->slug(), 'name' => $name]);
            }
        });
    }
}
