<?php

namespace App\Reports;

use App\Intelligence;
use App\Ops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Term and session comparison (owner request, 18 December 2026: "compare data as much as possible including termly
 * data"). Puts 2 to 6 periods side by side for one unit and its child units. Every figure comes from
 * Intelligence::measure, so it equals the Educational intelligence page for the same period: a period's figures are
 * taken over its own dates (start to vacation, or to today while it runs), and point-in-time figures (enrolment,
 * staff, ratio) on its last day. Term-only indicators (performance, results, coverage) need terms, not sessions.
 */
class CompareReport extends Definition
{
    // indicator => [label, which way is better: 1 higher, -1 lower, 0 neither, term-only]
    const MEASURES = [
        'enrolment' => ['Learners enrolled (end of period)', 1, false],
        'staff' => ['Staff posted (end of period)', 1, false],
        'qualified' => ['Qualified staff %', 1, false],
        'ratio' => ['Learners per teacher', -1, false],
        'learner_attendance' => ['Learner attendance %', 1, false],
        'staff_attendance' => ['Staff attendance %', 1, false],
        'registers' => ['Missing learner registers %', -1, false],
        'performance' => ['Average score %', 1, true],
        'pass_rate' => ['Subject pass rate %', 1, true],
        'results_pending' => ['Classes without released results', -1, true],
        'coverage' => ['Lesson periods delivered %', 1, true],
        'inspections' => ['Inspections', 0, false],
        'materials' => ['Materials issued', 0, false],
        'library' => ['E-library uses', 0, false],
        'elearning' => ['E-learning completions', 0, false],
    ];

    const MAX_PERIODS = 6;

    private array $periods = [];

    public function key(): string
    {
        return 'period-comparison';
    }

    public function title(): string
    {
        return 'Term and session comparison';
    }

    public function permission(): string
    {
        return 'intelligence.view';
    }

    public function scope(): string
    {
        return 'Units you may see for educational intelligence';
    }

    /** Recorded terms and sessions, newest first, for the pickers. */
    public static function choices(): \Illuminate\Support\Collection
    {
        return DB::table('catalog as c')->leftJoin('catalog as s', 's.id', 'c.parent_id')->whereIn('c.type', ['term', 'session'])->where('c.active', 1)->whereNotNull('c.starts')
            ->orderByDesc('c.starts')->orderBy('c.type')->get(['c.id', 'c.type', 'c.name', 'c.starts', 'c.ends', 'c.parent_id', 's.name as session'])
            ->each(fn ($p) => $p->label = $p->type === 'term' ? "$p->name, $p->session" : "Session $p->name");
    }

    /** Default: the latest term that has started and the same term one and two sessions earlier. */
    public static function defaults(): array
    {
        $terms = self::choices()->where('type', 'term')->filter(fn ($t) => $t->starts <= today()->toDateString());
        $latest = $terms->first();
        if (! $latest) {
            return [];
        }

        return $terms->where('name', $latest->name)->take(3)->reverse()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function filters(Request $r): array
    {
        $units = Ops::units('intelligence.view');
        $f = $r->validate(['periods' => 'nullable|array|max:'.self::MAX_PERIODS, 'periods.*' => 'integer', 'unit' => 'nullable|integer',
            'measures' => 'nullable|array', 'measures.*' => 'in:'.implode(',', array_keys(self::MEASURES)), 'classification' => 'nullable|integer|exists:classifications,id']);
        $f['unit'] = (int) ($f['unit'] ?? $units->keys()->first());
        abort_unless($units->has($f['unit']), 403);
        $choices = self::choices()->keyBy('id');
        $ids = array_values(array_unique(array_filter($f['periods'] ?? self::defaults(), fn ($id) => $choices->has($id))));
        app(\App\Education::class)->check(count($ids) >= 2, 'Choose at least two terms or sessions to compare.');
        // Oldest first, so the change column reads from the earliest to the latest period.
        $this->periods = collect($ids)->map(fn ($id) => $choices[$id])->sortBy('starts')->values()->all();
        $f['periods'] = array_map(fn ($p) => (int) $p->id, $this->periods);
        $f['measures'] = $f['measures'] ?? array_keys(self::MEASURES);

        return $f;
    }

    public function describe(array $f): array
    {
        return ['Unit' => DB::table('units')->where('id', $f['unit'])->value('name'), 'Periods' => implode(' · ', array_map(fn ($p) => $p->label, $this->periods)),
            'School type' => ($f['classification'] ?? null) ? DB::table('classifications')->where('id', $f['classification'])->value('name') : 'All',
            'Indicators' => count($f['measures']).' of '.count(self::MEASURES)];
    }

    public function columns(): array
    {
        $cols = ['area' => ['label' => 'Area', 'type' => 'text'], 'indicator' => ['label' => 'Indicator', 'type' => 'text']];
        foreach ($this->periods as $i => $p) {
            $cols["p$i"] = ['label' => $p->label, 'type' => 'text'];
        }

        return $cols + ['change' => ['label' => 'Change', 'type' => 'text'], 'trend' => ['label' => 'Trend', 'type' => 'text']];
    }

    public function periods(): array
    {
        return $this->periods;
    }

    /** Figures for one set of schools in one period, keyed by measure. */
    private function figures(array $schools, $p, array $codes): array
    {
        $today = today()->toDateString();
        if ($p->starts > $today) {
            return array_fill_keys($codes, ['value' => null, 'note' => 'Not started']);
        }
        $term = $p->type === 'term' ? $p : null;
        $ctx = ['day' => min($p->ends ?? $today, $today), 'from' => $p->starts, 'term' => $term];
        $wanted = array_values(array_unique(array_map(fn ($c) => $c === 'pass_rate' ? 'performance' : $c, array_filter($codes, fn ($c) => $term || ! self::MEASURES[$c][2]))));
        $m = Intelligence::measure($schools, $ctx, $wanted);
        $out = [];
        foreach ($codes as $c) {
            if (! $term && self::MEASURES[$c][2]) {
                $out[$c] = ['value' => null, 'note' => 'Terms only'];
            } elseif ($c === 'pass_rate') {
                $out[$c] = ['value' => Intelligence::pct($m['performance']['num'], $m['performance']['den']), 'note' => ''];
            } else {
                $out[$c] = ['value' => $m[$c]['value'] ?? null, 'note' => ''];
            }
        }

        return $out;
    }

    public static function trend(?float $first, ?float $last, int $better): array
    {
        if ($first === null || $last === null) {
            return ['', ''];
        }
        $diff = round($last - $first, 1);
        $pct = $first != 0.0 && $diff != 0.0 ? ' ('.($diff > 0 ? '+' : '').round($diff * 100 / abs($first), 1).'%)' : '';
        $change = ($diff > 0 ? '+' : '').(fmod($diff, 1.0) == 0.0 ? number_format($diff) : $diff).$pct;
        $trend = match (true) {
            $diff == 0.0 => 'No change',
            $better === 0 => $diff > 0 ? 'Up' : 'Down',
            ($diff > 0) === ($better > 0) => 'Better',
            default => 'Worse',
        };

        return [$change, $trend];
    }

    public function rows(array $f): array
    {
        $groups = array_slice(Intelligence::groups($f['unit'], $f), 0, Ops::policy($f['unit'], 'intelligence_rows'));
        $all = array_merge(...array_map(fn ($g) => $g['schools'], $groups) ?: [[]]);
        $areas = array_merge([['label' => DB::table('units')->where('id', $f['unit'])->value('name').' (all)', 'unit' => $f['unit'], 'schools' => $all, 'total' => true]], count($groups) > 1 ? $groups : []);
        $rows = [];
        foreach ($areas as $a) {
            $byPeriod = array_map(fn ($p) => $this->figures($a['schools'], $p, $f['measures']), $this->periods);
            foreach ($f['measures'] as $c) {
                $row = ['area' => $a['label'], 'indicator' => self::MEASURES[$c][0]];
                $values = [];
                foreach ($this->periods as $i => $p) {
                    $v = $byPeriod[$i][$c];
                    $values[] = $v['value'];
                    $row["p$i"] = $v['value'] === null ? ($v['note'] ?: 'n/a') : (is_float($v['value']) ? number_format($v['value'], 1) : number_format((int) $v['value']));
                }
                $known = array_values(array_filter($values, fn ($v) => $v !== null));
                [$row['change'], $row['trend']] = count($known) >= 2 ? self::trend((float) $known[0], (float) end($known), self::MEASURES[$c][1]) : ['', ''];
                $rows[] = $row + ['_unit' => (int) $a['unit'], '_measure' => $c, '_total' => $a['total'] ?? false, '_values' => $values];
            }
        }

        return $rows;
    }
}
