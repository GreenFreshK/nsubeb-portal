<?php

namespace App\Http;

use App\Education;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrganisationChange
{
    public function __invoke(Request $r, int $id, Education $e)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'parent_id' => 'required|integer', 'reason' => 'required|string|max:150']);
        DB::transaction(function () use ($id, $e, $d) {
            DB::table('units')->where('kind', 'hq')->lockForUpdate()->firstOrFail();
            $unit = $e->units('structure-manage')->lockForUpdate()->find($id);
            $parent = $e->units('structure-manage')->lockForUpdate()->find($d['parent_id']);
            abort_unless($unit && $parent && $unit->kind !== 'hq', 403);
            $e->check(\App\Scope::edge($parent,$unit->kind,$unit->subtype_id),'Invalid parent relationship.');
            $cursor = $parent;
            $seen = [$id];
            while ($cursor) {
                $e->check(! in_array($cursor->id, $seen), 'An organisation cannot report to itself or its descendants.');
                $seen[] = $cursor->id;
                $cursor = $cursor->parent_id ? DB::table('units')->find($cursor->parent_id) : null;
            }
            if ($unit->parent_id !== $parent->id) {
                abort_unless(app(Registry::class)->root(auth()->user(), 'structure-manage'), 403);
            }
            DB::table('unit_history')->insert($d + ['unit_id' => $id, 'officer' => auth()->id(), 'effective' => now()]);
            DB::table('units')->where('id', $id)->update(['name' => $d['name'], 'parent_id' => $parent->id, 'updated_at' => now()]);
            Registry::audit('unit.changed', ['before' => $unit, 'after' => $d]);
        });

        return redirect('/units/'.$id)->with('status','Organisation updated.');
    }
}
