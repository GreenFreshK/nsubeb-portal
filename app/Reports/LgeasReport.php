<?php

namespace App\Reports;

use App\Ops;
use App\Registry;
use App\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** LGEA offices directory and the schools-by-LGEA summary. Scope: Registry::units(user, directory-read). */
class LgeasReport extends Definition
{
    public function key(): string
    {
        return 'lgea-offices';
    }

    public function title(): string
    {
        return 'LGEA offices';
    }

    public function permission(): string
    {
        return 'directory-read';
    }

    public function filters(Request $r): array
    {
        return $r->validate(['q' => 'nullable|string|max:120']);
    }

    public function describe(array $f): array
    {
        return ['Search' => ($f['q'] ?? '') !== '' ? $f['q'] : 'None'];
    }

    public function columns(): array
    {
        return ['code' => ['label' => 'Code', 'type' => 'text'], 'name' => ['label' => 'LGEA office', 'type' => 'text'], 'schools' => ['label' => 'Schools', 'type' => 'int'],
            'learners' => ['label' => 'Learners', 'type' => 'int'], 'staff' => ['label' => 'Staff', 'type' => 'int'], 'status' => ['label' => 'Status', 'type' => 'status']];
    }

    public function totals(): array
    {
        return ['schools', 'learners', 'staff'];
    }

    public function rows(array $f): array
    {
        $user = auth()->user();
        $registry = app(Registry::class);
        $q = $registry->units($user, 'directory-read')->where('units.kind', 'lgea')->select('units.id', 'units.code', 'units.name', 'units.active');
        if (($f['q'] ?? '') !== '') {
            $q->where(fn ($b) => $b->where('units.name', 'like', '%'.$f['q'].'%')->orWhere('units.code', 'like', '%'.$f['q'].'%'));
        }
        $lgeas = $q->orderBy('units.name')->orderBy('units.id')->limit(Reports::MAX_ROWS + 1)->get();
        // Figures are limited to what the user may see for each right, never widened by the LGEA row itself.
        $schools = $registry->units($user, 'school.view')->where('kind', 'school')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $learnerUnits = $registry->units($user, 'learner.view')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $staffUnits = $registry->units($user, 'staff.view')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $learners = SchoolsReport::learnerCounts()->whereIn('e.unit_id', $learnerUnits ?: [0])->pluck('n', 'unit_id');
        $staff = SchoolsReport::staffCounts()->whereIn('h.unit_id', $staffUnits ?: [0])->pluck('n', 'unit_id');

        return $lgeas->map(function ($l) use ($schools, $learners, $staff) {
            $below = Ops::below((int) $l->id);

            return ['code' => $l->code, 'name' => $l->name, 'schools' => count(array_intersect($below, $schools)),
                'learners' => (int) collect($below)->sum(fn ($id) => $learners[$id] ?? 0), 'staff' => (int) collect($below)->sum(fn ($id) => $staff[$id] ?? 0),
                'status' => $l->active ? 'Active' : 'Inactive', '_unit' => (int) $l->id, '_active' => (bool) $l->active, '_initials' => Ui::initials($l->name)];
        })->all();
    }
}
