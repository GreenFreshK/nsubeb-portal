<?php

namespace App\Reports;

use App\AcademicCalendar;
use App\ClassArms;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Enrolment figures of a session (owner request, 19 December 2026): classes, ages, orphans, what became of last
 * session's learners, dropout reasons and schools, each split by gender where it helps. One object holds the counts, so
 * every table on the page and every export comes from the same numbers.
 *
 * Who is counted: in the current session the learners enrolled now, and those already promoted out of it; in another one
 * everybody who was in a class.
 * Ages are worked out from the date of birth on the first day of the session; nobody types an age and no age is refused.
 */
class EnrolmentReport extends Definition
{
    const TABLES = ['class' => 'Enrolment by class', 'area' => 'Enrolment by area', 'age' => 'Age distribution', 'ageclass' => 'Ages in each class', 'orphan' => 'Orphans', 'outcome' => 'Promotion, repeating and dropout', 'dropout' => 'Why learners dropped out', 'repeat' => 'Why learners are repeating', 'school' => 'Enrolment by school'];

    // What the figures can be compared by. One school is always shown by class.
    const COMPARE = ['lgea' => 'local government', 'zone' => 'ward', 'school' => 'school'];

    private ?array $data = null;

    private string $table = 'class';

    public function only(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    public function key(): string
    {
        return 'enrolment-'.$this->table;
    }

    public function title(): string
    {
        return $this->table === 'area' && $this->data ? 'Enrolment by '.$this->data['by'] : self::TABLES[$this->table];
    }

    public function permission(): string
    {
        return 'reports.export';
    }

    public static function schools()
    {
        return app(Registry::class)->units(auth()->user(), 'reports.export')->where('units.kind', 'school')->where('units.active', 1)
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->leftJoin('zones as z', 'z.id', 'units.zone_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.id as lgea_id', 'l.name as lgea', 'z.id as zone_id', 'z.name as zone']);
    }

    /** Sessions with classes, and the current one. */
    public static function sessions()
    {
        return DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where(fn ($q) => $q->where('eligible', 1)->orWhereIn('id', DB::table('class_groups')->select('session')))->orderByDesc('name')->get(['id', 'name', 'starts', 'eligible']);
    }

    public function filters(Request $r): array
    {
        $f = $r->validate(['session' => 'nullable|integer', 'lgea' => 'nullable|integer', 'zone' => 'nullable|integer', 'school' => 'nullable|integer', 'by' => 'nullable|in:'.implode(',', array_keys(self::COMPARE))]);
        $sessions = self::sessions();
        $f['session'] = (int) ($f['session'] ?? null ?: (AcademicCalendar::current('session')->id ?? $sessions->first()?->id));
        abort_unless($sessions->contains('id', $f['session']), 404);
        $schools = self::schools();
        if ($schools->count() === 1 && empty($f['school'])) {
            $f['school'] = (int) $schools->first()->id;
        }
        if ($schools->pluck('lgea_id')->unique()->count() === 1 && empty($f['lgea'])) {
            $f['lgea'] = (int) $schools->first()->lgea_id;
        }
        abort_if(($f['school'] ?? null) && ! $schools->contains('id', $f['school']), 403);
        abort_if(($f['lgea'] ?? null) && ! $schools->contains('lgea_id', $f['lgea']), 403);
        abort_if(($f['zone'] ?? null) && ! $schools->where('lgea_id', $f['lgea'] ?? 0)->contains('zone_id', $f['zone']), 403);

        return $f;
    }

    public function describe(array $f): array
    {
        $name = fn ($id) => (string) DB::table('units')->where('id', $id)->value('name');

        return ['Session' => (string) DB::table('catalog')->where('id', $f['session'])->value('name'), 'School' => ($f['school'] ?? null) ? $name($f['school']) : 'All in scope', 'LGEA' => ($f['lgea'] ?? null) ? $name($f['lgea']) : 'All in scope']
            + (($f['zone'] ?? null) ? ['Ward' => (string) DB::table('zones')->where('id', $f['zone'])->value('name')] : []);
    }

    // ---- The counts -------------------------------------------------------------------------------------------

    /**
     * What to compare: the choice on the page when it makes sense there. Otherwise all local governments by local
     * government, one local government by ward (by school while it has no wards), one ward by school, one school by class.
     */
    public static function by(array $f, $schools): string
    {
        if ($f['school'] ?? null) {
            return 'class';
        }
        $wish = $f['by'] ?? null;
        $usual = ($f['zone'] ?? null) ? 'school' : (($f['lgea'] ?? null) ? 'zone' : 'lgea');
        $wish = $wish === 'school' || ($wish === 'zone' && empty($f['zone'])) || ($wish === 'lgea' && empty($f['lgea'])) ? $wish : $usual;

        return self::COMPARE[$wish === 'zone' && $schools->whereNotNull('zone_id')->isEmpty() ? 'school' : $wish];
    }

    /** Where a school belongs in a comparison: [key, name, unit]. With the whole state in view a ward also names its local government. */
    public static function place(object $s, string $by, bool $wide, int $home): array
    {
        $lgea = preg_replace('/ LGEA$/', '', (string) $s->lgea);

        return match ($by) {
            'school' => [(int) $s->id, $s->name, (int) $s->id], 'ward' => [(int) ($s->zone_id ?? 0), $s->zone ? $s->zone.($wide ? ", $lgea" : '') : 'No ward', $home], default => [(int) $s->lgea_id, $lgea, (int) $s->lgea_id]
        };
    }

    /** All counts for the filters, read once. */
    public function data(array $f): array
    {
        if ($this->data) {
            return $this->data;
        }
        $session = DB::table('catalog')->find($f['session']);
        $one = $f['school'] ?? null;
        $schools = self::schools()->when($one, fn ($c) => $c->where('id', $one))->when($f['lgea'] ?? null, fn ($c, $l) => $c->where('lgea_id', $l))->when($f['zone'] ?? null, fn ($c, $z) => $c->where('zone_id', $z))->keyBy('id');
        $ids = $schools->keys()->all();
        $day = $session->starts ?: today()->toDateString();
        $describe = fn ($q) => $q->leftJoin('catalog as g', 'g.id', 'p.gender')->leftJoin('catalog as o', 'o.id', 'p.orphan')->whereNull('p.archived_at')
            ->selectRaw('g.code as gender, timestampdiff(year, p.birth, ?) as age, o.id as orphan, coalesce(o.eligible, 0) as is_orphan, count(*) as n', [$day])->groupBy('g.code', 'age', 'o.id', 'o.eligible');
        // The last class each learner had in the session, in whichever school that was.
        $last = DB::table('placements as x')->join('class_groups as xc', 'xc.id', 'x.class_id')->where('xc.session', $session->id)->groupBy('x.person_id')->selectRaw('max(x.id) as id');
        $cells = $describe(DB::table('placements as pl')->joinSub($last, 'last', 'last.id', 'pl.id')->join('class_groups as c', 'c.id', 'pl.class_id')->join('people as p', 'p.id', 'pl.person_id')->join('enrolments as e', 'e.id', 'pl.enrolment_id')
            ->leftJoin('promotions as m', fn ($j) => $j->on('m.person_id', 'p.id')->where(['m.to_session' => $session->id, 'm.outcome' => 'repeated', 'm.state' => 'done', 'm.live' => 1]))
            ->whereIn('c.unit_id', $ids)->when($session->eligible, fn ($q) => $q->where(fn ($w) => $w->where(fn ($b) => $b->where('pl.current', 1)->whereNull('e.closed_on'))
                // Promotion can start before the next session is made current. Those learners still belong to this one.
                ->orWhereExists(fn ($b) => $b->from('promotions as gone')->whereColumn('gone.old_placement', 'pl.id')->where(['gone.state' => 'done', 'gone.live' => 1])->where('gone.outcome', '!=', 'dropout')))))
            ->addSelect('c.unit_id', 'c.level')->selectRaw('m.id is not null as repeater')->groupBy('c.unit_id', 'c.level', 'repeater')->when($one, fn ($q) => $q->addSelect('c.id as class')->groupBy('c.id'))->get();
        $waiting = collect();
        if ($session->eligible) {
            // Enrolled, but in no class yet.
            $cells = $cells->concat($describe(DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->where('e.current', 1)->whereNull('e.closed_on')->whereIn('e.unit_id', $ids)
                ->whereNotExists(fn ($q) => $q->from('placements as pl')->whereColumn('pl.person_id', 'p.id')->where('pl.current', 1)))->addSelect('e.unit_id')->selectRaw('null as level, 0 as repeater')->groupBy('e.unit_id')->get());
        }
        if ($session->eligible || $session->name > (AcademicCalendar::current('session')->name ?? '')) {
            // Still in a class of an earlier session, without a decision.
            $waiting = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->join('catalog as s', 's.id', 'c.session')->join('people as p', 'p.id', 'pl.person_id')->join('enrolments as e', 'e.id', 'pl.enrolment_id')
                ->where('pl.current', 1)->whereNull('e.closed_on')->whereNull('p.archived_at')->where('s.name', '<', $session->name)->whereIn('c.unit_id', $ids)->groupBy('c.unit_id', 'c.level')->selectRaw('c.unit_id, c.level, count(*) as n')->get();
        }
        // How learners came into this session, and who left during it.
        $moves = DB::table('promotions as m')->join('people as p', 'p.id', 'm.person_id')->leftJoin('catalog as g', 'g.id', 'p.gender')->leftJoin('catalog as r', 'r.id', 'm.reason_id')->where(['m.state' => 'done', 'm.live' => 1])->whereIn('m.unit_id', $ids)
            ->where(fn ($q) => $q->where('m.to_session', $session->id)->orWhere(fn ($b) => $b->whereNull('m.to_session')->where('m.from_session', $session->id)))->whereNull('p.archived_at')
            ->groupBy('m.unit_id', 'm.from_level', 'm.outcome', 'g.code', 'r.name')->selectRaw('m.unit_id, m.from_level as level, m.outcome, g.code as gender, r.name as reason, count(*) as n')->get();
        $home = $one ?? $f['lgea'] ?? app(Registry::class)->units(auth()->user(), 'reports.export')->orderByRaw("field(kind,'hq','department','unit','lgea','school')")->value('id');

        return $this->data = ['session' => $session, 'one' => $one, 'by' => self::by($f, $schools), 'wide' => empty($f['lgea']), 'schools' => $schools, 'cells' => $cells, 'waiting' => $waiting, 'moves' => $moves, 'home' => (int) $home, 'day' => $day,
            'levels' => DB::table('catalog')->where('type', 'level')->orderBy('position')->get(['id', 'name'])->keyBy('id'), 'classes' => $one ? DB::table('class_groups')->where(['unit_id' => $one, 'session' => $session->id])->get(['id', 'name', 'level'])->keyBy('id') : collect()];
    }

    /**
     * The figures compared: local governments for the state, the wards of one local government (its schools when it has no
     * wards), the schools of a ward, or the classes of a school.
     */
    public function areas(array $f): array
    {
        $d = $this->data($f);
        $of = [];
        if ($d['by'] === 'class') {
            foreach ($d['levels'] as $l) {
                $of[$l->id] = [$l->name, $d['home']];
            }
            $key = fn ($x) => $x->level;
        } else {
            foreach ($d['schools'] as $s) {
                [$in[$s->id], $name, $unit] = self::place($s, $d['by'], $d['wide'], $d['home']);
                $of[$in[$s->id]] ??= [$name, $unit];
            }
            $key = fn ($x) => $in[$x->unit_id] ?? null;
        }
        $cells = $d['cells']->groupBy(fn ($x) => $key($x) ?? 'none');
        $left = $d['moves']->where('outcome', 'dropout')->groupBy(fn ($x) => $key($x) ?? 'none');
        $rows = [];
        foreach ($of + ($cells->has('none') ? ['none' => ['Not in a class yet', $d['home']]] : []) as $id => [$name, $unit]) {
            $x = $cells[$id] ?? collect();
            $rows[] = ['name' => $name] + self::split($x) + ['repeaters' => (int) $x->where('repeater', 1)->sum('n'), 'orphans' => (int) $x->where('is_orphan', 1)->sum('n'), 'dropouts' => (int) ($left[$id] ?? collect())->sum('n'), '_unit' => (int) $unit, '_key' => $id];
        }
        // "No ward" comes last.
        usort($rows, fn ($a, $b) => ($d['by'] === 'class') ? 0 : [$a['name'] === 'No ward', $a['name']] <=> [$b['name'] === 'No ward', $b['name']]);

        return $rows;
    }

    /** age => [male, female] */
    public function agePairs(array $f): array
    {
        $out = [];
        foreach ($this->data($f)['cells']->whereNotNull('age') as $x) {
            $out[(int) $x->age] ??= [0, 0];
            $out[(int) $x->age][$x->gender === 'gender-male' ? 0 : 1] += (int) $x->n;
        }

        return $out;
    }

    /** The figures on top of the page. */
    public function figures(array $f): array
    {
        $d = $this->data($f);
        $c = $d['cells'];

        return ['total' => (int) $c->sum('n'), 'male' => (int) $c->where('gender', 'gender-male')->sum('n'), 'female' => (int) $c->where('gender', 'gender-female')->sum('n'),
            'classes' => DB::table('class_groups')->where('session', $d['session']->id)->whereIn('unit_id', $d['schools']->keys())->count(), 'orphans' => (int) $c->where('is_orphan', 1)->sum('n'), 'repeaters' => (int) $c->where('repeater', 1)->sum('n'),
            'dropouts' => (int) $d['moves']->where('outcome', 'dropout')->sum('n'), 'waiting' => (int) $d['waiting']->sum('n'), 'unplaced' => (int) $c->whereNull('level')->sum('n'),
            'noage' => (int) $c->whereNull('age')->sum('n'), 'noorphan' => (int) $c->whereNull('orphan')->sum('n')];
    }

    // ---- Tables -----------------------------------------------------------------------------------------------

    private const SPLIT = ['male' => ['label' => 'Male', 'type' => 'int'], 'female' => ['label' => 'Female', 'type' => 'int'], 'total' => ['label' => 'Total', 'type' => 'int']];

    private static function split($rows): array
    {
        return ['male' => (int) $rows->where('gender', 'gender-male')->sum('n'), 'female' => (int) $rows->where('gender', 'gender-female')->sum('n'), 'total' => (int) $rows->sum('n')];
    }

    public function columns(): array
    {
        $text = fn ($l) => ['label' => $l, 'type' => 'text'];
        $int = fn ($l) => ['label' => $l, 'type' => 'int'];

        return match ($this->table) {
            'class' => ['name' => $text('Class')] + self::SPLIT + ['repeaters' => $int('Repeaters'), 'orphans' => $int('Orphans')],
            'area' => ['name' => $text(ucfirst($this->data['by'] ?? 'area'))] + self::SPLIT + ['share' => $text('Share'), 'repeaters' => $int('Repeaters'), 'orphans' => $int('Orphans'), 'dropouts' => $int('Dropouts')],
            'age' => ['name' => $text('Age')] + self::SPLIT,
            'ageclass' => ['name' => $text('Class')] + collect($this->ages())->mapWithKeys(fn ($a) => ["a$a" => $int($a === '' ? 'No date of birth' : (string) $a)])->all() + ['total' => $int('Total')],
            'orphan' => ['name' => $text('Parents')] + self::SPLIT,
            'outcome' => ['name' => $text('Class they were in')] + ['promoted' => $int('Promoted'), 'double' => $int('Double promotion'), 'repeated' => $int('Repeating'), 'dropout' => $int('Dropped out'), 'completed' => $int('Graduated'), 'waiting' => $int('No decision yet')],
            'dropout', 'repeat' => ['name' => $text('Reason')] + self::SPLIT,
            'school' => ['name' => $text('School'), 'lgea' => $text('LGEA'), 'zone' => $text('Ward')] + self::SPLIT + ['repeaters' => $int('Repeaters'), 'orphans' => $int('Orphans'), 'dropouts' => $int('Dropouts')],
        };
    }

    public function totals(): array
    {
        return array_keys(array_filter($this->columns(), fn ($c) => $c['type'] === 'int'));
    }

    /** The ages found, youngest first; '' stands for no date of birth. */
    private function ages(): array
    {
        $ages = ($this->data['cells'] ?? collect())->pluck('age')->unique();

        return [...$ages->filter(fn ($a) => $a !== null)->map(fn ($a) => (int) $a)->sort()->values()->all(), ...($ages->contains(null) ? [''] : [])];
    }

    /** name => rows, for each class of one school, or each class level of many schools, in order. */
    private function groups(array $d): array
    {
        $out = [];
        if ($d['one']) {
            foreach ($d['classes']->sortBy(fn ($c) => [$d['levels']->keys()->search($c->level), $c->name]) as $c) {
                $out[$c->name] = $d['cells']->filter(fn ($x) => (int) ($x->class ?? 0) === (int) $c->id);
            }
        } else {
            foreach ($d['cells']->whereNotNull('level')->groupBy('level')->sortKeysUsing(fn ($a, $b) => $d['levels']->keys()->search($a) <=> $d['levels']->keys()->search($b)) as $level => $rows) {
                $out[$d['levels'][$level]->name] = $rows;
            }
        }
        $none = $d['cells']->whereNull('level');

        return $out + ($none->isNotEmpty() ? ['Not in a class yet' => $none] : []);
    }

    public function rows(array $f): array
    {
        $d = $this->data($f);
        $c = $d['cells'];
        $more = fn ($rows) => ['repeaters' => (int) $rows->where('repeater', 1)->sum('n'), 'orphans' => (int) $rows->where('is_orphan', 1)->sum('n')];
        $rows = [];
        switch ($this->table) {
            case 'class':
                foreach ($this->groups($d) as $name => $x) {
                    $rows[] = ['name' => $name] + self::split($x) + $more($x);
                }
                break;
            case 'area':
                $all = max(1, (int) $c->sum('n'));
                $rows = array_map(fn ($row) => $row + ['share' => number_format($row['total'] * 100 / $all, 1).'%'], $this->areas($f));
                break;
            case 'age':
                foreach ($this->ages() as $a) {
                    $rows[] = ['name' => $a === '' ? 'No date of birth' : $a.($a === 1 ? ' year' : ' years')] + self::split($c->filter(fn ($x) => $a === '' ? $x->age === null : $x->age !== null && (int) $x->age === $a));
                }
                break;
            case 'ageclass':
                foreach ($this->groups($d) as $name => $x) {
                    $row = ['name' => $name];
                    foreach ($this->ages() as $a) {
                        $row["a$a"] = (int) $x->filter(fn ($y) => $a === '' ? $y->age === null : $y->age !== null && (int) $y->age === $a)->sum('n');
                    }
                    $rows[] = $row + ['total' => (int) $x->sum('n')];
                }
                break;
            case 'orphan':
                foreach (DB::table('catalog')->where('type', 'orphan')->orderByDesc('eligible')->orderBy('id')->get(['id', 'name', 'active']) as $o) {
                    $x = $c->filter(fn ($y) => (int) $y->orphan === (int) $o->id);
                    if ($o->active || $x->isNotEmpty()) {
                        $rows[] = ['name' => $o->name] + self::split($x);
                    }
                }
                $rows[] = ['name' => 'Not recorded'] + self::split($c->whereNull('orphan'));
                break;
            case 'outcome':
                $levels = $d['moves']->pluck('level')->concat($d['waiting']->pluck('level'))->unique();
                foreach ($d['levels'] as $l) {
                    if ($levels->contains($l->id)) {
                        $x = $d['moves']->where('level', $l->id);
                        $rows[] = ['name' => $l->name] + collect(array_keys(\App\Promotion::OUTCOMES))->mapWithKeys(fn ($o) => [$o => (int) $x->where('outcome', $o)->sum('n')])->all() + ['waiting' => (int) $d['waiting']->where('level', $l->id)->sum('n')];
                    }
                }
                break;
            case 'dropout':
            case 'repeat':
                foreach ($d['moves']->where('outcome', $this->table === 'repeat' ? 'repeated' : 'dropout')->groupBy('reason')->sortByDesc(fn ($x) => $x->sum('n')) as $reason => $x) {
                    $rows[] = ['name' => $reason ?: 'Not recorded'] + self::split($x);
                }
                break;
            case 'school':
                $by = $c->groupBy('unit_id');
                $left = $d['moves']->where('outcome', 'dropout')->groupBy('unit_id');
                foreach ($d['schools'] as $s) {
                    $x = $by[$s->id] ?? collect();
                    $rows[] = ['name' => $s->name, 'lgea' => $s->lgea ?? '-', 'zone' => $s->zone ?? '-'] + self::split($x) + $more($x) + ['dropouts' => (int) ($left[$s->id] ?? collect())->sum('n'), '_unit' => (int) $s->id];
                }
                break;
        }

        return array_map(fn ($row) => $row + ['_unit' => $d['home']], $rows);
    }

    /** The result reads the rows before the columns, because the ages found become columns. */
    public function result(Request $r): ReportResult
    {
        $this->data($this->filters($r));

        return parent::result($r);
    }
}
