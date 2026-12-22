<?php

namespace App\Reports;

use App\History;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Staff and learners side by side (owner request, 19 December 2026), for the same state, local government, ward or
 * school as the enrolment pages. Learners come from EnrolmentReport. Staff are those posted to the schools: now for the
 * current session, on its last day for an earlier one. A teacher is a member of staff whose work counts as teaching and
 * whose employment is active, as in Educational intelligence. Staff are not recorded by class, so one school is one row.
 */
class StaffingReport extends Definition
{
    private ?array $data = null;

    public function key(): string
    {
        return 'staff-and-learners';
    }

    public function title(): string
    {
        return 'Staff and learners'.($this->data ? ' by '.$this->data['by'] : '');
    }

    public function permission(): string
    {
        return 'reports.export';
    }

    public function filters(Request $r): array
    {
        return (new EnrolmentReport)->filters($r);
    }

    public function describe(array $f): array
    {
        return (new EnrolmentReport)->describe($f);
    }

    public function data(array $f): array
    {
        if ($this->data) {
            return $this->data;
        }
        $enrolment = new EnrolmentReport;
        $d = $enrolment->data($f);
        $by = $d['by'] === 'class' ? 'school' : $d['by'];
        $day = $d['session']->eligible ? null : ($d['session']->ends ?: today()->toDateString());
        $staff = History::at(DB::table('postings as h'), 'h', $day)->join('people as p', 'p.id', 'h.person_id')->leftJoin('appointments as a', fn ($j) => History::at($j->on('a.person_id', 'p.id'), 'a', $day))
            ->leftJoin('catalog as w', 'w.id', 'a.work')->leftJoin('catalog as e', 'e.id', 'a.employment')->leftJoin('catalog as g', 'g.id', 'p.gender')->where('p.kind', 'staff')->whereNull('p.archived_at')->whereIn('h.unit_id', $d['schools']->keys())
            ->groupBy('h.unit_id', 'g.code', 'teaching')->selectRaw('h.unit_id, g.code as gender, coalesce(w.eligible, 0) * coalesce(e.eligible, 0) as teaching, count(distinct p.id) as n')->get()->groupBy('unit_id');
        $learners = $d['cells']->groupBy('unit_id');
        $rows = [];
        foreach ($d['schools'] as $s) {
            [$key, $name, $unit] = EnrolmentReport::place($s, $by, $d['wide'], $d['home']);
            $rows[$key] ??= ['name' => $name, '_unit' => (int) $unit, 'schools' => 0, 'learners' => 0, 'staff' => 0, 'teachers' => 0, 'others' => 0, 'male' => 0, 'female' => 0];
            $row = &$rows[$key];
            $x = $staff[$s->id] ?? collect();
            $row['schools']++;
            $row['learners'] += (int) ($learners[$s->id] ?? collect())->sum('n');
            $row['staff'] += (int) $x->sum('n');
            $row['teachers'] += (int) $x->where('teaching', 1)->sum('n');
            $row['others'] += (int) $x->where('teaching', 0)->sum('n');
            $row['male'] += (int) $x->where('gender', 'gender-male')->sum('n');
            $row['female'] += (int) $x->where('gender', 'gender-female')->sum('n');
            unset($row);
        }
        usort($rows, fn ($a, $b) => [$a['name'] === 'No ward', $a['name']] <=> [$b['name'] === 'No ward', $b['name']]);
        $sum = collect(['schools', 'learners', 'staff', 'teachers', 'others', 'male', 'female'])->mapWithKeys(fn ($k) => [$k => (int) array_sum(array_column($rows, $k))])->all();
        $share = fn (int $n, int $of) => $of ? round($n * 100 / $of, 1) : 0.0;
        $rows = array_map(fn ($r) => $r + ['ratio' => self::ratio($r['learners'], $r['teachers']), 'is' => $share($r['learners'], $sum['learners']), 'was' => $share($r['teachers'], $sum['teachers']), 'percent' => ''], $rows);
        $n = $enrolment->figures($f);

        return $this->data = ['rows' => $rows, 'sum' => $sum + ['ratio' => self::ratio($sum['learners'], $sum['teachers'])], 'by' => $by, 'boys' => $n['male'], 'girls' => $n['female'], 'session' => $d['session']->name, 'day' => $day];
    }

    /** Learners for each teacher, or null where there is no teacher. */
    public static function ratio(int $learners, int $teachers): ?float
    {
        return $teachers ? round($learners / $teachers, 1) : null;
    }

    public static function say(?float $ratio): string
    {
        return $ratio === null ? 'No teacher' : number_format($ratio, 1);
    }

    public function columns(): array
    {
        $int = fn ($l) => ['label' => $l, 'type' => 'int'];

        return ['name' => ['label' => ucfirst($this->data['by'] ?? 'area'), 'type' => 'text'], 'schools' => $int('Schools'), 'learners' => $int('Learners'), 'staff' => $int('All staff'), 'teachers' => $int('Teachers'), 'others' => $int('Other staff'),
            'male' => $int('Male staff'), 'female' => $int('Female staff'), 'each' => ['label' => 'Learners per teacher', 'type' => 'text']];
    }

    public function totals(): array
    {
        return array_keys(array_filter($this->columns(), fn ($c) => $c['type'] === 'int'));
    }

    public function rows(array $f): array
    {
        return array_map(fn ($r) => $r + ['each' => $r['learners'] ? self::say($r['ratio']) : '-'], $this->data($f)['rows']);
    }

    public function result(Request $r): ReportResult
    {
        $this->data($this->filters($r));

        return parent::result($r);
    }
}
