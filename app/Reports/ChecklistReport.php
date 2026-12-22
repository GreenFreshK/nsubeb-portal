<?php

namespace App\Reports;

use App\AcademicCalendar;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pre-close checklist for a session or term: what is still outstanding in each school before HQ closes the period.
 * One row per school and check, so the screen, PDF and Excel carry the same items. Scope: Registry::units(user,
 * calendar.manage). Closing is still possible; HQ confirms it reviewed these items.
 */
class ChecklistReport extends Definition
{
    /** Check keys, labels and the advice shown with each. */
    const SECTIONS = [
        'results' => ['Result sheets not yet approved', 'Approve or return the sheets before closing, or results stay unfinished for the period.'],
        'registers' => ['No learner attendance register', 'The school has enrolled learners but recorded no learner register in the period.'],
        'transfers' => ['Transfers awaiting a decision', 'Pending learner or staff transfers into or out of the school.'],
        'promotions' => ['Learners without a promotion decision', 'Each learner of the session is promoted, repeating or dropped out. Schools decide under Promotion.'],
        'subjects' => ['Classes without subjects', 'Classes in the session with no subjects assigned, so no scores can be entered for them.'],
    ];

    private ?object $period = null;

    public function key(): string
    {
        return 'pre-close-checklist';
    }

    public function title(): string
    {
        return 'Pre-close checklist'.($this->period ? ': '.$this->label() : '');
    }

    public function permission(): string
    {
        return 'calendar.manage';
    }

    public function scope(): string
    {
        return 'Schools under your calendar authority';
    }

    public function filters(Request $r): array
    {
        $f = $r->validate(['check' => 'required|integer']);
        $this->period = DB::table('catalog')->whereIn('type', ['session', 'term'])->where('active', 1)->find($f['check']);
        abort_unless($this->period, 404);

        return $f;
    }

    public function label(): string
    {
        $p = $this->period;

        return $p->type === 'term' ? $p->name.', '.DB::table('catalog')->where('id', $p->parent_id)->value('name') : $p->name.' session';
    }

    public function describe(array $f): array
    {
        $rows = collect($this->rows($f))->groupBy('_section');
        $out = ['Period' => $this->label(), 'Status' => ucfirst(AcademicCalendar::status($this->period))];
        foreach (self::SECTIONS as $key => [$label]) {
            $out[$label] = (string) ($rows[$key] ?? collect())->count().' school(s)';
        }

        return $out;
    }

    public function columns(): array
    {
        return ['section' => ['label' => 'Check', 'type' => 'text'], 'lgea' => ['label' => 'LGEA', 'type' => 'text'], 'school' => ['label' => 'School', 'type' => 'text'],
            'detail' => ['label' => 'What is outstanding', 'type' => 'text'], 'count' => ['label' => 'Count', 'type' => 'int']];
    }

    private array $cache = [];

    public function rows(array $f): array
    {
        return $this->cache[$this->period->id] ??= $this->build();
    }

    private function build(): array
    {
        $p = $this->period;
        $session = $p->type === 'session' ? $p : DB::table('catalog')->find($p->parent_id);
        $terms = $p->type === 'session' ? DB::table('catalog')->where(['type' => 'term', 'parent_id' => $p->id, 'active' => 1])->get() : collect([$p]);
        $termIds = $terms->pluck('id');
        $schools = app(Registry::class)->units(auth()->user(), 'calendar.manage')->where('units.kind', 'school')->where('units.active', 1)
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->select('units.id', 'units.name', 'l.name as lgea')->get()->keyBy('id');
        $ids = $schools->keys();
        $rows = [];
        $add = function (string $section, int $unit, string $detail, int $count) use (&$rows, $schools) {
            $s = $schools[$unit] ?? null;
            if ($s) {
                $rows[] = ['section' => self::SECTIONS[$section][0], 'lgea' => $s->lgea ?? '-', 'school' => $s->name, 'detail' => $detail, 'count' => $count, '_unit' => $unit, '_section' => $section];
            }
        };
        $sheets = DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->whereIn('s.term_id', $termIds)->whereIn('s.state', ['draft', 'submitted'])
            ->whereIn('c.unit_id', $ids)->groupBy('c.unit_id')->selectRaw("c.unit_id, count(*) n, sum(s.state = 'submitted') submitted")->get();
        foreach ($sheets as $s) {
            $add('results', (int) $s->unit_id, ((int) $s->n - (int) $s->submitted).' in draft, '.(int) $s->submitted.' submitted for approval', (int) $s->n);
        }
        $from = $terms->min('starts');
        $to = min((string) $terms->max('ends'), today()->toDateString());
        if ($from && $from <= $to) {
            $with = DB::table('attendance_registers')->where('kind', 'learner')->whereIn('unit_id', $ids)->whereBetween('day', [$from, $to])->distinct()->pluck('unit_id')->flip();
            $learners = DB::table('enrolments')->where('current', 1)->whereNull('closed_on')->whereIn('unit_id', $ids)->groupBy('unit_id')->selectRaw('unit_id, count(*) n')->pluck('n', 'unit_id');
            foreach ($learners as $unit => $n) {
                if (! isset($with[$unit])) {
                    $add('registers', (int) $unit, "$n learner(s) enrolled; no register from ".date('j M Y', strtotime($from)).' to '.date('j M Y', strtotime($to)), (int) $n);
                }
            }
        }
        $moves = DB::table('movements')->where('pending', 1)->where(fn ($q) => $q->whereIn('source', $ids)->orWhereIn('destination', $ids))->get(['source', 'destination']);
        foreach ($ids as $unit) {
            $out = $moves->where('source', $unit)->count();
            $in = $moves->where('destination', $unit)->count();
            if ($out + $in) {
                $add('transfers', (int) $unit, "$out leaving, $in arriving", $out + $in);
            }
        }
        if ($p->type === 'session') {
            $undecided = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->join('enrolments as e', 'e.id', 'pl.enrolment_id')->where(['c.session' => $p->id, 'pl.current' => 1])->whereNull('e.closed_on')->whereIn('c.unit_id', $ids)
                ->whereNotExists(fn ($q) => $q->from('promotions as m')->whereColumn('m.person_id', 'pl.person_id')->where(['m.from_session' => $p->id, 'm.live' => 1]))->groupBy('c.unit_id')->selectRaw('c.unit_id, count(*) n')->get();
            foreach ($undecided as $u) {
                $add('promotions', (int) $u->unit_id, "$u->n learner(s) without a decision", (int) $u->n);
            }
        }
        if ($session) {
            $empty = DB::table('class_groups as c')->where('c.session', $session->id)->whereIn('c.unit_id', $ids)
                ->whereNotExists(fn ($q) => $q->from('level_subjects as cs')->whereColumn('cs.unit_id', 'c.unit_id')->whereColumn('cs.level', 'c.level')->where('cs.active', 1))
                ->groupBy('c.unit_id')->selectRaw('c.unit_id, count(*) n, group_concat(c.name order by c.name separator ", ") names')->get();
            foreach ($empty as $e) {
                $add('subjects', (int) $e->unit_id, \Illuminate\Support\Str::limit($e->names, 120), (int) $e->n);
            }
        }
        $order = array_flip(array_keys(self::SECTIONS));
        usort($rows, fn ($a, $b) => [$order[$a['_section']], $a['lgea'], $a['school']] <=> [$order[$b['_section']], $b['lgea'], $b['school']]);

        return $rows;
    }
}
