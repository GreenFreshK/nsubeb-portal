<?php

namespace App;

use Illuminate\Support\Facades\DB;

class History
{
    public static function at($query, $alias, $day)
    {
        if (! $day) {
            return $query->where("$alias.current", 1);
        }

        return $query->where("$alias.starts", '<=', $day)->where(fn ($b) => $b->whereNull("$alias.ends")->orWhere("$alias.ends", '>', $day));
    }

    public static function references($day, $table = 'catalog')
    {
        $values = DB::table($table)->get()->keyBy('id');
        if (! $day) {
            return $values;
        }
        foreach (DB::table('audit_events')->where('action', 'education.config')->whereDate('created_at', '>', $day)->orderByDesc('id')->cursor() as $event) {
            $old = json_decode($event->details)->before ?? null;
            if (! $old || ! isset($old->id) || isset($old->type) !== ($table === 'catalog')) {
                continue;
            }
            if ($values->get($old->id)?->code === $old->code) {
                $values->put($old->id, $old);
            }
        }

        return $values;
    }

    public static function eligible($day)
    {
        return $day ? self::references($day)->where('eligible', 1)->keys()->all() : DB::table('catalog')->where('eligible', 1)->select('id');
    }

    public static function tree($day = null)
    {
        $units = DB::table('units')->get()->keyBy('id');
        if ($day) {
            $seen = [];
            foreach (DB::table('unit_history')->orderBy('effective')->orderBy('id')->get() as $row) {
                if (! isset($units[$row->unit_id])) {
                    continue;
                }
                if (! isset($seen[$row->unit_id]) && (json_decode($row->details ?? '{}')->event ?? null) === 'created' && substr($row->effective, 0, 10) > $day) {
                    $units->forget($row->unit_id);

                    continue;
                }
                if (! isset($seen[$row->unit_id]) || substr($row->effective, 0, 10) <= $day) {
                    $u = $units[$row->unit_id];
                    $u->parent_id = $row->parent_id;
                    $u->name = $row->name;
                    $seen[$row->unit_id] = true;
                }
            }
        }

        return $units;
    }

    public static function permitted($kind, $day, $area = null)
    {
        $tree = self::tree($day);
        $actor = auth()->id();
        $allowed = $tree->keys();
        foreach (["$kind.view", 'registry.export', 'registry.report'] as $right) {
            $roots = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('permissions as p', 'p.id', 'pr.permission_id')->where('a.user_id', $actor)->whereNull('a.revoked_at')->where('r.active', 1)->where('p.code', $right)->pluck('a.unit_id')->flip();
            $allowed = $allowed->filter(function ($id) use ($tree, $roots) {
                $seen = [];
                while ($id && isset($tree[$id]) && ! isset($seen[$id])) {
                    if ($roots->has($id)) {
                        return true;
                    }
                    $seen[$id] = 1;
                    $id = $tree[$id]->parent_id;
                }

                return false;
            });
        }
        if ($area) {
            $allowed = $allowed->filter(fn ($id) => self::area($tree, $id) === $area);
        }

        return $allowed->values()->all();
    }

    public static function area($tree, $id)
    {
        $seen = [];
        while ($id && isset($tree[$id]) && ! isset($seen[$id])) {
            if ($tree[$id]->kind === 'lgea') {
                return $id;
            }$seen[$id] = 1;
            $id = $tree[$id]->parent_id;
        }

        return null;
    }

    public static function groups($q, $kind, $report, $day)
    {
        $tree = self::tree($day);
        $set = [];
        foreach ($q->cursor() as $p) {
            if ($report === 'area') {
                $name = $tree->get(self::area($tree, $p->unit_id))?->name ?? 'Unassigned';
            } else {
                $a = json_decode($p->snapshot, true);
                $name = $report === 'group' ? (! empty($a['parents']) ? end($a['parents']) : 'Unavailable') : ($a[$report] ?? 'Unavailable');
            }
            $set[$name] = ($set[$name] ?? 0) + 1;
        }
        $rows = [[ucfirst($report), 'Records']];
        foreach ($set as $name => $n) {
            $rows[] = [$name, $n];
        }

        return $rows;
    }
}
