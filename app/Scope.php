<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Scope
{
    const RULES = ['directory_rows' => [20, 5, 100], 'expiry_days' => [30, 1, 730], 'import_rows' => [10000, 1, 10000], 'upload_kb' => [2048, 64, 8192], 'retention_hours' => [1, 1, 48], 'queue_threshold' => [100, 1, 500], 'contact_updates' => [1, 0, 1], 'reports_locked' => [0, 0, 1]];

    const CLOSED_IMPORTS = ['learner', 'placement', 'learner-update'];

    public static function rules()
    {
        $rules = self::RULES + ['import_cancel' => [1, 0, 1], 'import_reject_repeated_keys' => [0, 0, 1], 'import_stop_first_error' => [0, 0, 1], 'import_manager_confirm' => [0, 0, 1]];
        $e = app(Education::class);
        foreach (['learner', 'staff', 'school', 'guardian', 'placement', 'staff-update', 'school-update', 'learner-update'] as $kind) {
            // Excel never changes or moves learners already admitted, and new ones come in through bulk admission
            // (owner rule, 19 December 2026). HQ can switch an import back on for an organisation at /scope.
            $rules["allow_$kind"] = [in_array($kind, self::CLOSED_IMPORTS, true) ? 0 : 1, 0, 1];
            $fields = str_ends_with($kind, '-update') ? array_fill_keys(array_slice(app(Http\Sheets::class)->baseColumns($kind), 2), '') : $e->fields($kind);
            foreach ($fields as $key => $type) {
                if ($key !== 'official' && ! str_starts_with($type, '!') && strlen("column_$kind:$key") <= 60) {
                    $rules["column_$kind:$key"] = [1, 0, 2];
                }
            }
        }

        return $rules;
    }

    public static function sheetPolicy($id)
    {
        $path = self::path($id);
        $rules = [];
        foreach (DB::table('scope_rules')->whereIn('unit_id', $path)->where('effective', '<=', today())->orderByDesc('effective')->orderByDesc('id')->get()->groupBy('policy') as $key => $versions) {
            $byUnit = $versions->unique('unit_id')->keyBy('unit_id');
            foreach (array_reverse($path) as $u) {
                $v = $byUnit->get($u);
                if (! $v || $v->amount === null) {
                    continue;
                }
                $rules[$key] = $v->amount;
                if ($v->locked) {
                    break;
                }
            }
        }

        return $rules;
    }

    public static function path($id)
    {
        $path = [];
        while ($id) {
            abort_if(in_array($id, $path), 409);
            $u = DB::table('units')->find($id);
            abort_unless($u && $u->active, 403);
            $path[] = $u->id;
            $id = $u->parent_id;
        }

        return $path;
    }

    public static function home($right)
    {
        return app(Education::class)->units($right)->orderByRaw("kind='hq' desc")->orderBy('id')->value('id');
    }

    /**
     * resolve() for many dates of one unit: the path and the rules are read once, and each call picks the rule in
     * effect on its date the same way resolve() does. For loops over days (attendance working days).
     */
    public static function resolver($id, $key, string $upTo, $default = null): \Closure
    {
        $path = self::path($id);
        $all = DB::table('scope_rules')->whereIn('unit_id', $path)->where('policy', $key)->where('effective', '<=', $upTo)->orderByDesc('effective')->orderByDesc('id')->get();
        $base = $default ?? self::RULES[$key][0] ?? self::rules()[$key][0];

        return function (string $date) use ($path, $all, $base) {
            $rows = $all->filter(fn ($r) => $r->effective <= $date)->unique('unit_id')->keyBy('unit_id');
            $result = (object) ['amount' => $base, 'unit_id' => null, 'locked' => false];
            foreach (array_reverse($path) as $unit) {
                $row = $rows->get($unit);
                if (! $row || $row->amount === null) {
                    continue;
                }
                $result = $row;
                if ($row->locked) {
                    break;
                }
            }

            return $result;
        };
    }

    public static function resolve($id, $key, $date = null, $default = null)
    {
        $path = self::path($id);
        $rows = DB::table('scope_rules')->whereIn('unit_id', $path)->where('policy', $key)->where('effective', '<=', $date ?? today()->toDateString())->orderByDesc('effective')->orderByDesc('id')->get()->unique('unit_id')->keyBy('unit_id');
        $result = (object) ['amount' => ($default ?? self::RULES[$key][0] ?? self::rules()[$key][0]), 'unit_id' => null, 'locked' => false];
        foreach (array_reverse($path) as $unit) {
            $row = $rows->get($unit);
            if (! $row || $row->amount === null) {
                continue;
            }
            $result = $row;
            if ($row->locked) {
                break;
            }
        }

        return $result;
    }

    public static function types()
    {
        return collect(['hq' => 'Headquarters', 'department' => 'Department', 'lgea' => 'Education jurisdiction', 'unit' => 'Administrative unit', 'school' => 'School'])->union(DB::table('catalog')->where(['type' => 'org', 'active' => 1])->get()->mapWithKeys(fn ($v) => ['org-'.$v->id => $v->name]));
    }

    public static function edge($parent, $kind, $subtype)
    {
        $pk = $parent->subtype_id ? 'org-'.$parent->subtype_id : $parent->kind;
        $ck = $subtype ? 'org-'.$subtype : $kind;
        if ($kind === 'hq' || $parent->kind === 'school' || ($subtype && $kind !== 'unit')) {
            return false;
        }
        $types = self::types();
        if (! $types->has($pk) || ! $types->has($ck)) {
            return false;
        }
        $rule = DB::table('org_edges')->where(['parent' => $pk, 'child' => $ck])->sharedLock()->first();
        if ($kind === 'school' && ! DB::table('units')->whereIn('id', self::path($parent->id))->where('kind', 'lgea')->exists()) {
            return false;
        }
        if ($rule) {
            return (bool) $rule->active;
        }
        if (! $subtype) {
            return false;
        }
        $type = DB::table('catalog')->find($subtype);

        return $type->parent_id === $parent->subtype_id && DB::table('org_edges')->where(['parent' => $parent->kind, 'child' => 'unit', 'active' => 1])->exists() && ! DB::table('org_edges')->where('child', $ck)->exists();
    }

    public function handle(\Illuminate\Http\Request $r)
    {
        $e = app(Education::class);
        $actor = auth()->user();
        $root = app(Registry::class)->root($actor, 'structure-manage');
        $units = $e->units('reports.manage')->orderBy('name')->get()->keyBy('id');
        $types = self::types();
        $unit = $r->integer('unit') ?: self::home('reports.manage');
        abort_unless($root || $units->has($unit), 403);
        if ($r->isMethod('post')) {
            return DB::transaction(function () use ($r, $types, $unit, $units, $root, $e) {
                DB::table('units')->where('kind', 'hq')->lockForUpdate()->firstOrFail();
                if ($r->has('move')) {
                    return PlannedMove::change($r);
                }
                if ($r->input('action') === 'edge') {
                    abort_unless($root, 403);
                    $key = $r->validate(['parent' => 'required|string', 'child' => 'required|string']);
                    $e->check($types->has($key['parent']) && $types->has($key['child']) && $key['parent'] !== 'school' && $key['child'] !== 'hq' && $key['child'] !== $key['parent'], 'Invalid relationship.');
                    $old = DB::table('org_edges')->where($key)->first();
                    DB::table('org_edges')->updateOrInsert($key, ['active' => $r->boolean('active')]);
                    Registry::audit('org.edge', ['old' => $old, 'new' => $key + ['active' => $r->boolean('active')]]);
                } elseif ($r->input('action') === 'unit') {
                    abort_unless($root, 403);
                    $d = $r->validate(['id' => 'required|integer', 'responsibility' => 'nullable|string|max:255', 'position' => 'required|integer|min:0|max:9999', 'active' => 'required|boolean']);
                    $old = DB::table('units')->lockForUpdate()->find($d['id']);
                    abort_unless($old && $old->kind !== 'hq', 403);
                    $e->check($d['active'] || (! DB::table('units')->where(['parent_id' => $old->id, 'active' => 1])->exists() && ! DB::table('assignments')->where('unit_id', $old->id)->whereNull('revoked_at')->exists() && ! DB::table('postings')->where(['unit_id' => $old->id, 'current' => 1])->exists() && ! DB::table('enrolments')->where(['unit_id' => $old->id, 'current' => 1])->exists()), 'Resolve active dependants first.');
                    if ($d['active']) {
                        self::path($old->parent_id);
                    }
                    DB::table('units')->where('id', $old->id)->update($d);
                    DB::table('unit_history')->insert(['unit_id' => $old->id, 'parent_id' => $old->parent_id, 'name' => $old->name, 'officer' => auth()->id(), 'effective' => now(), 'reason' => 'Administrative settings', 'details' => json_encode($d)]);
                    Registry::audit('unit.settings', ['old' => $old, 'new' => $d]);
                } else {
                    $e->allow('reports.manage', $unit);
                    $key = $r->input('policy');
                    abort_unless(is_string($key) && isset(self::rules()[$key]), 422);
                    [, $min,$max] = self::rules()[$key];
                    if (preg_match('/^(allow_|column_|import_|contact_updates)/', $key)) {
                        $e->allow('registry.import', $unit);
                    }
                    $d = $r->validate(['effective' => 'required|date_format:Y-m-d|after_or_equal:today']);
                    $old = self::resolve($unit, $key, $d['effective']);
                    abort_if($old->locked && $old->unit_id !== $unit, 403);
                    $isRoot = $units[$unit]->kind === 'hq';
                    abort_if(! $isRoot && ($r->boolean('locked') || $key === 'reports_locked'), 403);
                    $value = $r->boolean('reset') ? null : $r->validate(['amount' => "required|integer|min:$min|max:$max"])['amount'];
                    $d += ['unit_id' => $unit, 'policy' => $key, 'amount' => $value, 'locked' => $r->boolean('locked') && $value !== null, 'officer' => auth()->id(), 'created_at' => now()];
                    DB::table('scope_rules')->insert($d);
                    Registry::audit('policy.version', ['before' => $old, 'after' => $d]);
                }

                return redirect('/scope?unit='.$unit)->with('status', 'Configuration saved.');
            });
        }
        $edges = DB::table('org_edges')->get();

        return view('education.scope', compact('unit', 'units', 'types', 'edges', 'root'));
    }
}
