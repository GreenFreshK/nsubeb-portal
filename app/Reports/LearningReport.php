<?php

namespace App\Reports;

use App\Cbt;
use App\Content;
use App\Marks;
use App\Progress;
use App\Scope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reports of central e-learning, one kind for each question a school, local government or HQ asks. All use the learners
 * who take a subject in a class (Marks::takers), so a learner who has left or does not offer it is never counted.
 */
class LearningReport extends AreaReport
{
    const KINDS = [
        'progress' => ['Learning progress', 'Learning progress by subject', 'Every published lesson and ready video of the term, for every learner who takes the subject. Progress is the share of them the learners finished: a video watched to the end, a lesson read and marked as finished. Each subject has its own column; open a row to go one level down, and choose a class to see each learner.'],
        'practice' => ['Practice', 'Practice on the computer', 'Learner subjects: one learner taking one subject. A learner takes part by finishing one practice test or more in the subject.'],
        'usage' => ['Platform use', 'How learners use the portal', 'Every learner of the classes in view, in the days of the term (the current term, or the last term of the session, runs to today). A learner used the portal on a day when they opened, watched or finished a lesson or video, or finished a practice test. Choose a class to see each learner, the day they last used it and the practice tests they did.'],
        'lessons' => ['Lessons and videos', 'Lessons and videos opened and ignored', 'Every published lesson and ready video of the term, for every learner who takes the subject. The most opened come first; those nobody opened are at the end.'],
        'tests' => ['Assessed tests', 'Assessed tests on the computer', 'Every assessed test that has opened, counted once for each class that takes it.'],
        'topics' => ['Weakest topics', 'Topics and right answers', 'Answers in practice and assessed tests that were handed in. The weakest topics come first.'],
        'coverage' => ['Scheme coverage', 'Coverage of the scheme of work', 'Topics marked as taught in the diary, against the topics planned up to today in the calendar of the term.'],
        'video' => ['Videos', 'Video lessons watched', 'Published videos that are ready, for every learner who takes the subject. A video is finished when the learner has watched enough of it.'],
        'notes' => ['Shared notes', 'Lesson notes shared with the state', 'Notes that teachers of these classes shared, how many are published or official, and how many teachers of other schools use them.'],
    ];

    public function __construct(private string $kind)
    {
        if ($kind === 'progress') {
            $this->by = ['lgea', 'school', 'class', 'learner', 'subject', 'level'];
        }
        if ($kind === 'usage') {
            $this->by = ['lgea', 'school', 'class', 'level', 'learner'];
        }
        if ($kind === 'lessons') {
            $this->by = ['item', 'lgea', 'school', 'class', 'level'];
            $this->first = 'item';
        }
        if ($kind === 'topics') {
            $this->by = ['topic', 'lgea', 'school', 'class', 'subject', 'level'];
            $this->first = 'topic';
        }
    }

    public static function tabs(): array
    {
        $out = [];
        foreach (self::KINDS as $k => $v) {
            $out[$k === 'progress' ? '/reports/learning' : "/reports/learning/$k"] = $v[0];
        }

        return $out;
    }

    public function key(): string
    {
        return "learning-$this->kind";
    }

    public function title(): string
    {
        return self::KINDS[$this->kind][1];
    }

    public function about(): string
    {
        return self::KINDS[$this->kind][2];
    }

    public function permission(): string
    {
        return 'results.view';
    }

    protected function figures(): array
    {
        return [
            'progress' => ['learners' => 'Learner subjects', 'could' => 'Lessons and videos to do', 'opened' => 'Opened', 'finished' => 'Finished', 'videos' => 'Videos watched', 'lessons' => 'Lessons read', 'practice' => 'Practice tests done'],
            'practice' => ['learners' => 'Learner subjects', 'active' => 'Taking part', 'attempts' => 'Practice tests done'],
            'usage' => ['learners' => 'Learners', 'today' => 'Used it today', 'week' => 'Used it in the last 7 days', 'term' => 'Used it this term', 'days' => 'Days of use', 'opened' => 'Lessons and videos opened', 'finished' => 'Finished', 'practice' => 'Practice tests done'],
            'lessons' => ['could' => 'Learners who could open it', 'opened' => 'Opened', 'finished' => 'Finished'],
            'tests' => ['tests' => 'Class tests', 'expected' => 'Learners expected', 'taken' => 'Taken', 'passed' => 'Passed'],
            'topics' => ['answers' => 'Answers', 'right' => 'Right'],
            'coverage' => ['planned' => 'Planned to date', 'taught' => 'Taught', 'part' => 'Partly taught', 'ahead' => 'Taught ahead'],
            'video' => ['could' => 'Could watch', 'views' => 'Opened and watched', 'finished' => 'Finished'],
            'notes' => ['shared' => 'Shared', 'published' => 'Published', 'official' => 'Official', 'ratings' => 'Ratings', 'uses' => 'Used by others'],
        ][$this->kind];
    }

    protected function hidden(): array
    {
        return ['progress' => ['_points'], 'usage' => ['_last'], 'practice' => ['_points'], 'tests' => ['_points'], 'notes' => ['_stars']][$this->kind] ?? [];
    }

    protected function derived(): array
    {
        // Points are tenths of a percent, so whole numbers can be added up.
        $mean = fn ($n) => fn ($r) => $r[$n] ? number_format($r['_points'] / 10 / $r[$n], 1).'%' : '-';

        return [
            'progress' => ['share' => ['Progress', fn ($r) => self::share($r['finished'], $r['could'])], 'opened_share' => ['Opened share', fn ($r) => self::share($r['opened'], $r['could'])], 'average' => ['Practice average', $mean('practice')]],
            'practice' => ['share' => ['Share taking part', fn ($r) => self::share($r['active'], $r['learners'])], 'average' => ['Average score', $mean('attempts')]],
            'usage' => ['last' => ['Last used', fn ($r) => $r['learners'] === 1 ? ($r['_last'] ? Carbon::createFromTimestamp($r['_last'] * 86400)->format('j M Y') : 'Not yet') : '-'], 'share' => ['Active this week', fn ($r) => self::share($r['week'], $r['learners'])], 'average' => ['Days of use per learner', fn ($r) => $r['learners'] ? number_format($r['days'] / $r['learners'], 1) : '-']],
            'lessons' => ['share' => ['Opened share', fn ($r) => self::share($r['opened'], $r['could'])], 'done' => ['Finished share', fn ($r) => self::share($r['finished'], $r['could'])]],
            'tests' => ['share' => ['Completion', fn ($r) => self::share($r['taken'], $r['expected'])], 'average' => ['Average score', $mean('taken')]],
            'topics' => ['share' => ['Right answers', fn ($r) => self::share($r['right'], $r['answers'])]],
            'coverage' => ['share' => ['Covered', fn ($r) => self::share($r['taught'], $r['planned'])]],
            'video' => ['share' => ['Completion', fn ($r) => self::share($r['finished'], $r['could'])]],
            'notes' => ['share' => ['Published share', fn ($r) => self::share($r['published'], $r['shared'])], 'average' => ['Average stars', fn ($r) => $r['ratings'] ? number_format($r['_stars'] / $r['ratings'], 1) : '-']],
        ][$this->kind];
    }

    public function series(): array
    {
        return ['share' => [$this->derived()['share'][0], 'main']];
    }

    public function percent(): bool
    {
        return true;
    }

    public function bar(array $row): array
    {
        return ['share' => (float) $row['share']];
    }

    /** The progress of each subject of a row: finished out of what there is to do. */
    protected function perSubject(): ?\Closure
    {
        return $this->kind === 'progress' ? fn (array $x) => $x['could'] ? $x['finished'] * 100 / $x['could'] : null : null;
    }

    protected function arrange(array $rows): array
    {
        if ($this->kind === 'lessons' && ($this->f['by'] ?? null) === 'item') {
            usort($rows, fn ($a, $b) => [$b['opened'] / max(1, $b['could']), $a['name']] <=> [$a['opened'] / max(1, $a['could']), $b['name']]);
        }
        if ($this->kind === 'topics') {
            usort($rows, fn ($a, $b) => [$a['right'] / max(1, $a['answers']), $a['name']] <=> [$b['right'] / max(1, $b['answers']), $b['name']]);
        }

        return $rows;
    }

    protected function measure($classes, object $term, array $f): array
    {
        return $this->{$this->kind}($classes, $term, $f);
    }

    public function filters(\Illuminate\Http\Request $r): array
    {
        $f = parent::filters($r);
        // Progress opens on a term that has lessons: the chosen one, or the latest before it in the same session.
        if ($this->kind === 'progress' && ! $r->filled('term')) {
            $term = DB::table('catalog')->find($f['term']);
            $has = DB::table('learning_items')->where('state', 'published')->where('term', '<=', $term->position ?? 3)->max('term');
            if ($has && (int) $has !== (int) ($term->position ?? 0)) {
                $f['term'] = $this->f['term'] = (int) (DB::table('catalog')->where(['type' => 'term', 'parent_id' => $term->parent_id, 'position' => $has, 'active' => 1])->value('id') ?: $f['term']);
            }
        }
        // Inside one class, progress is shown for each learner, with a column for each subject.
        if ($this->kind === 'progress' && isset($f['class']) && ! $r->filled('by')) {
            $f['by'] = $this->f['by'] = 'learner';
        }
        // How each learner uses the portal is shown inside one class; a subject means nothing here.
        if ($this->kind === 'usage' && $f['by'] === 'subject') {
            $f['by'] = $this->f['by'] = 'learner';
        }

        return $f;
    }

    private array $labels = [];

    protected function label(string $by, string $part): string
    {
        return $this->labels[$part] ?? $part;
    }

    /** Each learner of the classes once, under subject 0: their days of use, what they opened and finished, and practice. */
    private function usage($classes, object $term, array $f): array
    {
        $roster = [];
        foreach (Marks::takers($classes, $term) as $c => $subjects) {
            $roster[$c] = array_values(array_unique(array_merge([], ...array_values($subjects))));
        }
        $people = array_values(array_unique(array_merge([], ...array_values($roster))));
        if (! $people) {
            return [];
        }
        // The days of the term; the current term runs to today, also after its last school day. Whatever a learner opened
        // in those days counts, from any term of the scheme, since learners also go back to earlier work.
        $from = substr((string) ($term->starts ?? today()->toDateString()), 0, 10);
        // The current term, and the last term of a session no later term has followed yet, run to today.
        $current = (int) (\App\AcademicCalendar::current('term')->id ?? 0) === (int) $term->id
            || ! DB::table('catalog')->where(['type' => 'term', 'parent_id' => $term->parent_id, 'active' => 1])->where('position', '>', $term->position)->where('starts', '<=', today()->toDateString())->exists();
        $to = $current ? today()->toDateString() : min(today()->toDateString(), substr((string) ($term->ends ?? today()->toDateString()), 0, 10));
        [$start, $end] = ["$from 00:00:00", "$to 23:59:59"];
        $week = Carbon::parse($to)->subDays(6)->toDateString();
        [$seen, $days, $practice, $names] = [collect(), [], collect(), collect()];
        foreach (array_chunk($people, 2000) as $part) {
            $seen = $seen->union(DB::table('learning_progress')->whereIn('person_id', $part)->whereBetween('opened_at', [$start, $end])->groupBy('person_id')
                ->selectRaw('person_id, count(*) opened, sum(completed_at is not null) finished, max(seen_at) seen')->get()->keyBy('person_id'));
            $q = DB::table('learning_activity')->whereIn('person_id', $part)->whereBetween('day', [$from, $to])->select('person_id', 'day')
                ->union(DB::table('learning_progress')->whereIn('person_id', $part)->whereBetween('opened_at', [$start, $end])->selectRaw('person_id, date(opened_at) as day'))
                ->union(DB::table('learning_progress')->whereIn('person_id', $part)->whereBetween('seen_at', [$start, $end])->selectRaw('person_id, date(seen_at) as day'));
            foreach ($q->get() as $x) {
                $days[$x->person_id][substr((string) $x->day, 0, 10)] = true;
            }
            $practice = $practice->union(DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where('t.kind', 'practice')->whereBetween('a.submitted_at', [$start, $end])
                ->whereIn('a.person_id', $part)->groupBy('a.person_id')->selectRaw('a.person_id, count(*) n')->pluck('n', 'person_id'));
            if (($f['by'] ?? null) === 'learner') {
                $names = $names->union(DB::table('people')->whereIn('id', $part)->get(['id', 'first_name', 'surname'])->keyBy('id'));
            }
        }
        $out = [];
        foreach ($roster as $c => $ids) {
            foreach ($ids as $id) {
                $d = array_keys($days[$id] ?? []);
                $s = $seen[$id] ?? null;
                $recent = (bool) array_filter($d, fn ($x) => $x >= $week);
                $last = $d ? max($d) : null;
                $out[$c]["0|$id"] = ['learners' => 1, 'today' => in_array(today()->toDateString(), $d, true) ? 1 : 0, '_last' => $last ? intdiv(Carbon::parse($last)->getTimestamp(), 86400) : 0, 'week' => $recent ? 1 : 0, 'term' => ($d || $s || isset($practice[$id])) ? 1 : 0, 'days' => count($d),
                    'opened' => (int) ($s->opened ?? 0), 'finished' => (int) ($s->finished ?? 0), 'practice' => (int) ($practice[$id] ?? 0)];
                if (isset($names[$id])) {
                    $this->labels[(string) $id] = trim($names[$id]->first_name.' '.$names[$id]->surname);
                }
            }
        }

        return $out;
    }

    /**
     * For each learner and subject: the published lessons and ready videos of the term, how many they opened and finished,
     * and their practice tests of the term. Keys are "subject|learner", so a class shows each learner (owner request, C56).
     */
    private function progress($classes, object $term, array $f): array
    {
        $items = DB::table('learning_items')->whereIn('kind', ['lesson', 'video'])->where(['state' => 'published', 'term' => $term->position, 'curriculum' => Content::curriculum()])
            ->whereIn('level', $classes->pluck('level')->unique())->where(fn ($q) => $q->where('kind', 'lesson')->orWhere('video_state', 'ready'))
            ->get(['root_id', 'kind', 'level', 'subject'])->groupBy(fn ($v) => "$v->level-$v->subject");
        if ($items->isEmpty()) {
            return [];
        }
        $takers = Marks::takers($classes, $term);
        $people = array_values(array_unique(array_merge([], ...array_map(fn ($s) => array_merge([], ...array_values($s)), array_values($takers)))));
        $roots = $items->flatten(1)->pluck('root_id')->all();
        [$seen, $tries] = [[], []];
        foreach (array_chunk($people, 2000) as $part) {
            foreach (DB::table('learning_progress')->whereIn('person_id', $part)->whereIn('root_id', $roots)->whereNotNull('opened_at')->get(['person_id', 'root_id', 'completed_at']) as $x) {
                $seen[$x->person_id][$x->root_id] = $x->completed_at ? 2 : 1;
            }
            foreach (DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where(['t.kind' => 'practice', 't.term_id' => $term->id])->whereNotNull('a.submitted_at')->whereIn('a.person_id', $part)
                ->groupBy('a.person_id', 't.subject')->selectRaw('a.person_id, t.subject, count(*) n, sum(round(if(a.maximum > 0, a.score * 1000 / a.maximum, 0))) points')->get() as $x) {
                $tries[$x->person_id][$x->subject] = [(int) $x->n, (int) $x->points];
            }
        }
        $names = ($f['by'] ?? null) === 'learner' ? DB::table('people')->whereIn('id', $people)->get(['id', 'first_name', 'surname'])->keyBy('id') : collect();
        $out = [];
        foreach ($takers as $c => $subjects) {
            foreach ($subjects as $s => $ids) {
                $list = $items["{$classes[$c]->level}-$s"] ?? collect();
                if ($list->isEmpty()) {
                    continue;
                }
                foreach ($ids as $id) {
                    $x = ['learners' => 1, 'could' => $list->count(), 'opened' => 0, 'finished' => 0, 'videos' => 0, 'lessons' => 0, 'practice' => $tries[$id][$s][0] ?? 0, '_points' => $tries[$id][$s][1] ?? 0];
                    foreach ($list as $v) {
                        $state = $seen[$id][$v->root_id] ?? 0;
                        $x['opened'] += (int) ($state > 0);
                        if ($state === 2) {
                            $x['finished']++;
                            $x[$v->kind === 'video' ? 'videos' : 'lessons']++;
                        }
                    }
                    $out[$c]["$s|$id"] = $x;
                    if (isset($names[$id])) {
                        $this->labels[(string) $id] = trim($names[$id]->first_name.' '.$names[$id]->surname);
                    }
                }
            }
        }

        return $out;
    }

    /** Each published lesson and ready video of the term, for the learners who take its subject. */
    private function lessons($classes, object $term, array $f): array
    {
        $items = DB::table('learning_items')->whereIn('kind', ['lesson', 'video'])->where(['state' => 'published', 'term' => $term->position, 'curriculum' => Content::curriculum()])
            ->whereIn('level', $classes->pluck('level')->unique())->where(fn ($q) => $q->where('kind', 'lesson')->orWhere('video_state', 'ready'))
            ->orderBy('week')->orderBy('day')->get(['root_id', 'kind', 'level', 'subject', 'week', 'day', 'title'])->groupBy(fn ($v) => "$v->level-$v->subject");
        if ($items->isEmpty()) {
            return [];
        }
        $named = DB::table('catalog')->whereIn('id', [...$classes->pluck('level')->unique(), ...$items->flatten(1)->pluck('subject')->unique()])->pluck('name', 'id');
        $seen = DB::table('learning_progress')->whereIn('root_id', $items->flatten(1)->pluck('root_id'))->whereNotNull('opened_at')->get(['root_id', 'person_id', 'completed_at'])
            ->groupBy('root_id')->map(fn ($g) => $g->keyBy('person_id'));
        $out = [];
        foreach (Marks::takers($classes, $term) as $c => $subjects) {
            foreach ($subjects as $s => $people) {
                foreach ($items["{$classes[$c]->level}-$s"] ?? [] as $v) {
                    $key = "$s|$v->root_id";
                    $this->labels[$key] ??= $v->title.' ('.($v->kind === 'video' ? 'video' : 'lesson').'), '.($named[$v->subject] ?? '').' '.($named[$v->level] ?? '').", week $v->week, day $v->day";
                    $mine = isset($seen[$v->root_id]) ? $seen[$v->root_id]->only($people) : collect();
                    $out[$c][$key] ??= ['could' => 0, 'opened' => 0, 'finished' => 0];
                    $out[$c][$key]['could'] += count($people);
                    $out[$c][$key]['opened'] += $mine->count();
                    $out[$c][$key]['finished'] += $mine->whereNotNull('completed_at')->count();
                }
            }
        }

        return $out;
    }

    private function practice($classes, object $term): array
    {
        // Subjects SUBEB has no practice for yet would only hide how many take part.
        $has = DB::table('cbt_tests')->where(['kind' => 'practice', 'term_id' => $term->id])->whereIn('state', ['published', 'closed'])->get(['level', 'subject'])->mapWithKeys(fn ($t) => ["$t->level-$t->subject" => true]);
        if ($has->isEmpty()) {
            return [];
        }
        $done = DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->where(['t.kind' => 'practice', 't.term_id' => $term->id])->whereNotNull('a.submitted_at')
            ->groupBy('t.subject', 'a.person_id')->selectRaw('t.subject, a.person_id, count(*) n, sum(round(if(a.maximum > 0, a.score * 1000 / a.maximum, 0))) points')->get()->groupBy('subject')->map(fn ($g) => $g->keyBy('person_id'));
        $out = [];
        foreach (Marks::takers($classes, $term) as $c => $subjects) {
            foreach ($subjects as $s => $people) {
                if (! isset($has["{$classes[$c]->level}-$s"])) {
                    continue;
                }
                $mine = array_filter(array_map(fn ($p) => $done[$s][$p] ?? null, $people));
                $out[$c][$s] = ['learners' => count($people), 'active' => count($mine), 'attempts' => array_sum(array_map(fn ($x) => (int) $x->n, $mine)), '_points' => array_sum(array_map(fn ($x) => (int) $x->points, $mine))];
            }
        }

        return $out;
    }

    private function tests($classes, object $term): array
    {
        $tests = DB::table('cbt_tests')->where(['kind' => 'assessed', 'term_id' => $term->id])->whereIn('state', ['published', 'closed'])->where('opens_at', '<=', now())->get();
        if ($tests->isEmpty()) {
            return [];
        }
        $takers = Marks::takers($classes, $term);
        $targets = DB::table('cbt_targets')->whereIn('test_id', $tests->pluck('id'))->get()->groupBy('test_id');
        $paths = [];
        $out = [];
        foreach ($tests as $t) {
            $to = $targets[$t->id] ?? collect();
            $sit = [];
            foreach ($classes as $c => $class) {
                $in = $t->scope === 'school' ? $to->contains('class_id', $c)
                    : (int) $class->level === (int) $t->level && ($to->isEmpty() || $to->whereIn('unit_id', $paths[$class->unit_id] ??= Scope::path((int) $class->unit_id))->isNotEmpty());
                if ($in && isset($takers[$c][$t->subject])) {
                    $sit[$c] = $takers[$c][$t->subject];
                }
            }
            $scores = $sit ? Cbt::scores($t, array_merge(...array_values($sit))) : [];
            foreach ($sit as $c => $people) {
                $mine = array_intersect_key($scores, array_flip($people));
                $x = $out[$c][$t->subject] ?? ['tests' => 0, 'expected' => 0, 'taken' => 0, 'passed' => 0, '_points' => 0];
                $out[$c][$t->subject] = ['tests' => $x['tests'] + 1, 'expected' => $x['expected'] + count($people), 'taken' => $x['taken'] + count($mine), 'passed' => $x['passed'] + count(array_filter($mine, fn ($s) => $s['ratio'] * 100 >= $t->pass_mark)),
                    '_points' => $x['_points'] + array_sum(array_map(fn ($s) => (int) round($s['ratio'] * 1000), $mine))];
            }
        }

        return $out;
    }

    private function topics($classes, object $term): array
    {
        $day = min(today()->toDateString(), $term->ends ?? today()->toDateString());
        $rows = DB::table('cbt_answers as x')->join('cbt_attempts as a', 'a.id', 'x.attempt_id')->join('cbt_tests as t', 't.id', 'a.test_id')->join('questions as q', 'q.id', 'x.question_id')
            ->join('placements as pl', fn ($j) => $j->on('pl.person_id', 'a.person_id')->where('pl.starts', '<=', $day)->where(fn ($w) => $w->whereNull('pl.ends')->orWhere('pl.ends', '>', $day)))
            ->whereIn('pl.class_id', $classes->keys())->where('t.term_id', $term->id)->whereNotNull('a.submitted_at')->whereNotNull('q.topic')
            ->groupBy('pl.class_id', 't.subject', 'q.topic')->selectRaw('pl.class_id, t.subject, q.topic, count(*) n, sum(x.marks = x.maximum) ok')->get();
        $out = [];
        foreach ($rows as $x) {
            $out[$x->class_id]["$x->subject|$x->topic"] = ['answers' => (int) $x->n, 'right' => (int) $x->ok];
        }

        return $out;
    }

    /** The place in the scheme the calendar has reached: week x 10 + day, Monday first. A finished term counts whole. */
    public static function reached(object $term, string $today): int
    {
        if (! $term->starts || $today < $term->starts) {
            return 0;
        }
        $on = Carbon::parse($today);

        return $today > $term->ends ? 9999 : (intdiv((int) Carbon::parse($term->starts)->startOfWeek()->diffInDays($on), 7) + 1) * 10 + $on->dayOfWeekIso;
    }

    private function coverage($classes, object $term): array
    {
        $reached = self::reached($term, Progress::day());
        $scheme = DB::table('scheme_items')->where(['curriculum' => Content::curriculum(), 'term' => $term->position, 'active' => 1])->whereIn('level', $classes->pluck('level')->unique())->get(['id', 'level', 'subject', 'week', 'day'])->groupBy(fn ($i) => "$i->level-$i->subject");
        $diary = [];
        foreach (DB::table('diary_entries as d')->join('catalog as s', 's.id', 'd.delivery')->whereIn('d.class_id', $classes->keys())->whereNotNull('d.scheme_item_id')->groupBy('d.class_id', 'd.scheme_item_id')->selectRaw('d.class_id, d.scheme_item_id, max(s.eligible) whole')->get() as $d) {
            $diary[$d->class_id][$d->scheme_item_id] = (bool) $d->whole;
        }
        $out = [];
        foreach (Marks::subjectsOf($classes) as $c => $subjects) {
            foreach ($subjects as $s) {
                $x = ['planned' => 0, 'taught' => 0, 'part' => 0, 'ahead' => 0];
                foreach ($scheme["{$classes[$c]->level}-$s"] ?? [] as $i) {
                    $due = $i->week * 10 + $i->day <= $reached;
                    $whole = $diary[$c][$i->id] ?? null;
                    $x['planned'] += (int) $due;
                    $x['taught'] += (int) ($due && $whole === true);
                    $x['part'] += (int) ($due && $whole === false);
                    $x['ahead'] += (int) (! $due && $whole === true);
                }
                if (array_sum($x)) {
                    $out[$c][$s] = $x;
                }
            }
        }

        return $out;
    }

    private function notes($classes, object $term): array
    {
        $out = [];
        $rows = DB::table('shared_notes as n')->join('lesson_notes as l', 'l.id', 'n.lesson_note_id')->whereIn('l.class_id', $classes->keys())->where('l.term_id', $term->id)->get(['n.id', 'n.unit_id', 'n.state', 'n.official', 'l.class_id', 'l.subject']);
        $rated = DB::table('shared_note_ratings as r')->join('shared_notes as n', 'n.id', 'r.shared_id')->whereIn('r.shared_id', $rows->pluck('id'))->whereColumn('r.unit_id', '!=', 'n.unit_id')->groupBy('r.shared_id')->selectRaw('r.shared_id, count(*) n, sum(r.stars) stars')->get()->keyBy('shared_id');
        $used = DB::table('shared_note_uses as x')->join('shared_notes as n', 'n.id', 'x.shared_id')->whereIn('x.shared_id', $rows->pluck('id'))->whereColumn('x.unit_id', '!=', 'n.unit_id')->groupBy('x.shared_id')->selectRaw('x.shared_id, count(*) n')->pluck('n', 'shared_id');
        foreach ($rows as $x) {
            $o = $out[$x->class_id][$x->subject] ?? ['shared' => 0, 'published' => 0, 'official' => 0, 'ratings' => 0, 'uses' => 0, '_stars' => 0];
            $out[$x->class_id][$x->subject] = ['shared' => $o['shared'] + 1, 'published' => $o['published'] + ($x->state === 'published' ? 1 : 0), 'official' => $o['official'] + (int) $x->official, 'ratings' => $o['ratings'] + (int) ($rated[$x->id]->n ?? 0), 'uses' => $o['uses'] + (int) ($used[$x->id] ?? 0), '_stars' => $o['_stars'] + (int) ($rated[$x->id]->stars ?? 0)];
        }

        return $out;
    }

    private function video($classes, object $term): array
    {
        $videos = DB::table('learning_items')->where(['kind' => 'video', 'state' => 'published', 'video_state' => 'ready', 'term' => $term->position, 'curriculum' => Content::curriculum()])->whereIn('level', $classes->pluck('level')->unique())->get(['root_id', 'level', 'subject'])->groupBy(fn ($v) => "$v->level-$v->subject");
        if ($videos->isEmpty()) {
            return [];
        }
        $seen = DB::table('learning_progress')->whereIn('root_id', $videos->flatten(1)->pluck('root_id'))->where('percent', '>', 0)->get(['root_id', 'person_id', 'completed_at'])->groupBy('root_id')->map(fn ($g) => $g->keyBy('person_id'));
        $out = [];
        foreach (Marks::takers($classes, $term) as $c => $subjects) {
            foreach ($subjects as $s => $people) {
                foreach ($videos["{$classes[$c]->level}-$s"] ?? [] as $v) {
                    $mine = isset($seen[$v->root_id]) ? $seen[$v->root_id]->only($people) : collect();
                    $out[$c][$s] ??= ['could' => 0, 'views' => 0, 'finished' => 0];
                    $out[$c][$s]['could'] += count($people);
                    $out[$c][$s]['views'] += $mine->count();
                    $out[$c][$s]['finished'] += $mine->whereNotNull('completed_at')->count();
                }
            }
        }

        return $out;
    }
}
