<?php

namespace App\Reports;

use App\AcademicCalendar;
use App\Ops;
use App\Registry;
use App\Results;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Base of the marks and e-learning reports: the state by local government, a local government by school, a school by
 * class and a class by subject, with links down at every step. A report only counts, for each class and subject; adding
 * up and the scope are done here once, so the levels always agree. A teacher sees the classes and subjects they teach.
 */
abstract class AreaReport extends Definition
{
    const BY = ['lgea' => 'Local government', 'school' => 'School', 'class' => 'Class', 'subject' => 'Subject', 'level' => 'Class level', 'teacher' => 'Teacher', 'topic' => 'Topic', 'item' => 'Lesson or video', 'learner' => 'Learner'];

    protected array $by = ['lgea', 'school', 'class', 'subject', 'level', 'teacher'];

    // What a report compares first, when that is not simply the next level down.
    protected ?string $first = null;

    protected ?array $f = null;

    private ?array $rows = null;

    private ?object $schools = null;

    /** Figures of each class and subject: [class => [subject => [key => number]]]. All are added up. A subject key may be "subject|topic". */
    abstract protected function measure($classes, object $term, array $f): array;

    /** key => label of the figures of measure(), in order. */
    abstract protected function figures(): array;

    /** Extra text columns worked out from a row's added figures: key => [label, fn (array $row): string]. */
    protected function derived(): array
    {
        return [];
    }

    /** Keys of measure() that are added up for derived() but not shown. They begin with _. */
    protected function hidden(): array
    {
        return [];
    }

    /** The name of a row when the report compares by item or learner: the part of the subject key after |. */
    protected function label(string $by, string $part): string
    {
        return $part;
    }

    /** Last change to the rows, for another order. */
    protected function arrange(array $rows): array
    {
        return $rows;
    }

    /** Parts of a bar in the chart: key => [label, colour class]. A key is a figure, or worked out by bar(). */
    abstract public function series(): array;

    public function bar(array $row): array
    {
        return array_map(fn ($k) => (float) ($row[$k] ?? 0), array_combine(array_keys($this->series()), array_keys($this->series())));
    }

    /** True when the bars are percentages out of 100. */
    public function percent(): bool
    {
        return false;
    }

    public function about(): string
    {
        return '';
    }

    public function schools()
    {
        return $this->schools ??= app(Registry::class)->units(auth()->user(), $this->permission())->where('units.kind', 'school')->where('units.active', 1)->leftJoin('units as l', 'l.id', 'units.parent_id')
            ->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.id as lgea_id', 'l.name as lgea'])->keyBy('id');
    }

    public static function terms()
    {
        $now = AcademicCalendar::current('term')?->id ?? 0;

        return DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where(['t.type' => 'term', 't.active' => 1, 's.active' => 1])
            ->where(fn ($q) => $q->where('t.id', $now)->orWhereIn('t.parent_id', DB::table('class_groups')->select('session')))->orderByDesc('s.name')->orderBy('t.position')->get(['t.*', 's.name as session_name']);
    }

    public function filters(Request $r): array
    {
        if ($this->f) {
            return $this->f;
        }
        $f = $r->validate(['term' => 'nullable|integer', 'lgea' => 'nullable|integer', 'school' => 'nullable|integer', 'class' => 'nullable|integer', 'by' => 'nullable|in:'.implode(',', $this->by)]);
        $schools = $this->schools();
        $terms = self::terms();
        $f['term'] = (int) ($f['term'] ?? null ?: (AcademicCalendar::current('term')->id ?? $terms->first()?->id));
        abort_unless($terms->contains('id', $f['term']), 404);
        abort_if(($f['school'] ?? null) && ! $schools->has($f['school']), 403);
        if ($schools->count() === 1) {
            $f['school'] = (int) $schools->first()->id;
        }
        if ($f['school'] ?? null) {
            $f['lgea'] = (int) $schools[$f['school']]->lgea_id;
        } elseif ($schools->pluck('lgea_id')->unique()->count() === 1) {
            $f['lgea'] = (int) $schools->first()->lgea_id;
        }
        abort_if(($f['lgea'] ?? null) && ! $schools->contains('lgea_id', $f['lgea']), 403);
        if ($f['class'] ?? null) {
            $f['class'] = empty($f['school']) ? null : (int) DB::table('class_groups')->where(['id' => $f['class'], 'unit_id' => $f['school']])->value('id');
        }
        $f['by'] ??= $this->first ?? (($f['class'] ?? null) ? 'subject' : (($f['school'] ?? null) ? 'class' : (($f['lgea'] ?? null) ? 'school' : 'lgea')));

        return $this->f = array_filter($f);
    }

    public function describe(array $f): array
    {
        $term = DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where('t.id', $f['term'])->selectRaw("concat(t.name, ', ', s.name) as n")->value('n');
        $school = $this->schools()[$f['school'] ?? 0] ?? null;

        return ['Term' => (string) $term, 'LGEA' => isset($f['lgea']) ? (string) $this->schools()->firstWhere('lgea_id', $f['lgea'])->lgea : 'All in scope', 'School' => $school->name ?? 'All in scope']
            + (isset($f['class']) ? ['Class' => (string) DB::table('class_groups')->where('id', $f['class'])->value('name')] : []) + ['Compared by' => self::BY[$f['by']]];
    }

    public function columns(): array
    {
        return ['name' => ['label' => self::BY[$this->f['by'] ?? 'lgea'], 'type' => 'text']] + array_map(fn ($l) => ['label' => $l, 'type' => 'int'], $this->figures()) + array_map(fn ($c) => ['label' => $c[0], 'type' => 'text'], $this->derived());
    }

    public function totals(): array
    {
        return [...array_keys($this->figures()), ...$this->hidden()];
    }

    /** Classes in view. A teacher without the whole school has the classes they teach. */
    private function classes(array $f, object $term)
    {
        $schools = $this->schools()->when($f['lgea'] ?? null, fn ($c, $l) => $c->where('lgea_id', $l))->when($f['school'] ?? null, fn ($c, $s) => $c->where('id', $s));
        $q = DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->where('c.session', $term->parent_id)->whereIn('c.unit_id', $schools->keys())->when($f['class'] ?? null, fn ($q, $c) => $q->where('c.id', $c));
        if ($schools->count() === 1 && ! Ops::can('classes.all', (int) $schools->keys()->first()) && DB::table('teaching')->where('person_id', Ops::me()?->id ?? 0)->whereNull('ended')->exists()) {
            $q->whereIn('c.id', DB::table('teaching')->where('person_id', Ops::me()->id)->whereNull('ended')->select('class_id'));
            $this->own = true;
        }

        return $q->orderBy('l.position')->orderBy('c.name')->get(['c.*', 'l.name as level_name', 'l.position as level_position'])->keyBy('id');
    }

    private bool $own = false;

    public function rows(array $f): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $term = DB::table('catalog')->find($f['term']);
        $classes = $this->classes($f, $term);
        $data = $classes->isEmpty() ? [] : $this->measure($classes, $term, $f);
        if ($this->own) {
            foreach ($data as $c => $x) {
                $mine = Results::mySubjects($classes[$c])->pluck('id', 'id')->all();
                // Subject 0 holds figures of the whole class, such as how its learners use the portal.
                $data[$c] = array_filter($x, fn ($k) => (int) $k === 0 || isset($mine[(int) $k]), ARRAY_FILTER_USE_KEY);
            }
        }
        $names = DB::table('catalog')->where('type', 'subject')->pluck('name', 'id');
        $teachers = $f['by'] === 'teacher' ? \App\Marks::teachers($classes->keys()->all()) : [];
        $schools = $this->schools();
        $hq = (int) DB::table('units')->where('kind', 'hq')->orderBy('id')->value('id');
        $home = (int) ($f['school'] ?? $f['lgea'] ?? $hq);
        $link = fn (array $more) => '/'.request()->path().'?'.http_build_query($more + array_filter(['term' => $f['term'], 'lgea' => $f['lgea'] ?? null, 'school' => $f['school'] ?? null]));
        $zero = array_fill_keys($this->totals(), 0);
        $out = [];
        foreach ($data as $c => $bySubject) {
            $class = $classes[$c];
            $s = $schools[$class->unit_id];
            foreach ($bySubject as $part => $n) {
                $subject = (int) $part;
                $topic = str_contains((string) $part, '|') ? substr((string) $part, strpos((string) $part, '|') + 1) : '-';
                [$key, $name, $unit, $href, $order] = match ($f['by']) {
                    'lgea' => [(int) $s->lgea_id, preg_replace('/ LGEA$/', '', (string) $s->lgea), (int) $s->lgea_id, $link(['lgea' => $s->lgea_id]), 0],
                    'school' => [(int) $s->id, $s->name, (int) $s->id, $link(['school' => $s->id]), 0],
                    'class' => [$c, $class->name.(isset($f['school']) ? '' : ", $s->name"), (int) $s->id, $link(['school' => $s->id, 'class' => $c]), $class->level_position],
                    'subject' => [$subject, $names[$subject] ?? '-', $home, null, 0],
                    'topic' => [$part, $topic.', '.($names[$subject] ?? '-'), $home, null, 0],
                    'item', 'learner' => [$part, $this->label($f['by'], (string) $part), $home, null, 0],
                    'level' => [(int) $class->level, $class->level_name, $home, null, $class->level_position],
                    'teacher' => [implode('; ', $teachers[$c][$subject] ?? $teachers[$c][0] ?? ['No teacher yet']), '', isset($f['school']) ? (int) $f['school'] : $home, null, 0],
                };
                $name = $name ?: $key;
                $out[$key] ??= ['name' => $name, '_unit' => $unit, '_href' => $href, '_order' => $order] + $zero;
                foreach ($zero as $k => $_) {
                    $out[$key][$k] += $n[$k] ?? 0;
                }
            }
        }
        usort($out, fn ($a, $b) => [$a['_order'], $a['name']] <=> [$b['_order'], $b['name']]);
        foreach ($out as &$row) {
            foreach ($this->derived() as $k => [, $fn]) {
                $row[$k] = $fn($row);
            }
        }

        unset($row);

        return $this->rows = $this->arrange($out);
    }

    /** The derived figures of the totals line. */
    public function overall(array $totals): array
    {
        return array_map(fn ($c) => $c[1]($totals), $this->derived());
    }

    public function choices(): array
    {
        return array_intersect_key(self::BY, array_flip(array_filter($this->by, fn ($b) => ! ($b === 'lgea' && isset($this->f['lgea'])) && ! ($b === 'school' && isset($this->f['school'])) && ! ($b === 'class' && isset($this->f['class'])))));
    }

    public static function share($n, $of): string
    {
        return $of ? number_format($n * 100 / $of, 1).'%' : '-';
    }
}
