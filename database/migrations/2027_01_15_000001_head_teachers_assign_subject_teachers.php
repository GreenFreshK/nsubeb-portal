<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision, 26 December 2026: the head teacher and the school's EMIS officer assign the subject teachers of their
 * school (Class subjects). Both roles get academic.manage, which at a school covers its classes, the subjects each class
 * offers and who teaches them; at an office it lets them add subjects only (App\ClassSubjects). Recorded in the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = DB::table('permissions')->where('code', 'academic.manage')->value('id');
        foreach (DB::table('roles')->whereIn('code', ['head-teacher', 'emis-officer'])->pluck('id', 'code') as $code => $role) {
            if ($permission && ! DB::table('permission_role')->where(['role_id' => $role, 'permission_id' => $permission])->exists()) {
                DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
                DB::table('audit_events')->insert(['action' => 'permission.grant', 'details' => json_encode(['role_id' => $role, 'permission_id' => $permission, 'role' => $code, 'reason' => 'Owner decision 26 December 2026: head teachers and EMIS officers assign subject teachers']), 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // A permission given by decision is taken back on the page Roles and access, not by undoing a migration.
    }
};
