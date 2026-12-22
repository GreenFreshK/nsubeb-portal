<?php

namespace App\Reports;

use App\Ops;
use App\Registry;
use App\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Schools management directory (HQ and LGEA). Scope: Registry::units(user, school.view), schools only. */
class SchoolsReport extends Definition
{
    public function key(): string
    {
        return 'schools';
    }

    public function title(): string
    {
        return 'Schools directory';
    }

    public function permission(): string
    {
        return 'school.view';
    }

    public function filters(Request $r): array
    {
        return $r->validate(['status' => 'nullable|in:active,inactive', 'lgea' => 'nullable|integer', 'q' => 'nullable|string|max:120']);
    }

    public function describe(array $f): array
    {
        return ['Status' => match ($f['status'] ?? null) { 'active' => 'Active', 'inactive' => 'Inactive or closed', default => 'All' },
            'LGEA' => ($f['lgea'] ?? null) ? (string) DB::table('units')->where('id', $f['lgea'])->value('name') : 'All',
            'Search' => ($f['q'] ?? '') !== '' ? $f['q'] : 'None'];
    }

    public function columns(): array
    {
        return ['code' => ['label' => 'Code', 'type' => 'text'], 'name' => ['label' => 'School', 'type' => 'text'], 'lgea' => ['label' => 'LGEA', 'type' => 'text'],
            'location' => ['label' => 'Location', 'type' => 'text'], 'type' => ['label' => 'Type', 'type' => 'text'], 'ownership' => ['label' => 'Ownership', 'type' => 'text'],
            'learners' => ['label' => 'Learners', 'type' => 'int'], 'staff' => ['label' => 'Staff', 'type' => 'int'], 'status' => ['label' => 'Status', 'type' => 'status']];
    }

    public function totals(): array
    {
        return ['learners', 'staff'];
    }

    public static function learnerCounts(): \Illuminate\Database\Query\Builder
    {
        return DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->where('e.current', 1)->whereNull('e.closed_on')->whereNull('p.archived_at')
            ->groupBy('e.unit_id')->selectRaw('e.unit_id, count(distinct p.id) as n');
    }

    public static function staffCounts(): \Illuminate\Database\Query\Builder
    {
        return DB::table('postings as h')->join('people as p', 'p.id', 'h.person_id')->where('h.current', 1)->whereNull('p.archived_at')
            ->groupBy('h.unit_id')->selectRaw('h.unit_id, count(distinct p.id) as n');
    }

    public function rows(array $f): array
    {
        $q = app(Registry::class)->units(auth()->user(), 'school.view')->where('units.kind', 'school')
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->leftJoin('lgas as g', 'g.id', 'units.lga_id')
            ->leftJoin('school_profiles as sp', 'sp.unit_id', 'units.id')->leftJoin('catalog as op', 'op.id', 'sp.operation')->leftJoin('catalog as ow', 'ow.id', 'sp.ownership')
            ->leftJoin('classifications as c', 'c.id', 'units.classification_id')
            ->leftJoinSub(self::learnerCounts(), 'lc', 'lc.unit_id', 'units.id')->leftJoinSub(self::staffCounts(), 'stc', 'stc.unit_id', 'units.id')
            ->select('units.id', 'units.code', 'units.name', 'l.name as lgea', 'g.name as lga', 'sp.address', 'c.name as type', 'ow.name as ownership', 'op.name as operation')
            ->selectRaw('coalesce(op.eligible,1) as open_flag, coalesce(lc.n,0) as learners, coalesce(stc.n,0) as staff');
        if (($f['status'] ?? null) === 'active') {
            $q->whereRaw('coalesce(op.eligible,1)=1');
        } elseif (($f['status'] ?? null) === 'inactive') {
            $q->whereRaw('coalesce(op.eligible,1)=0');
        }
        if ($f['lgea'] ?? null) {
            $q->whereIn('units.id', Ops::below((int) $f['lgea']));
        }
        if (($f['q'] ?? '') !== '') {
            $s = $f['q'];
            $q->where(fn ($b) => $b->where('units.name', 'like', "%$s%")->orWhere('units.code', 'like', "%$s%"));
        }

        return $q->orderBy('units.name')->orderBy('units.id')->limit(Reports::MAX_ROWS + 1)->get()->map(fn ($u) => [
            'code' => $u->code, 'name' => $u->name, 'lgea' => $u->lgea ?? '', 'location' => $u->address ?: ($u->lga ?? ''), 'type' => $u->type ?? 'Not set',
            'ownership' => $u->ownership ?? 'Not set', 'learners' => (int) $u->learners, 'staff' => (int) $u->staff,
            'status' => $u->open_flag ? 'Active' : ($u->operation ?: 'Inactive'), '_unit' => (int) $u->id, '_active' => (bool) $u->open_flag, '_initials' => Ui::initials($u->name),
        ])->all();
    }
}
