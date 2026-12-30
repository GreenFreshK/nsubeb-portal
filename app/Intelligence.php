<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 13 statewide educational intelligence (R16). Every figure is an aggregate with its denominator, scoped to
 * the officer's units and filtered by date, session, term and school classification. Indicator definitions are
 * protected in code. Which indicators appear, their order, the title and the bar or table display are configured per
 * unit by intelligence.manage, inherited from the closest configured ancestor, and stored in registry_views.
 */
class Intelligence
{
    // code => [label, explanation of numerator and denominator]
    const INDICATORS = [
        'schools' => ['Schools', 'Active schools; open schools are those whose operation status counts as active'],
        'enrolment' => ['Enrolment', 'Learners with an open enrolment on the date, split by gender'],
        'staff' => ['Staff', 'Staff with a current posting on the date, split by group'],
        'qualified' => ['Qualified staff', 'Staff holding at least one recorded qualification / all posted staff'],
        'ratio' => ['Learners per teacher', 'Enrolled learners / posted staff whose work counts as teaching'],
        'learner_attendance' => ['Learner attendance', 'Attended records / recorded records in the period'],
        'staff_attendance' => ['Staff attendance', 'Attended records / recorded records in the period'],
        'registers' => ['Missing learner registers', 'Class registers not submitted on working days in the period / expected'],
        'performance' => ['Performance', 'Mean learner average and subject pass rate on released sheets for the term'],
        'results_pending' => ['Results not released', 'Classes in the session without a released sheet for the term / classes'],
        'coverage' => ['Curriculum coverage', 'Approved lesson notes and delivered diary periods in the term'],
        'lessons_pending' => ['Lesson notes awaiting review', 'Submitted notes not yet reviewed'],
        'inspections' => ['Inspection activity', 'Inspections reviewed / scheduled in the period'],
        'actions' => ['Open inspection actions', 'Open findings, of which overdue'],
        'materials' => ['Materials distributed', 'Item quantities issued to units in the scope during the period'],
        'library' => ['E-library use', 'Read and download events by users assigned in the scope during the period'],
        'elearning' => ['E-learning participation', 'Lesson completions and assignment submissions by learners in the scope'],
    ];

    public static function layout(int $unit): array
    {
        $path = Scope::path($unit);
        $rows = DB::table('registry_views')->where('kind', 'intelligence')->whereIn('unit_id', $path)->get()->keyBy('unit_id');
        $row = collect($path)->map(fn ($id) => $rows->get($id))->first(fn ($r) => $r !== null);
        $order = $row ? array_filter(json_decode($row->widgets, true), fn ($p) => $p > 0) : array_combine(array_keys(self::INDICATORS), range(1, count(self::INDICATORS)));
        asort($order);

        return ['title' => $row->title ?? 'Educational intelligence', 'chart' => $row->chart ?? 'bar', 'period' => $row->period ?? 30, 'indicators' => array_values(array_intersect(array_keys($order), array_keys(self::INDICATORS))), 'source' => $row?->unit_id];
    }

    /** Groups for the breakdown: each child unit with its schools, or the school itself. */
    public static function groups(int $unit, array $filters): array
    {
        $u = DB::table('units')->find($unit);
        $children = $u->kind === 'school' ? collect([$u]) : DB::table('units')->where(['parent_id' => $unit, 'active' => 1])->orderBy('position')->orderBy('name')->get();
        $out = [];
        foreach ($children as $c) {
            $schools = DB::table('units')->whereIn('id', $c->kind === 'school' ? [$c->id] : Ops::below($c->id))->where('kind', 'school')
                ->when($filters['classification'] ?? null, fn ($q, $v) => $q->where('classification_id', $v))->pluck('id')->all();
            $out[] = ['label' => $c->name, 'unit' => $c->id, 'schools' => $schools];
        }

        return $out;
    }

    public static function pct($num, $den): ?float
    {
        return $den ? round($num * 100 / $den, 1) : null;
    }

    /** Returns code => ['value' => headline, 'num' => numerator, 'den' => denominator, 'detail' => text]. */
    public static function measure(array $schools, array $ctx, array $codes): array
    {
        $day = $ctx['day'];
        $from = $ctx['from'];
        $term = $ctx['term'];
        $m = [];
        $ids = $schools ?: [0];
        $openEnrol = fn () => DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->whereIn('e.unit_id', $ids)->where('e.starts', '<=', $day)
            ->where(fn ($q) => $q->whereNull('e.ends')->orWhere('e.ends', '>', $day))->where(fn ($q) => $q->whereNull('e.closed_on')->orWhere('e.closed_on', '>', $day))
            ->where(fn ($q) => $q->whereNull('p.archived_at')->orWhereDate('p.archived_at', '>', $day));
        $posted = fn () => DB::table('postings as h')->join('people as p', 'p.id', 'h.person_id')->whereIn('h.unit_id', $ids)->where('h.starts', '<=', $day)
            ->where(fn ($q) => $q->whereNull('h.ends')->orWhere('h.ends', '>', $day))->where(fn ($q) => $q->whereNull('p.archived_at')->orWhereDate('p.archived_at', '>', $day));
        foreach ($codes as $code) {
            switch ($code) {
                case 'schools':
                    $open = DB::table('units as u')->leftJoin('school_profiles as sp', 'sp.unit_id', 'u.id')->leftJoin('catalog as o', 'o.id', 'sp.operation')->whereIn('u.id', $ids)->where('u.active', 1)->selectRaw('count(*) n, sum(coalesce(o.eligible,0)) open')->first();
                    $m[$code] = ['value' => (int) $open->n, 'num' => (int) $open->open, 'den' => (int) $open->n, 'detail' => "$open->open open"];
                    break;
                case 'enrolment':
                    $by = $openEnrol()->join('catalog as g', 'g.id', 'p.gender')->groupBy('g.name')->selectRaw('g.name, count(*) n')->pluck('n', 'name');
                    $m[$code] = ['value' => (int) $by->sum(), 'num' => (int) $by->sum(), 'den' => null, 'detail' => $by->map(fn ($n, $g) => "$g $n")->implode(', ')];
                    break;
                case 'staff':
                    $by = $posted()->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.starts', '<=', $day)->where(fn ($q) => $q->whereNull('a.ends')->orWhere('a.ends', '>', $day)))
                        ->join('catalog as g', 'g.id', 'a.group_id')->groupBy('g.name')->selectRaw('g.name, count(distinct p.id) n')->pluck('n', 'name');
                    $total = $posted()->distinct()->count('p.id');
                    $m[$code] = ['value' => $total, 'num' => $total, 'den' => null, 'detail' => $by->map(fn ($n, $g) => "$g $n")->implode(', ')];
                    break;
                case 'qualified':
                    $total = $posted()->distinct()->count('p.id');
                    $q = $posted()->whereIn('p.id', DB::table('qualifications')->where('year', '<=', substr($day, 0, 4))->select('person_id'))->distinct()->count('p.id');
                    $m[$code] = ['value' => self::pct($q, $total), 'num' => $q, 'den' => $total, 'detail' => "$q of $total"];
                    break;
                case 'ratio':
                    $learners = $openEnrol()->distinct()->count('p.id');
                    $teachers = $posted()->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.starts', '<=', $day)->where(fn ($q) => $q->whereNull('a.ends')->orWhere('a.ends', '>', $day)))
                        ->join('catalog as w', 'w.id', 'a.work')->where('w.eligible', 1)->distinct()->count('p.id');
                    $m[$code] = ['value' => $teachers ? round($learners / $teachers, 1) : null, 'num' => $learners, 'den' => $teachers, 'detail' => "$learners learners / $teachers teachers"];
                    break;
                case 'learner_attendance':
                case 'staff_attendance':
                    $a = DB::table('attendance_marks as k')->join('attendance_registers as r', 'r.id', 'k.register_id')->join('catalog as c', 'c.id', 'k.status')
                        ->whereIn('r.unit_id', $ids)->where('r.kind', $code === 'staff_attendance' ? 'staff' : 'learner')->whereBetween('r.day', [$from, $day])->selectRaw('coalesce(sum(c.eligible),0) p, count(*) n')->first();
                    $m[$code] = ['value' => self::pct($a->p, $a->n), 'num' => (int) $a->p, 'den' => (int) $a->n, 'detail' => "$a->p of $a->n records"];
                    break;
                case 'registers':
                    if (count($schools) > 200) {
                        $m[$code] = ['value' => null, 'num' => null, 'den' => null, 'detail' => 'Select a smaller area (200 schools or fewer) for register completeness'];
                        break;
                    }
                    $expected = $missing = 0;
                    foreach ($schools as $s) {
                        foreach (Attendance::summary($s, 'learner', $from, $day)[0] as $g) {
                            $expected += $g['expected'];
                            $missing += $g['missing'];
                        }
                    }
                    $m[$code] = ['value' => self::pct($missing, $expected), 'num' => $missing, 'den' => $expected, 'detail' => "$missing of $expected missing"];
                    break;
                case 'performance':
                    if (! $term) {
                        $m[$code] = ['value' => null, 'num' => null, 'den' => null, 'detail' => 'Choose a term'];
                        break;
                    }
                    $avg = $n = $pass = $complete = 0;
                    foreach (DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->whereIn('c.unit_id', $ids)->where(['s.term_id' => $term->id, 's.state' => 'released'])->limit(300)->pluck('s.id') as $sid) {
                        $res = Results::compute(DB::table('result_sheets')->find($sid));
                        foreach ($res['learners'] as $l) {
                            if ($l['average'] !== null) {
                                $avg += $l['average'];
                                $n++;
                            }
                            foreach ($l['subjects'] as $x) {
                                if ($x['total'] !== null) {
                                    $complete++;
                                    $pass += $x['pass'] ? 1 : 0;
                                }
                            }
                        }
                    }
                    $m[$code] = ['value' => $n ? round($avg / $n / 10, 1) : null, 'num' => $pass, 'den' => $complete, 'detail' => $n ? "$n learners, pass rate ".self::pct($pass, $complete).'%' : 'No released results'];
                    break;
                case 'results_pending':
                    if (! $term) {
                        $m[$code] = ['value' => null, 'num' => null, 'den' => null, 'detail' => 'Choose a term'];
                        break;
                    }
                    $classes = DB::table('class_groups')->whereIn('unit_id', $ids)->where('session', $term->parent_id)->pluck('id');
                    $released = DB::table('result_sheets')->whereIn('class_id', $classes)->where(['term_id' => $term->id, 'state' => 'released'])->count();
                    $m[$code] = ['value' => $classes->count() - $released, 'num' => $classes->count() - $released, 'den' => $classes->count(), 'detail' => ($classes->count() - $released).' of '.$classes->count().' classes'];
                    break;
                case 'coverage':
                    $notes = $term ? DB::table('lesson_notes')->whereIn('unit_id', $ids)->where('term_id', $term->id)->selectRaw("count(*) n, coalesce(sum(state='approved'),0) a")->first() : (object) ['n' => 0, 'a' => 0];
                    $diary = DB::table('diary_entries as d')->join('catalog as c', 'c.id', 'd.delivery')->whereIn('d.unit_id', $ids)->whereBetween('d.day', [$term->starts ?? $from, min($term->ends ?? $day, $day)])->selectRaw('count(*) n, coalesce(sum(c.eligible),0) e')->first();
                    $m[$code] = ['value' => self::pct($diary->e, $diary->n), 'num' => (int) $diary->e, 'den' => (int) $diary->n, 'detail' => "$notes->a of $notes->n notes approved, $diary->e of $diary->n periods delivered"];
                    break;
                case 'lessons_pending':
                    $p = DB::table('lesson_notes')->whereIn('unit_id', $ids)->where('state', 'submitted')->count();
                    $m[$code] = ['value' => $p, 'num' => $p, 'den' => null, 'detail' => "$p awaiting review"];
                    break;
                case 'inspections':
                    $i = DB::table('inspections')->whereIn('unit_id', $ids)->where('state', '!=', 'cancelled')->whereBetween('planned_on', [$from, $day])->selectRaw("count(*) n, coalesce(sum(state='reviewed'),0) r")->first();
                    $m[$code] = ['value' => (int) $i->n, 'num' => (int) $i->r, 'den' => (int) $i->n, 'detail' => "$i->r of $i->n reviewed"];
                    break;
                case 'actions':
                    $f = DB::table('findings')->whereIn('unit_id', $ids)->whereIn('state', ['open', 'in_progress'])->selectRaw('count(*) n, coalesce(sum(due < ?),0) late', [$day])->first();
                    $m[$code] = ['value' => (int) $f->n, 'num' => (int) $f->late, 'den' => (int) $f->n, 'detail' => "$f->late overdue"];
                    break;
                case 'materials':
                    $q = DB::table('stock_moves as s')->join('requisitions as q', DB::raw("concat('REQ-', q.id)"), '=', 's.reference')->whereIn('q.unit_id', $ids)->where('s.kind', 'issue')
                        ->whereBetween(DB::raw('date(s.created_at)'), [$from, $day])->sum(DB::raw('-s.quantity'));
                    $m[$code] = ['value' => (int) $q, 'num' => (int) $q, 'den' => null, 'detail' => "$q items issued"];
                    break;
                case 'library':
                    $users = DB::table('assignments')->whereIn('unit_id', $ids)->whereNull('revoked_at')->select('user_id');
                    $l = DB::table('library_access')->whereIn('user_id', $users)->whereIn('action', ['read', 'download'])->whereBetween(DB::raw('date(created_at)'), [$from, $day])->count();
                    $m[$code] = ['value' => $l, 'num' => $l, 'den' => null, 'detail' => "$l uses"];
                    break;
                case 'elearning':
                    $learners = DB::table('enrolments')->whereIn('unit_id', $ids)->where('current', 1)->select('person_id');
                    $done = DB::table('lesson_progress')->whereIn('person_id', $learners)->whereNotNull('completed_at')->whereBetween(DB::raw('date(completed_at)'), [$from, $day])->count();
                    $subs = DB::table('submissions')->whereIn('person_id', $learners)->whereBetween(DB::raw('date(created_at)'), [$from, $day])->count();
                    $m[$code] = ['value' => $done, 'num' => $done, 'den' => null, 'detail' => "$done completions, $subs submissions"];
                    break;
            }
        }

        return $m;
    }

    public function index(Request $r)
    {
        $units = Ops::units('intelligence.view');
        abort_if($units->isEmpty(), 403);
        $f = $r->validate(['unit' => 'nullable|integer', 'day' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'from' => 'nullable|date_format:Y-m-d', 'term' => 'nullable|integer',
            'classification' => 'nullable|integer|exists:classifications,id', 'export' => 'nullable|in:xlsx,pdf']);
        $unit = (int) ($f['unit'] ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $layout = self::layout($unit);
        $day = $f['day'] ?? today()->toDateString();
        $from = $f['from'] ?? \Carbon\Carbon::parse($day)->subDays($layout['period'])->toDateString();
        app(Education::class)->check($from <= $day && \Carbon\Carbon::parse($from)->diffInDays($day) <= 400, 'Choose a period of at most 400 days ending on the date.');
        $terms = \App\AcademicCalendar::datedTerms();
        // Between terms (a holiday) the current term is shown, not nothing.
        $term = $terms->firstWhere('id', $f['term'] ?? 0) ?? $terms->first(fn ($t) => $t->starts <= $day && $t->ends >= $day)
            ?? $terms->firstWhere('id', (int) (\App\AcademicCalendar::current('term')->id ?? 0));
        $ctx = compact('day', 'from', 'term');
        $groups = array_slice(self::groups($unit, $f), 0, Ops::policy($unit, 'intelligence_rows'));
        $codes = $layout['indicators'];
        $rows = array_map(fn ($g) => $g + ['m' => self::measure($g['schools'], $ctx, $codes)], $groups);
        $total = self::measure(array_merge(...array_map(fn ($g) => $g['schools'], $groups) ?: [[]]), $ctx, $codes);
        if ($f['export'] ?? null) {
            $headers = array_merge(['Unit', 'Schools'], array_map(fn ($c) => self::INDICATORS[$c][0], $codes));
            $data = array_map(fn ($row) => array_merge([$row['label'], count($row['schools'])], array_map(fn ($c) => trim(($row['m'][$c]['value'] ?? '').' '.($row['m'][$c]['detail'] ?? '')), $codes)), $rows);
            $data[] = array_merge(['Total', array_sum(array_map(fn ($g) => count($g['schools']), $groups))], array_map(fn ($c) => trim(($total[$c]['value'] ?? '').' '.($total[$c]['detail'] ?? '')), $codes));

            if ($f['export'] === 'pdf') {
                // Long format keeps the PDF readable on A4 whatever the number of indicators.
                $long = [];
                foreach (array_merge($rows, [['label' => 'Total', 'm' => $total]]) as $row) {
                    foreach ($codes as $c) {
                        $long[] = [$row['label'], self::INDICATORS[$c][0], $row['m'][$c]['value'] ?? 'n/a', $row['m'][$c]['detail'] ?? ''];
                    }
                }
                $headers = ['Unit', 'Indicator', 'Value', 'Numerator and denominator'];
                $data = $long;
            }

            return Ops::export($f['export'], $layout['title'], $headers, $data, 'intelligence', ['Unit' => $units[$unit]->name, 'Period' => "$from to $day", 'Term' => $term->name ?? 'None']);
        }
        $classifications = DB::table('classifications')->where('active', 1)->orderBy('position')->get();
        $manage = Ops::can('intelligence.manage', $unit);

        return view('operations.intelligence', compact('units', 'unit', 'layout', 'rows', 'total', 'codes', 'terms', 'term', 'day', 'from', 'classifications', 'manage', 'f'));
    }

    public function configure(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'title' => 'required|string|max:120', 'chart' => 'required|in:bar,table', 'period' => 'required|integer|min:1|max:400', 'position' => 'required|array', 'position.*' => 'nullable|integer|min:0|max:99']);
        Ops::allow('intelligence.manage', $d['unit']);
        $widgets = array_map('intval', array_intersect_key($d['position'], self::INDICATORS));
        app(Education::class)->check(count(array_filter($widgets)) > 0, 'Show at least one indicator.');

        return DB::transaction(function () use ($d, $widgets) {
            $key = ['kind' => 'intelligence', 'unit_id' => $d['unit']];
            $old = DB::table('registry_views')->where($key)->lockForUpdate()->first();
            DB::table('registry_views')->updateOrInsert($key, ['title' => $d['title'], 'widgets' => json_encode($widgets), 'columns' => '[]', 'chart' => $d['chart'], 'period' => $d['period']]);
            Registry::audit('intelligence.layout', ['before' => $old, 'after' => $key + $d]);

            return redirect('/intelligence?unit='.$d['unit'])->with('status', 'Layout saved. Units below inherit it unless they configure their own.');
        });
    }
}
