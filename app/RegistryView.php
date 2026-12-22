<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RegistryView
{
    public static function get($kind, $unit)
    {
        $hq = DB::table('units')->where('kind', 'hq')->value('id');
        $widgets = ['Total', ...match ($kind) {
            'school' => ['Operational', 'Unknown status', 'Teaching staff', 'Active learners', 'Learners per teacher'],
            'staff' => ['LGEA', 'Active', 'Inactive or expired', 'Qualifications', 'a.group_id', 'a.category', 'a.employment', 'a.work', 'a.designation', 'Expiring', 'Registrations', 'Transfers'],
            'learner' => ['LGEA', 'Active', 'Inactive or expired', 'Education levels', 'Without class', 'p.gender', 'h.enrolment', 'Registrations', 'Transfers', 'Classes']
        }];
        $columns = match ($kind) {
            'school' => ['Code', 'Name'],'staff' => ['ID', 'Name', 'Unit', 'Group', 'Category', 'Designation', 'Expires'],'learner' => ['ID', 'Name', 'School', 'Admission', 'Status']
        };
        $unit = $unit ?: Scope::home("$kind.view") ?: $hq;
        $path = Scope::resolve($unit, 'reports_locked')->amount ? [$hq] : Scope::path($unit);
        $available = DB::table('registry_views')->where('kind', $kind)->whereIn('unit_id', $path)->get()->keyBy('unit_id');
        $record = collect($path)->map(fn ($id) => $available->get($id))->first(fn ($row) => $row !== null);

        $presentation = json_decode($record->presentation ?? '{}', true);
        $visible = $record ? array_replace(array_fill_keys($widgets, 0), array_intersect_key(json_decode($record->widgets, true), array_flip($widgets))) : array_combine($widgets, range(1, count($widgets)));
        $roles = DB::table('assignments')->where('user_id', auth()->id())->whereNull('revoked_at')->whereIn('unit_id', Scope::path($unit))->pluck('role_id');
        foreach ($presentation['roles'] ?? [] as $i => $role) {
            if ($role && ! $roles->contains($role) && isset($widgets[$i])) {
                unset($visible[$widgets[$i]]);
            }
        }

        return ['visible' => $visible, 'presentation' => $presentation, 'source' => $record?->unit_id, 'title' => $record->title ?? ucfirst($kind).' register', 'chart' => $record->chart ?? 'list', 'period' => $record->period ?? 30, 'scope' => $unit ?: $hq, 'allWidgets' => $widgets, 'allColumns' => $columns, 'widgets' => $record ? array_replace(array_fill_keys($widgets, 0), array_intersect_key(json_decode($record->widgets, true), array_flip($widgets))) : array_combine($widgets, range(1, count($widgets))), 'columns' => $record ? json_decode($record->columns, true) : $columns];
    }

    public static function save($r, $kind)
    {
        $unit = $r->integer('unit');
        app(Education::class)->allow('reports.manage', $unit);
        abort_if(Scope::resolve($unit, 'reports_locked')->amount && DB::table('units')->find($unit)->kind !== 'hq', 403);
        $view = self::get($kind, $unit);
        $d = $r->validate(['title' => 'required|string|max:120', 'chart' => 'required|in:list,bars', 'period' => 'required|integer|min:1|max:3650', 'widgets' => 'required|array|size:'.count($view['allWidgets']), 'widgets.*' => 'required|integer|min:0|max:500', 'columns' => 'required|array|min:1', 'columns.*' => ['distinct', Rule::in($view['allColumns'])]]);
        $p = $r->validate(['labels' => 'array', 'labels.*' => 'nullable|string|max:80', 'roles' => 'array', 'roles.*' => 'nullable|integer|exists:roles,id,active,1', 'orientation' => 'in:portrait,landscape', 'sorting' => 'in:asc,desc']);
        $d['presentation'] = json_encode($p);
        $d['widgets'] = json_encode(array_combine($view['allWidgets'], array_values($d['widgets'])));
        $d['columns'] = json_encode(array_values($d['columns']));
        $key = ['unit_id' => $unit, 'kind' => $kind];
        $old = DB::table('registry_views')->where($key)->lockForUpdate()->first();
        DB::table('registry_views')->updateOrInsert($key, $d);
        Registry::audit('report.settings', ['scope' => $key, 'before' => $old, 'after' => $d]);
    }
}
