<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlannedMove
{
    private static function check($actor, $unit, $parent)
    {
        abort_unless($actor?->active && app(Registry::class)->root($actor, 'structure-manage'), 403);
        $e = app(Education::class);
        $e->check($unit?->active && $parent?->active && $unit->kind !== 'hq' && $unit->parent_id !== $parent->id, 'Select a different active parent.');
        $e->check(Scope::edge($parent, $unit->kind, $unit->subtype_id) && ! in_array($unit->id, Scope::path($parent->id)), 'Invalid or circular relationship.');
    }

    public static function change($r)
    {
        $actor = auth()->user();
        $action = $r->validate(['move' => 'required|in:plan,approve,cancel'])['move'];
        abort_unless(app(Registry::class)->root($actor, 'structure-manage'), 403);
        if ($action === 'plan') {
            $d = $r->validate(['unit_id' => 'required|integer', 'parent_id' => 'required|integer', 'effective' => 'required|date_format:Y-m-d|after:today', 'reason' => 'required|string|max:150']);
            $unit = DB::table('units')->lockForUpdate()->find($d['unit_id']);
            self::check($actor, $unit, DB::table('units')->find($d['parent_id']));
            app(Education::class)->check(! DB::table('planned_moves')->where(['unit_id' => $unit->id, 'pending' => 1])->exists(), 'Cancel the existing schedule first.');
            $id = DB::table('planned_moves')->insertGetId($d + ['previous' => $unit->parent_id, 'state' => 'pending', 'officer' => $actor->id, 'pending' => 1, 'created_at' => now()]);
        } else {
            $id = $r->integer('move_id');
            $m = DB::table('planned_moves')->lockForUpdate()->find($id);
            abort_unless($m?->pending, 409);
            if ($action === 'approve') {
                \App\Impersonation::guard('planned-move.approve');
                abort_unless($m->state === 'pending' && $m->officer !== $actor->id && $m->effective >= today()->toDateString(), 403);
                self::check($actor, DB::table('units')->find($m->unit_id), DB::table('units')->find($m->parent_id));
            }
            DB::table('planned_moves')->where('id', $id)->update(($action === 'approve' ? ['approver' => $actor->id, 'state' => 'approved'] : ['state' => 'cancelled', 'pending' => null]) + ['updated_at' => now()]);
        }
        Registry::audit('structure.'.$action, ['move' => $id]);

        return redirect('/scope')->with('status', 'Schedule saved.');
    }

    public static function run($id)
    {
        $prior = auth()->user();
        try {
            return DB::transaction(function () use ($id) {
                DB::table('units')->where('kind', 'hq')->lockForUpdate()->firstOrFail();
                $m = DB::table('planned_moves')->lockForUpdate()->find($id);
                if (! $m || $m->state !== 'approved' || $m->effective > today()->toDateString()) {
                    return false;
                }
                $unit = DB::table('units')->lockForUpdate()->find($m->unit_id);
                $parent = DB::table('units')->lockForUpdate()->find($m->parent_id);
                $state = 'applied';
                try {
                    foreach ([$m->officer, $m->approver] as $uid) {
                        self::check(User::find($uid), $unit, $parent);
                    }
                    app(Education::class)->check($unit->parent_id === $m->previous, 'Parent changed.');
                } catch (\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $ex) {
                    $state = 'conflict';
                }
                auth()->setUser(User::findOrFail($m->approver));
                if ($state === 'applied') {
                    DB::table('unit_history')->insert(['unit_id' => $unit->id, 'name' => $unit->name, 'parent_id' => $parent->id, 'effective' => now(), 'officer' => $m->approver, 'reason' => $m->reason]);
                    DB::table('units')->where('id', $unit->id)->update(['parent_id' => $parent->id, 'updated_at' => now()]);
                }
                DB::table('planned_moves')->where('id', $id)->update(['state' => $state, 'pending' => null, 'updated_at' => now()]);
                Registry::audit('structure.'.$state, ['move' => $m]);

                return $state === 'applied';
            }, 3);
        } finally {
            auth()->forgetUser();
            if ($prior) {
                auth()->setUser($prior);
            }
        }
    }
}
