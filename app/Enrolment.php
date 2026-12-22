<?php

namespace App;

use App\Reports\EnrolmentCharts;
use App\Reports\EnrolmentReport;
use App\Reports\EnrolmentTrend;
use App\Reports\Reports;
use App\Reports\StaffingReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Enrolment figures, /enrolment, and the page where a school fills in what they need, /enrolment/details: the date of
 * birth and whether the parents are alive, a whole class at once (owner request, 19 December 2026).
 */
class Enrolment
{
    const PER_PAGE = 100;

    public function __construct(private Education $e) {}

    public function index(Request $r)
    {
        $report = new EnrolmentReport;
        $schools = EnrolmentReport::schools();
        abort_if($schools->isEmpty(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS), 'table' => 'nullable|in:'.implode(',', array_keys(EnrolmentReport::TABLES))]);
        if ($r->filled('export')) {
            return Reports::export($report->only($r->input('table') ?: 'class')->result($r), $r->input('export'));
        }
        $f = $report->filters($r);
        $report->data($f);
        $one = $f['school'] ?? null;
        $tables = [];
        foreach (array_keys(EnrolmentReport::TABLES) as $t) {
            if (! in_array($t, ['school', 'area'], true) || ! $one) {
                $tables[$t] = $report->only($t)->result($r);
            }
        }

        return view('enrolment', ['figures' => $report->figures($f), 'tables' => $tables, 'f' => $f, 'query' => array_intersect_key($f, array_flip(['session', 'lgea', 'zone', 'school', 'by'])), 'schools' => $schools, 'sessions' => EnrolmentReport::sessions(),
            'day' => $report->data($f)['day'], 'fill' => Ops::can('learner.enrol', $one ? (int) $one : null), 'promote' => Ops::can('learner.enrol')]);
    }

    // ---- Charts and poster --------------------------------------------------------------------------------------

    /** What the charts show, for the page and the poster. */
    private static function drawing(EnrolmentReport $report, array $f): array
    {
        $d = $report->data($f);
        $school = $d['one'] ? $d['schools']->first() : null;
        $lgea = ($f['lgea'] ?? null) ? $d['schools']->first()?->lgea : null;
        $zone = ($f['zone'] ?? null) ? $d['schools']->first()?->zone : null;
        $brand = Branding::current();

        return ['session' => $d['session']->name, 'place' => $school ? $school->name.', '.$school->lgea : ($zone ? "$zone, $lgea" : ($lgea ?? 'All local governments of '.$brand['state_name'])), 'by' => $d['by'],
            'areas' => $report->areas($f), 'ages' => $report->agePairs($f), 'figures' => $report->figures($f), 'source' => 'Source: '.$brand['short_name'].' Education Management Information System', 'printed' => 'Printed '.today()->format('j F Y'),
            'sample' => DB::table('people')->where('extra', 'like', '%"sample":true%')->whereNull('archived_at')->exists()];
    }

    public function charts(Request $r)
    {
        abort_if(($schools = EnrolmentReport::schools())->isEmpty(), 403);
        $report = new EnrolmentReport;
        $f = $report->filters($r);
        $c = self::drawing($report, $f);

        return view('enrolment-charts', ['c' => $c, 'f' => $f, 'figures' => $c['figures'], 'query' => array_intersect_key($f, array_flip(['session', 'lgea', 'zone', 'school', 'by'])), 'schools' => $schools, 'sessions' => EnrolmentReport::sessions(), 'day' => $report->data($f)['day']]);
    }

    /** One page to print and show to the Board, from A4 to a banner. */
    public function poster(Request $r)
    {
        abort_if(EnrolmentReport::schools()->isEmpty(), 403);
        $size = $r->validate(['size' => 'required|in:'.implode(',', array_keys(EnrolmentCharts::SIZES))])['size'];
        $report = new EnrolmentReport;
        $f = $report->filters($r);
        $c = self::drawing($report, $f);
        Registry::audit('report.poster', ['size' => $size, 'session' => $f['session'], 'lgea' => $f['lgea'] ?? null, 'zone' => $f['zone'] ?? null, 'school' => $f['school'] ?? null]);
        $name = \Illuminate\Support\Str::slug("enrolment {$c['place']} {$c['session']} $size").'.pdf';

        return response(EnrolmentCharts::pdf($c, $size), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    // ---- Over the sessions --------------------------------------------------------------------------------------

    public function trends(Request $r)
    {
        abort_if(($schools = EnrolmentReport::schools())->isEmpty(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS), 'table' => 'nullable|in:'.implode(',', array_keys(EnrolmentTrend::TABLES))]);
        $trend = new EnrolmentTrend;
        if ($r->filled('export')) {
            return Reports::export($trend->only($r->input('table') ?: 'sessions')->result($r), $r->input('export'));
        }
        $f = $trend->filters($r);
        $d = $trend->data($f);

        return view('enrolment-trends', ['d' => $d, 'f' => $f, 'query' => array_intersect_key($f, array_flip(['session', 'lgea', 'zone', 'school', 'by', 'last'])), 'schools' => $schools, 'sessions' => EnrolmentReport::sessions(), 'place' => self::drawing(new EnrolmentReport, $f)['place'],
            'tables' => collect(array_keys(EnrolmentTrend::TABLES))->mapWithKeys(fn ($t) => [$t => $trend->only($t)->result($r)])->all()]);
    }

    public function trendPoster(Request $r)
    {
        abort_if(EnrolmentReport::schools()->isEmpty(), 403);
        $size = $r->validate(['size' => 'required|in:'.implode(',', array_keys(EnrolmentCharts::SIZES))])['size'];
        $trend = new EnrolmentTrend;
        $f = $trend->filters($r);
        $d = $trend->data($f);
        $this->e->check(count($d['rows']) > 1, 'There is only one session so far, so there is nothing to compare.');
        [$was, $now] = array_slice($d['rows'], -2);
        $c = ['rows' => $d['rows'], 'areas' => $d['areas'], 'by' => $d['by'], 'figures' => $now, 'deltas' => array_map(fn ($k) => $now[$k] === $was[$k] ? 'No change' : EnrolmentTrend::signed($now[$k] - $was[$k]).($was[$k] ? ' ('.EnrolmentTrend::percent($was[$k], $now[$k]).')' : ''), ['total', 'male', 'female', 'orphans', 'repeaters', 'dropouts'])]
            + self::drawing(new EnrolmentReport, $f);
        Registry::audit('report.poster', ['trend' => $f['last'], 'size' => $size, 'session' => $f['session'], 'lgea' => $f['lgea'] ?? null, 'zone' => $f['zone'] ?? null, 'school' => $f['school'] ?? null]);
        $name = \Illuminate\Support\Str::slug("enrolment over the sessions {$c['place']} {$c['session']} $size").'.pdf';

        return response(EnrolmentCharts::pdf($c, $size), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    // ---- Staff and learners -------------------------------------------------------------------------------------

    public function staffing(Request $r)
    {
        abort_if(($schools = EnrolmentReport::schools())->isEmpty(), 403);
        $r->validate(['export' => 'nullable|in:'.implode(',', Reports::FORMATS)]);
        $report = new StaffingReport;
        if ($r->filled('export')) {
            return Reports::export($report->result($r), $r->input('export'));
        }
        $f = $report->filters($r);

        return view('staffing', ['d' => $report->data($f), 't' => $report->result($r), 'f' => $f, 'query' => array_intersect_key($f, array_flip(['session', 'lgea', 'zone', 'school', 'by'])), 'schools' => $schools, 'sessions' => EnrolmentReport::sessions(), 'place' => self::drawing(new EnrolmentReport, $f)['place']]);
    }

    public function staffingPoster(Request $r)
    {
        abort_if(EnrolmentReport::schools()->isEmpty(), 403);
        $size = $r->validate(['size' => 'required|in:'.implode(',', array_keys(EnrolmentCharts::SIZES))])['size'];
        $report = new StaffingReport;
        $f = $report->filters($r);
        $c = ['staffing' => $report->data($f)] + self::drawing(new EnrolmentReport, $f);
        Registry::audit('report.poster', ['staffing' => true, 'size' => $size, 'session' => $f['session'], 'lgea' => $f['lgea'] ?? null, 'zone' => $f['zone'] ?? null, 'school' => $f['school'] ?? null]);
        $name = \Illuminate\Support\Str::slug("staff and learners {$c['place']} {$c['session']} $size").'.pdf';

        return response(EnrolmentCharts::pdf($c, $size), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    // ---- Dates of birth and parents ---------------------------------------------------------------------------

    private function schools()
    {
        return $this->e->units('learner.enrol')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
    }

    private static function learners(int $unit)
    {
        return DB::table('people as p')->join('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1)->whereNull('e.closed_on'))
            ->leftJoin('placements as pl', fn ($j) => $j->on('pl.person_id', 'p.id')->where('pl.current', 1))->leftJoin('class_groups as c', 'c.id', 'pl.class_id')->leftJoin('catalog as s', 's.id', 'c.session')
            ->where('e.unit_id', $unit)->whereNull('p.archived_at')->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id');
    }

    public function details(Request $r)
    {
        $r->validate(['class' => ['nullable', 'regex:/^(none|\d{1,18})$/D'], 'missing' => 'nullable|boolean']);
        $schools = $this->schools();
        abort_if($schools->isEmpty(), 403);
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 403);
        $school = $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
        $classes = $school ? self::learners((int) $school->id)->reorder()->groupBy('c.id', 'c.name', 's.name')->orderByDesc('s.name')->orderBy('c.name')->select('c.id', 'c.name', 's.name as session')
            ->selectRaw('count(*) as n, sum(p.birth is null or p.orphan is null) as missing')->get() : collect();
        $class = (string) $r->input('class', '');
        $rows = $school ? self::learners((int) $school->id)->when($class !== '', fn ($q) => $class === 'none' ? $q->whereNull('c.id') : $q->where('c.id', (int) $class))
            ->when($r->boolean('missing'), fn ($q) => $q->where(fn ($b) => $b->whereNull('p.birth')->orWhereNull('p.orphan')))
            ->select('p.id', 'p.identifier', 'p.first_name', 'p.middle_name', 'p.surname', 'p.birth', 'p.orphan', 'c.name as class')->paginate(self::PER_PAGE)->withQueryString() : null;

        return view('enrolment-details', ['schools' => $schools, 'school' => $school, 'classes' => $classes, 'class' => $class, 'missing' => $r->boolean('missing'), 'rows' => $rows,
            'orphans' => DB::table('catalog')->where(['type' => 'orphan', 'active' => 1])->orderBy('position')->orderBy('id')->get(['id', 'name'])]);
    }

    public function save(Request $r)
    {
        $unit = (int) $r->validate(['school' => 'required|integer'])['school'];
        $this->e->allow('learner.enrol', $unit);
        $d = $r->validate(['birth' => 'required|array|max:'.self::PER_PAGE, 'birth.*' => 'nullable|date_format:Y-m-d|before:today|after:1950-01-01', 'orphan' => 'array', 'orphan.*' => 'nullable|integer|exists:catalog,id,type,orphan,active,1'],
            ['birth.*.before' => 'A date of birth cannot be in the future.', 'birth.*.after' => 'Check the year of the date of birth.', 'birth.*.date_format' => 'Choose the date of birth from the calendar.']);
        $changed = DB::transaction(function () use ($d, $unit) {
            $n = 0;
            foreach (self::learners($unit)->whereIn('p.id', array_keys($d['birth']))->select('p.id', 'p.birth', 'p.orphan')->lockForUpdate()->get() as $p) {
                $new = ['birth' => $d['birth'][$p->id] ?: null, 'orphan' => ($d['orphan'][$p->id] ?? null) ?: null];
                if ($new['birth'] !== $p->birth || (int) $new['orphan'] !== (int) $p->orphan) {
                    DB::table('people')->where('id', $p->id)->update($new + ['updated_at' => now()]);
                    $n++;
                }
            }
            $n && Registry::audit('learner.details_saved', ['unit' => $unit, 'count' => $n]);

            return $n;
        });

        return back()->with('status', $changed ? "$changed ".\Illuminate\Support\Str::plural('learner', $changed).' updated.' : 'Nothing was changed.');
    }
}
