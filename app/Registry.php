<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class Registry
{
    public function units(User $actor, string $right = 'directory-read')
    {
        abort_unless($actor->active, 403);

        return DB::table('units')->whereIn('units.id', function ($q) use ($actor, $right) {
            $q->fromRaw('(WITH RECURSIVE allowed(id) AS (
                SELECT u.id FROM units u JOIN assignments a ON a.unit_id=u.id
                JOIN roles role_scope ON role_scope.id=a.role_id AND role_scope.active=1
                JOIN permission_role pr ON pr.role_id=a.role_id
                JOIN permissions p ON p.id=pr.permission_id
                WHERE a.user_id=? AND p.code=? AND a.revoked_at IS NULL AND u.active=1
                UNION DISTINCT SELECT child.id FROM units child JOIN allowed ON child.parent_id=allowed.id WHERE child.active=1
            ) SELECT id FROM allowed) scoped', [$actor->id, $right])->select('id');
        });
    }

    public function root(User $actor, string $right): bool
    {
        return $this->units($actor, $right)->where('kind', 'hq')->exists();
    }

    public function create(User $actor, array $input): void
    {
        DB::transaction(function () use ($actor, $input) {
            $parent = $this->units($actor, 'structure-manage')->where('id', $input['parent_id'])->lockForUpdate()->first();
            abort_unless($parent, 403);
            abort_unless(Scope::edge($parent, $input['kind'], $input['subtype_id'] ?? null), 422);
            $id = DB::table('units')->insertGetId($input + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('unit_history')->insert(['unit_id' => $id, 'parent_id' => $parent->id, 'officer' => $actor->id, 'effective' => now(), 'name' => $input['name'], 'reason' => 'Registration', 'details' => json_encode(['event' => 'created'])]);
            self::audit('unit.created', ['id' => $id, 'parent' => $parent->id]);
            $input['kind'] === 'school' && LearnerNumber::code((int) $id);
        });
    }

    public function access(User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data) {
            abort_unless($this->root($actor, 'access-manage'), 403);
            $role = DB::table('roles')->where('id', $data['role_id'])->lockForUpdate()->first();
            abort_if(! $role->active || $role->code === 'platform-super-administrator', 403);
            if (isset($data['permission_id'])) {
                abort_if(DB::table('assignments')->where(['role_id' => $role->id, 'user_id' => $actor->id])->whereNull('revoked_at')->exists(), 403);
                $key = collect($data)->only('role_id', 'permission_id')->all();
                abort_if(DB::table('permissions')->where('id', $data['permission_id'])->value('code') === 'access-manage', 403);
                if ($data['operation'] === 'grant') {
                    DB::table('permission_role')->updateOrInsert($key, $key);
                } else {
                    DB::table('permission_role')->where($key)->delete();
                }
                self::audit('permission.'.$data['operation'], $key);
            } else {
                $key = collect($data)->only('user_id', 'role_id', 'unit_id')->all();
                abort_if($actor->id == (int) $data['user_id'], 403);
                $existing = DB::table('assignments')->where($key)->first();
                DB::table('assignments')->updateOrInsert($key, [
                    'created_at' => $existing?->created_at ?? now(), 'updated_at' => now(),
                    'revoked_at' => $data['operation'] === 'grant' ? null : now(),
                ]);
                self::audit('assignment.'.$data['operation'], $key);
            }
        });
    }

    public static function audit($action, $details = []): void
    {
        DB::table('audit_events')->insert(['actor_id' => Impersonation::actorId(), 'on_behalf_of' => Impersonation::onBehalfOf(), 'action' => $action, 'details' => json_encode($details), 'created_at' => now()]);
    }
}
