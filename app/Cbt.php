<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tests on the computer, of two kinds. Practice tests come from SUBEB's bank, belong to a session, and never touch a
 * result. Assessed tests are made by a teacher for their own classes, or by SUBEB for a class level in the whole state
 * or chosen areas, and each one fills exactly one column of the result sheet, once for each class. This class makes,
 * opens and transfers tests; App\Attempts runs every attempt of both kinds.
 */
class Cbt
{
    const KINDS = ['practice' => 'Practice', 'assessed' => 'Assessed'];

    const MODES = ['exam' => 'Timed exam', 'assignment' => 'Assignment'];

    const SCORING = ['best' => 'The best attempt', 'last' => 'The last attempt', 'average' => 'The average of all attempts'];

    const SHOW = ['now' => 'As soon as the learner submits', 'release' => 'Only after the scores are released'];

    const MOST = 100;

    public function __construct(private Education $e) {}

    // ---- Who --------------------------------------------------------------------------------------------------

    /** Class ids of a school test, or area ids of a SUBEB test (none = the whole state). */
    public static function targets(int $test, string $column): array
    {
        return DB::table('cbt_targets')->where('test_id', $test)->whereNotNull($column)->pluck($column)->map(fn ($i) => (int) $i)->all();
    }

    /** Does the signed-in teacher or officer run this school test? They need every class of it, and its subject there. */
    private static function runs(object $t): bool
    {
        if ($t->scope !== 'school' || ! Ops::can('cbt.manage', (int) $t->unit_id)) {
            return false;
        }
        $mine = Ops::classes('cbt.manage', (int) $t->unit_id)->keyBy('id');
        foreach (self::targets($t->id, 'class_id') as $c) {
            if (! isset($mine[$c]) || ! Results::mySubjects($mine[$c])->contains('id', $t->subject)) {
                return false;
            }
        }

        return true;
    }

    public static function maySee(object $t): bool
    {
        if ($t->scope === 'central') {
            return Content::reviews() || Ops::root('content.assign') || Content::mayWrite((int) $t->subject, (int) $t->level) || (in_array($t->state, ['published', 'closed'], true) && Ops::can('cbt.manage'));
        }

        return self::runs($t);
    }

    private function find(int $id, bool $change = false): object
    {
        $t = DB::table('cbt_tests')->when($change, fn ($q) => $q->lockForUpdate())->find($id);
        abort_unless($t, 404);
        abort_unless(self::maySee($t), 403);
        if ($change) {
            $t->scope === 'central' ? Content::mustWrite((int) $t->subject, (int) $t->level) : abort_unless(self::runs($t), 403);
        }

        return $t;
    }

    /** Classes of the signed-in user that sit a test: the test's own, or for a SUBEB test the ones of its level and area. */
    public static function classesFor(object $t, string $right = 'cbt.manage')
    {
        if ($t->scope === 'school') {
            return Ops::classes($right, (int) $t->unit_id)->whereIn('id', self::targets($t->id, 'class_id'))->values();
        }
        $areas = self::targets($t->id, 'unit_id');
        $out = collect();
        foreach (Ops::units($right)->where('kind', 'school') as $u) {
            if ($areas && ! array_intersect($areas, Scope::path($u->id))) {
                continue;
            }
            foreach (Ops::classes($right, $u->id)->where('session', $t->session)->where('level', $t->level) as $c) {
                Results::subjects($c->id)->contains('id', $t->subject) && $out->push($c);
            }
            if ($out->count() > 200) {
                break;
            }
        }

        return $out;
    }

    /** Tests a learner may know about: their class level, arm, subjects, area and session. Every learner request starts here. */
    public static function visible(object $mine)
    {
        $path = Scope::path((int) $mine->class->unit_id);

        return DB::table('cbt_tests as t')->where(['t.session' => $mine->class->session, 't.level' => $mine->class->level])->whereIn('t.state', ['published', 'closed'])->whereIn('t.subject', $mine->subjects ?: [0])
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('t.scope', 'school')->whereIn('t.id', DB::table('cbt_targets')->where('class_id', $mine->class->id)->select('test_id')))
                ->orWhere(fn ($w) => $w->where('t.scope', 'central')->where(fn ($x) => $x->whereNotIn('t.id', DB::table('cbt_targets')->whereNotNull('unit_id')->select('test_id'))->orWhereIn('t.id', DB::table('cbt_targets')->whereIn('unit_id', $path)->select('test_id')))));
    }

    // ---- Settings ---------------------------------------------------------------------------------------------

    /** Columns of the result format a test of this level can fill: [code => [name, max]]. None for comment results. */
    public static function components(int $level, object $term, ?int $unit = null): array
    {
        $scheme = Results::nextScheme((object) ['id' => 0, 'unit_id' => $unit ?? Content::hq(), 'level' => $level, 'session' => $term->parent_id], $term);
        if (! $scheme || Results::isComments($scheme)) {
            return [];
        }

        return collect($scheme['components'])->mapWithKeys(fn ($c) => [$c['code'] => [$c['name'], (float) $c['max']]])->all();
    }

    /** Terms tests can be made for: those of the current session (and of the next one, for practice). */
    private static function terms()
    {
        $now = AcademicCalendar::current('session');

        return DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where(['t.type' => 'term', 't.active' => 1, 's.active' => 1])->where(fn ($q) => $q->where('s.id', $now?->id ?? 0)->orWhere('s.starts', '>', $now?->starts ?? '1900-01-01'))
            ->orderBy('s.starts')->orderBy('t.position')->get(['t.*', 's.name as session_name']);
    }

    public function index(Request $r)
    {
        if (Ops::me()?->kind === 'learner') {
            return app(Learn::class)->tests($r);
        }
        $schools = Ops::units('cbt.manage')->where('kind', 'school');
        $dev = Content::assignments();
        abort_if($schools->isEmpty() && $dev->isEmpty() && ! Content::reviews(), 403);
        $unit = (int) ($r->integer('unit') ?: ($schools->first()->id ?? 0));
        abort_if($unit && ! $schools->has($unit), 403);
        $tests = collect();
        $central = collect();
        if ($unit) {
            $classes = Ops::classes('cbt.manage', $unit);
            $tests = DB::table('cbt_tests as t')->join('catalog as s', 's.id', 't.subject')->where(['t.scope' => 'school', 't.unit_id' => $unit])->whereIn('t.id', DB::table('cbt_targets')->whereIn('class_id', $classes->pluck('id'))->select('test_id'))->where('t.state', '!=', 'archived')
                ->orderByDesc('t.id')->limit(100)->get(['t.*', 's.name as subject_name']);
            $central = DB::table('cbt_tests as t')->join('catalog as s', 's.id', 't.subject')->where(['t.scope' => 'central', 't.kind' => 'assessed'])->whereIn('t.state', ['published', 'closed'])->whereIn('t.level', $classes->pluck('level'))->whereIn('t.session', $classes->pluck('session'))->orderByDesc('t.id')->limit(50)->get(['t.*', 's.name as subject_name'])
                ->filter(fn ($t) => self::classesFor($t)->where('unit_id', $unit)->isNotEmpty());
        }
        $ids = $tests->pluck('id')->merge($central->pluck('id'));
        $names = DB::table('cbt_targets as g')->join('class_groups as c', 'c.id', 'g.class_id')->whereIn('g.test_id', $ids)->orderBy('c.name')->get(['g.test_id', 'c.name'])->groupBy('test_id')->map(fn ($g) => $g->pluck('name')->implode(', '));
        $sat = DB::table('cbt_attempts')->whereIn('test_id', $ids)->whereNotNull('submitted_at')->selectRaw('test_id, count(distinct person_id) n')->groupBy('test_id')->pluck('n', 'test_id');

        return view('cbt.index', compact('schools', 'unit', 'tests', 'central', 'names', 'sat', 'dev'));
    }

    public function form(Request $r, ?int $id = null)
    {
        $t = $id ? $this->find($id, true) : null;
        $t && $this->e->check(Content::editable($t), 'A test that is open or finished cannot be changed.');
        $scope = $t->scope ?? ($r->input('scope') === 'central' ? 'central' : 'school');
        $kind = $t->kind ?? (($scope === 'central' && $r->input('kind') !== 'assessed') || $r->input('kind') === 'practice' ? 'practice' : 'assessed');
        if ($scope === 'central') {
            $pairs = Questions::pairs('central', 0);
            abort_unless($pairs, 403, 'You are not a subject developer now. SUBEB headquarters assigns developers.');
            $unit = Content::hq();
            $classes = collect();
        } else {
            $schools = Ops::units('cbt.manage')->where('kind', 'school');
            $unit = (int) ($t->unit_id ?? ($r->integer('unit') ?: ($schools->first()->id ?? 0)));
            abort_unless($schools->has($unit), 403);
            $pairs = Questions::pairs('school', $unit);
            abort_unless($pairs, 403, 'You have no class and subject here.');
            $classes = Ops::classes('cbt.manage', $unit)->where('current_session', 1);
        }
        $pair = old('pair', $r->input('pair', $t ? "$t->level-$t->subject" : null));
        isset($pairs[$pair]) || $pair = array_key_first($pairs);
        [$level, $subject] = array_map('intval', explode('-', $pair));
        $terms = self::terms()->when($kind === 'assessed', fn ($c) => $c->filter(fn ($x) => AcademicCalendar::status($x) !== 'closed'));
        // A school teaches only in the current term of the current session (owner decision, 26 December 2026).
        $scope === 'school' && $terms = $terms->where('id', (int) (AcademicCalendar::current('term')->id ?? 0))->values();
        $term = $terms->firstWhere('id', (int) old('term_id', $r->input('term_id', $t->term_id ?? 0))) ?? $terms->firstWhere('eligible', 1) ?? $terms->first();
        abort_unless($term, 403, 'No term is open for tests.');

        return view('cbt.form', compact('t', 'scope', 'kind', 'unit', 'pairs', 'pair', 'terms', 'term') + ['classes' => $classes->where('level', $level)->filter(fn ($c) => Results::mySubjects($c)->contains('id', $subject))->values(), 'mine' => $t ? self::targets($t->id, $scope === 'central' ? 'unit_id' : 'class_id') : ($classes->where('level', $level)->filter(fn ($c) => Results::mySubjects($c)->contains('id', $subject))->count() === 1 ? $classes->where('level', $level)->filter(fn ($c) => Results::mySubjects($c)->contains('id', $subject))->pluck('id')->map(fn ($x) => (int) $x)->all() : []),
            'components' => $kind === 'assessed' ? self::components($level, $term, $unit) : [], 'areas' => $scope === 'central' ? DB::table('units')->whereIn('kind', ['lgea', 'school'])->where('active', 1)->orderByRaw("kind='lgea' desc")->orderBy('name')->get(['id', 'name', 'kind']) : collect()]);
    }

    public function save(Request $r, ?int $id = null)
    {
        $t = $id ? $this->find($id, true) : null;
        $t && $this->e->check(Content::editable($t), 'A test that is open or finished cannot be changed.');
        $scope = $t->scope ?? ($r->input('scope') === 'central' ? 'central' : 'school');
        $kind = $t->kind ?? (($scope === 'central' && $r->input('kind') !== 'assessed') || $r->input('kind') === 'practice' ? 'practice' : 'assessed');
        $test = $kind === 'assessed';
        $d = $r->validate(['pair' => ['required', 'regex:/^\d+-\d+$/'], 'term_id' => 'required|integer', 'title' => 'required|string|max:120', 'instructions' => 'nullable|string|max:1000', 'mode' => $test ? 'required|in:exam,assignment' : 'nullable',
            'opens_at' => $test ? 'required|date' : 'nullable', 'closes_at' => $test ? 'required|date|after:opens_at' : 'nullable', 'minutes' => 'nullable|integer|between:1,300', 'attempts' => 'required|integer|between:0,20', 'scoring' => 'nullable|in:best,last,average', 'pass_mark' => 'required|integer|between:0,100',
            'show_score' => 'nullable|in:now,release', 'component' => $test ? 'required|string|max:32' : 'nullable', 'classes' => $scope === 'school' ? 'required|array|min:1' : 'nullable', 'classes.*' => 'integer', 'areas' => 'array|max:200', 'areas.*' => 'integer', 'shuffle_questions' => 'nullable|boolean', 'shuffle_options' => 'nullable|boolean',
            'week' => 'nullable|integer|between:1,20', 'day' => 'nullable|integer|between:1,7', 'topic' => 'nullable|string|max:200'], ['classes.required' => 'Choose at least one class.', 'component.required' => 'Choose the column of the result sheet this test fills.', 'closes_at.after' => 'The closing time must be after the opening time.']);
        [$level, $subject] = array_map('intval', explode('-', $d['pair']));
        $unit = $scope === 'central' ? Content::hq() : (int) ($t->unit_id ?? $r->integer('unit'));
        $scope === 'school' && Ops::allow('cbt.manage', $unit);
        abort_unless(isset(Questions::pairs($scope, $unit)[$d['pair']]), 403, 'You cannot make a test for that class and subject.');
        $term = self::terms()->firstWhere('id', (int) $d['term_id']);
        $this->e->check((bool) $term, 'Choose a term of this session.');
        $scope === 'school' && $this->e->check((int) $term->id === (int) (AcademicCalendar::current('term')->id ?? 0), 'A school test is made for the current term.');
        AcademicCalendar::assertWritable($term->id, $test ? 'formal_cbt' : 'cbt_practice');
        $test && $this->e->check(isset(self::components($level, $term, $unit)[$d['component']]), 'That column is not in the result format of this class.');
        $test && $this->e->check((int) $d['attempts'] >= 1, 'An assessed test needs a number of attempts, 1 or more.');
        $test && $d['mode'] === 'exam' && $this->e->check((int) ($d['minutes'] ?? 0) > 0, 'Give the minutes of a timed exam.');
        $set = ['title' => $d['title'], 'instructions' => $d['instructions'] ?? null, 'level' => $level, 'subject' => $subject, 'term_id' => $term->id, 'term' => $term->position, 'session' => $term->parent_id, 'mode' => $test ? $d['mode'] : 'practice', 'opens_at' => $test ? \Carbon\Carbon::parse($d['opens_at']) : null, 'closes_at' => $test ? \Carbon\Carbon::parse($d['closes_at']) : null,
            'minutes' => $d['minutes'] ?? null, 'attempts' => $d['attempts'], 'scoring' => $d['scoring'] ?? 'best', 'pass_mark' => $d['pass_mark'], 'show_score' => $test ? ($d['show_score'] ?? 'now') : 'now', 'component' => $test ? $d['component'] : null, 'shuffle_questions' => $r->boolean('shuffle_questions'), 'shuffle_options' => $r->boolean('shuffle_options'),
            'week' => $d['week'] ?? null, 'day' => isset($d['week']) ? ($d['day'] ?? null) : null, 'topic' => $d['topic'] ?? null, 'curriculum' => Content::curriculum()];
        $targets = [];
        if ($scope === 'school') {
            $mine = Ops::classes('cbt.manage', $unit)->keyBy('id');
            foreach (array_unique($d['classes']) as $c) {
                abort_unless(isset($mine[$c]) && (int) $mine[$c]->level === $level && (int) $mine[$c]->session === (int) $term->parent_id && Results::mySubjects($mine[$c])->contains('id', $subject), 403, 'You do not teach this subject in one of those classes.');
                $targets[] = ['class_id' => $c];
            }
        } else {
            $areas = array_unique($d['areas'] ?? []);
            $this->e->check(DB::table('units')->whereIn('id', $areas)->whereIn('kind', ['lgea', 'school'])->where('active', 1)->count() === count($areas), 'Choose local governments or schools from the list.');
            $targets = array_map(fn ($a) => ['unit_id' => $a], $areas);
        }
        $id = DB::transaction(function () use ($t, $set, $targets, $scope, $kind, $unit) {
            if ($t) {
                // Another class or subject means other questions.
                ((int) $t->level !== $set['level'] || (int) $t->subject !== $set['subject']) && $set['questions'] = '[]';
                $scope === 'central' ? Content::change('test', $t->id, $set) : DB::table('cbt_tests')->where('id', $t->id)->update($set + ['updated_at' => now()]);
                $id = $t->id;
            } else {
                $set += ['scope' => $scope, 'kind' => $kind, 'unit_id' => $unit, 'questions' => '[]'];
                $id = $scope === 'central' ? Content::start('test', $set) : DB::table('cbt_tests')->insertGetId($set + ['state' => 'draft', 'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                if ($scope === 'school') {
                    DB::table('cbt_tests')->where('id', $id)->update(['root_id' => $id]);
                    Ops::step('cbt-test', $id, null, 'draft');
                }
            }
            DB::table('cbt_targets')->where('test_id', $id)->delete();
            DB::table('cbt_targets')->insert(array_map(fn ($x) => $x + ['test_id' => $id], $targets));

            return $id;
        });

        return redirect("/cbt/tests/$id/questions")->with('status', 'Settings saved. Now choose the questions.');
    }

    // ---- Questions of a test ----------------------------------------------------------------------------------

    /** Ids chosen for a test that is still being made; a test that was opened holds full copies instead. */
    public static function chosen(object $t): array
    {
        return array_values(array_map(fn ($q) => (int) (is_array($q) ? $q['id'] : $q), json_decode($t->questions, true) ?: []));
    }

    /** Published questions a test may use: SUBEB's own, and for a school test the school's too. */
    private static function pool(object $t)
    {
        // A school's practice uses only the school's own questions: SUBEB's are already in the learners' practice (C57).
        if ($t->scope === 'school' && $t->kind === 'practice') {
            return DB::table('questions as q')->where(['q.subject' => $t->subject, 'q.level' => $t->level, 'q.state' => 'published', 'q.scope' => 'school', 'q.unit_id' => $t->unit_id]);
        }

        return DB::table('questions as q')->where(['q.subject' => $t->subject, 'q.level' => $t->level, 'q.state' => 'published'])->where(fn ($w) => $w->where('q.scope', 'central')->when($t->scope === 'school', fn ($x) => $x->orWhere(fn ($y) => $y->where(['q.scope' => 'school', 'q.unit_id' => $t->unit_id]))));
    }

    public function picker(Request $r, int $id)
    {
        $t = $this->find($id, true);
        $this->e->check(Content::editable($t), 'The questions of an open or finished test cannot be changed.');
        $f = array_filter($r->validate(['term' => 'nullable|integer|between:1,3', 'week' => 'nullable|integer|between:1,20', 'type' => 'nullable|in:'.implode(',', array_keys(Questions::TYPES)), 'difficulty' => 'nullable|in:easy,medium,hard']));
        $chosen = self::chosen($t);
        $from = $r->validate(['from' => 'nullable|in:central,school'])['from'] ?? null;
        $rows = self::pool($t)->when($from, fn ($q) => $q->where(fn ($w) => $w->where('q.scope', $from)->orWhereIn('q.id', $chosen)))->where(function ($w) use ($f, $chosen) {
            $w->whereIn('q.id', $chosen)->orWhere(function ($x) use ($f) {
                foreach ($f as $k => $v) {
                    $x->where("q.$k", $v);
                }
                $f || $x->whereRaw('1=1');
            });
        })->orderBy('q.term')->orderBy('q.week')->orderBy('q.id')->limit(400)->get();

        return view('cbt.picker', compact('t', 'f', 'chosen', 'rows', 'from') + ['writing' => $t->scope === 'school', 'pair' => "$t->level-$t->subject", 'items' => Content::items((int) $t->level, (int) $t->subject, (int) $t->term), 'names' => DB::table('catalog')->whereIn('id', [$t->subject, $t->level])->pluck('name', 'id')]);
    }

    /** A question the teacher has just written, added to the end of their test (owner request, 26 December 2026). */
    public function addQuestion(int $id, int $question): void
    {
        $t = $this->find($id, true);
        $this->e->check($t->scope === 'school' && Content::editable($t), 'The questions of an open or finished test cannot be changed.');
        $this->e->check(self::pool($t)->where('q.id', $question)->exists(), 'This question is for another class or subject.');
        $ids = self::chosen($t);
        $this->e->check(count($ids) < self::MOST, 'A test has at most '.self::MOST.' questions.');
        $ids[] = $question;
        DB::table('cbt_tests')->where('id', $id)->update(['questions' => json_encode(array_values(array_unique(array_map('intval', $ids)))), 'updated_at' => now()]);
    }

    public function choose(Request $r, int $id)
    {
        $d = $r->validate(['questions' => 'required|array|min:1|max:'.($r->input('pick') === 'random' ? 400 : self::MOST), 'questions.*' => 'integer', 'pick' => 'required|in:fixed,random', 'draw' => 'nullable|required_if:pick,random|integer|between:1,'.self::MOST], ['questions.required' => 'Tick at least one question.', 'draw.required_if' => 'Say how many questions each learner gets.']);
        DB::transaction(function () use ($id, $d) {
            $t = $this->find($id, true);
            $this->e->check(Content::editable($t), 'The questions of an open or finished test cannot be changed.');
            $ids = array_values(array_unique(array_map('intval', $d['questions'])));
            $this->e->check(self::pool($t)->whereIn('q.id', $ids)->count() === count($ids), 'Choose published questions of this class and subject.');
            $this->e->check($d['pick'] === 'fixed' || $d['draw'] <= count($ids), 'Each learner cannot get more questions than you ticked.');
            $set = ['questions' => json_encode($ids), 'pick' => $d['pick'], 'draw' => $d['pick'] === 'random' ? $d['draw'] : null];
            $t->scope === 'central' ? Content::change('test', $id, $set) : DB::table('cbt_tests')->where('id', $id)->update($set + ['updated_at' => now()]);
        });

        return redirect("/cbt/tests/$id")->with('status', count($d['questions']).' question(s) chosen.');
    }

    /** Stops a test that is not ready to be opened. */
    public static function ready(object $t, bool $open = false): void
    {
        $e = app(Education::class);
        $ids = self::chosen($t);
        $e->check((bool) $ids, 'Choose the questions first.');
        $e->check(self::pool($t)->whereIn('q.id', $ids)->count() === count($ids), 'Some questions were changed or taken out since you chose them. Choose the questions again.');
        $e->check($t->pick !== 'random' || (int) $t->draw <= count($ids), 'Each learner cannot get more questions than were chosen.');
        if ($t->kind === 'assessed') {
            $e->check($t->component && isset(self::components((int) $t->level, DB::table('catalog')->find($t->term_id), (int) $t->unit_id)[$t->component]), 'Choose the column of the result sheet this test fills.');
            $e->check(now()->lessThan($t->closes_at), 'The closing time has passed. Change the dates first.');
        }
        $open && AcademicCalendar::assertWritable($t->term_id, $t->kind === 'assessed' ? 'formal_cbt' : 'cbt_practice');
    }

    /** Full copies of the questions, so later changes in the bank never change an open test. */
    public static function freeze(object $t): array
    {
        $ids = self::chosen($t);
        $rows = DB::table('questions')->whereIn('id', $ids)->get()->keyBy('id');

        return ['questions' => json_encode(array_map(fn ($i) => Questions::copy($rows[$i]), $ids))];
    }

    // ---- Opening, closing, copying ----------------------------------------------------------------------------

    public function show(int $id)
    {
        $t = $this->find($id);
        $frozen = in_array($t->state, ['published', 'closed', 'superseded'], true);
        $questions = $frozen ? json_decode($t->questions, true) : DB::table('questions')->whereIn('id', self::chosen($t))->get()->map(fn ($q) => Questions::copy($q))->all();
        $term = DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where('t.id', $t->term_id)->first(['t.*', 's.name as session_name']);
        $classes = $t->kind === 'assessed' && $frozen ? self::classesFor($t) : collect();
        $canWrite = $t->scope === 'central' ? Content::mayWrite((int) $t->subject, (int) $t->level) : self::runs($t);

        return view('cbt.show', compact('t', 'questions', 'term', 'classes', 'canWrite', 'frozen') + ['names' => DB::table('catalog')->whereIn('id', [$t->subject, $t->level])->pluck('name', 'id'), 'column' => $t->component ? (self::components((int) $t->level, $term, (int) $t->unit_id)[$t->component] ?? null) : null,
            'groups' => $t->scope === 'school' ? DB::table('class_groups')->whereIn('id', self::targets($id, 'class_id'))->orderBy('name')->pluck('name') : DB::table('units')->whereIn('id', self::targets($id, 'unit_id'))->orderBy('name')->pluck('name'), 'alts' => Questions::alts($questions),
            'transfers' => DB::table('cbt_transfers')->where('test_id', $id)->pluck('created_at', 'class_id'), 'sat' => DB::table('cbt_attempts')->where('test_id', $id)->whereNotNull('submitted_at')->distinct()->count('person_id')]);
    }

    public function act(Request $r, int $id)
    {
        $action = $r->validate(['action' => 'required|in:open,close,release,delete,clone'])['action'];
        if ($action === 'clone') {
            return $this->clone($id);
        }

        return DB::transaction(function () use ($id, $action) {
            $t = DB::table('cbt_tests')->lockForUpdate()->find($id);
            abort_unless($t, 404);
            // A SUBEB test is opened by its review. HQ may close it early or release its scores.
            $t->scope === 'central' ? abort_unless($action !== 'open' && $action !== 'delete' && (Content::reviews() || Content::mayWrite((int) $t->subject, (int) $t->level)), 403) : abort_unless(self::runs($t), 403);
            if ($action === 'open') {
                $this->e->check($t->state === 'draft', 'This test is already open or finished.');
                self::ready($t, true);
                DB::table('cbt_tests')->where('id', $id)->update(self::freeze($t) + ['state' => 'published', 'publisher' => auth()->id(), 'published_at' => now(), 'updated_at' => now()]);
                Ops::step('cbt-test', $id, 'draft', 'published');

                return redirect("/cbt/tests/$id")->with('status', 'The test is open to its classes from '.date('j M Y, H:i', strtotime($t->opens_at)).'.');
            }
            if ($action === 'close') {
                $this->e->check($t->state === 'published', 'Only an open test can be closed.');
                Impersonation::guard('cbt.close');
                DB::table('cbt_attempts')->where('test_id', $id)->whereNull('submitted_at')->get()->each(fn ($a) => Attempts::close($a, true));
                DB::table('cbt_tests')->where('id', $id)->update(['state' => 'closed', 'updated_at' => now()]);
                Ops::step($t->scope === 'central' ? 'central-test' : 'cbt-test', $id, 'published', 'closed');

                return redirect("/cbt/tests/$id")->with('status', 'The test is closed. Attempts still open were handed in.');
            }
            if ($action === 'release') {
                Impersonation::guard('cbt.release');
                $this->e->check($t->kind === 'assessed' && $t->show_score === 'release' && ! $t->released_at && in_array($t->state, ['published', 'closed'], true), 'These scores need no release.');
                DB::table('cbt_tests')->where('id', $id)->update(['released_at' => now(), 'updated_at' => now()]);
                Registry::audit('cbt.released', ['test' => $id]);

                return redirect("/cbt/tests/$id")->with('status', 'Learners can now see their scores.');
            }
            $this->e->check($t->state === 'draft' && ! DB::table('cbt_attempts')->where('test_id', $id)->exists(), 'Only a draft can be deleted.');
            foreach (['cbt_targets', 'cbt_extra_time'] as $table) {
                DB::table($table)->where('test_id', $id)->delete();
            }
            DB::table('cbt_tests')->where('id', $id)->delete();
            Registry::audit('cbt.deleted', ['test' => $id, 'title' => $t->title]);

            return redirect('/cbt?unit='.$t->unit_id)->with('status', 'Draft deleted.');
        });
    }

    /**
     * A practice test for the next session in one step: same settings and term, the newest version of each question,
     * already sent for review. Another officer publishes it, like everything central.
     */
    private function clone(int $id)
    {
        $new = DB::transaction(function () use ($id) {
            $t = $this->find($id);
            $this->e->check($t->scope === 'central' && $t->kind === 'practice' && $t->state === 'published', 'Only a published practice test is copied to a new session.');
            Content::mustWrite((int) $t->subject, (int) $t->level);
            $session = DB::table('catalog')->find($t->session);
            $now = AcademicCalendar::current('session');
            $next = $now && $now->starts > $session->starts ? $now : DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where('starts', '>', $session->starts)->orderBy('starts')->first();
            $this->e->check((bool) $next, 'Headquarters has not set up the next session yet.');
            $term = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $next->id, 'position' => $t->term])->first();
            $this->e->check((bool) $term, "$next->name does not have that term yet.");
            $this->e->check(! DB::table('cbt_tests')->where(['cloned_from' => $id, 'session' => $next->id])->whereNotIn('state', ['archived'])->exists(), "This test was already copied to $next->name.");
            $roots = DB::table('questions')->whereIn('id', self::chosen($t))->pluck('root_id', 'id');
            $live = DB::table('questions')->whereIn('root_id', $roots)->where('state', 'published')->pluck('id', 'root_id');
            $ids = array_values(array_filter(array_map(fn ($q) => (int) ($live[$roots[$q] ?? 0] ?? 0), self::chosen($t))));
            $this->e->check((bool) $ids, 'None of its questions are in use any more.');
            $copy = array_diff_key((array) $t, array_flip(['id', 'state', 'author', 'publisher', 'published_at', 'released_at', 'created_at', 'updated_at', 'root_id', 'version']));
            $new = Content::start('test', ['session' => $next->id, 'term_id' => $term->id, 'questions' => json_encode($ids), 'draw' => $t->draw ? min($t->draw, count($ids)) : null, 'cloned_from' => $id, 'version' => 1] + $copy);
            Content::move('test', $new, 'submit', "Copied from test $id");

            return $new;
        });

        return redirect("/content/test/$new")->with('status', 'Copied to the new session and sent for review.');
    }

    // ---- Results of a test ------------------------------------------------------------------------------------

    /** The score that counts for each learner: [person => [ratio 0..1, score tenths, maximum tenths, attempts]]. */
    public static function scores(object $t, array $people): array
    {
        $out = [];
        foreach (DB::table('cbt_attempts')->where('test_id', $t->id)->whereIn('person_id', $people)->whereNotNull('submitted_at')->orderBy('attempt')->get()->groupBy('person_id') as $p => $all) {
            $ratio = fn ($a) => (float) $a->maximum > 0 ? (float) $a->score / (float) $a->maximum : 0.0;
            if ($t->scoring === 'average') {
                $out[$p] = ['ratio' => $all->avg($ratio), 'score' => null, 'maximum' => null, 'attempts' => $all->count()];

                continue;
            }
            $a = $t->scoring === 'last' ? $all->last() : $all->sortByDesc($ratio)->first();
            $out[$p] = ['ratio' => $ratio($a), 'score' => (float) $a->score, 'maximum' => (float) $a->maximum, 'attempts' => $all->count()];
        }

        return $out;
    }

    /**
     * A share of the test as marks of a result column: share x column maximum, rounded to the nearest mark step (0.1, or
     * 1 where marks are whole numbers), halves up. The only place this rounding is done.
     */
    public static function scaled(float $ratio, float $max, int $decimals): float
    {
        $steps = $decimals ? 10 : 1;

        return min($max, floor($ratio * $max * $steps + 0.5 + 1e-9) / $steps);
    }

    private function classOf(object $t, int $class, string $right): object
    {
        $c = self::classesFor($t, $right)->firstWhere('id', $class);
        abort_unless($c, 403);
        abort_unless(Results::mySubjects($c)->contains('id', $t->subject), 403, 'You do not teach this subject in this class.');

        return $c;
    }

    /** Learners of a class who take the subject. */
    private static function sitters(object $t, object $class)
    {
        $roster = Marks::roster($class, DB::table('catalog')->find($t->term_id));
        $offers = LearnerOptions::offered($class, $roster);

        return $roster->filter(fn ($p) => in_array((int) $t->subject, $offers[$p->id], true))->keyBy('id');
    }

    public function results(Request $r, int $id)
    {
        $t = $this->find($id);
        abort_unless($t->kind === 'assessed', 404);
        $classes = self::classesFor($t)->filter(fn ($c) => Results::mySubjects($c)->contains('id', $t->subject))->values();
        abort_if($classes->isEmpty(), 403);
        $class = $this->classOf($t, $r->integer('class') ?: $classes->first()->id, 'cbt.manage');
        Attempts::expire($t->id);
        $people = self::sitters($t, $class);
        $attempts = DB::table('cbt_attempts')->where('test_id', $id)->whereIn('person_id', $people->keys())->orderBy('attempt')->get()->groupBy('person_id');
        $component = self::components((int) $t->level, DB::table('catalog')->find($t->term_id), (int) $class->unit_id)[$t->component] ?? null;
        $weak = DB::table('cbt_answers as x')->join('cbt_attempts as a', 'a.id', 'x.attempt_id')->where('a.test_id', $id)->whereIn('a.person_id', $people->keys())->whereNotNull('a.submitted_at')->selectRaw('x.item, count(*) n, sum(x.marks = x.maximum) ok')->groupBy('x.item')->orderByRaw('sum(x.marks = x.maximum)/count(*)')->limit(5)->get();

        return view('cbt.results', compact('t', 'classes', 'class', 'people', 'attempts', 'weak') + ['column' => $component] + ['questions' => json_decode($t->questions, true), 'scores' => self::scores($t, $people->keys()->all()), 'decimals' => Marks::decimals((int) $class->unit_id), 'extra' => DB::table('cbt_extra_time')->where('test_id', $id)->get()->keyBy('person_id'),
            'transfer' => DB::table('cbt_transfers as x')->join('users as u', 'u.id', 'x.officer')->where(['x.test_id' => $id, 'x.class_id' => $class->id])->first(['x.*', 'u.name as by']), 'subject' => DB::table('catalog')->where('id', $t->subject)->value('name')]);
    }

    /** Extra minutes for one learner, for example for a disability. It also moves the end of an attempt already begun. */
    public function extraTime(Request $r, int $id)
    {
        $d = $r->validate(['class' => 'required|integer', 'person' => 'required|integer', 'minutes' => 'required|integer|between:0,180', 'reason' => 'required|string|min:3|max:200']);
        $t = $this->find($id);
        $class = $this->classOf($t, (int) $d['class'], 'cbt.manage');
        abort_unless(self::sitters($t, $class)->has((int) $d['person']), 404);
        $this->e->check($t->state === 'published', 'The test is not open.');
        AcademicCalendar::assertWritable($t->term_id, 'formal_cbt');
        DB::transaction(function () use ($t, $d) {
            $was = (int) DB::table('cbt_extra_time')->where(['test_id' => $t->id, 'person_id' => $d['person']])->lockForUpdate()->value('minutes');
            DB::table('cbt_extra_time')->updateOrInsert(['test_id' => $t->id, 'person_id' => $d['person']], ['minutes' => $d['minutes'], 'reason' => $d['reason'], 'officer' => auth()->id(), 'created_at' => now()]);
            foreach (DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $d['person']])->whereNull('submitted_at')->whereNotNull('deadline')->get() as $a) {
                DB::table('cbt_attempts')->where('id', $a->id)->update(['deadline' => \Carbon\Carbon::parse($a->deadline)->addMinutes($d['minutes'] - $was)]);
            }
            Registry::audit('cbt.extra-time', $d + ['test' => $t->id, 'before' => $was]);
        });

        return back()->with('status', 'Extra time saved.');
    }

    // ---- Transfer into the result sheet -----------------------------------------------------------------------

    /** What a transfer would write: [person => [value, old, conflict]]. */
    private function proposal(object $t, object $class, $people, float $max): array
    {
        $decimals = Marks::decimals((int) $class->unit_id);
        $sheet = DB::table('result_sheets')->where(['class_id' => $class->id, 'term_id' => $t->term_id])->first();
        $old = $sheet ? DB::table('scores')->where(['sheet_id' => $sheet->id, 'subject' => $t->subject, 'component' => $t->component])->get()->keyBy('person_id') : collect();
        $out = [];
        foreach (self::scores($t, $people->keys()->all()) as $p => $s) {
            $value = Marks::num(self::scaled($s['ratio'], $max, $decimals));
            $was = Marks::show($old[$p] ?? null);
            $out[$p] = ['value' => $value, 'old' => $was, 'conflict' => $was !== '' && $was !== $value, 'share' => $s['ratio']];
        }

        return $out;
    }

    private function transferable(object $t, object $class): array
    {
        $this->e->check($t->kind === 'assessed', 'Practice never goes into results.');
        $this->e->check(! DB::table('cbt_transfers')->where(['test_id' => $t->id, 'class_id' => $class->id])->exists(), 'The scores of this class were already transferred. A change now is a correction on the marks page.');
        Attempts::expire($t->id);
        $this->e->check($t->state === 'closed' || now()->greaterThan($t->closes_at), 'Learners can still take this test. Transfer the scores after it closes.');
        $people = self::sitters($t, $class);
        $this->e->check(! DB::table('cbt_attempts')->where('test_id', $t->id)->whereIn('person_id', $people->keys())->whereNull('submitted_at')->exists(), 'A learner with extra time is still writing.');
        $max = self::components((int) $t->level, DB::table('catalog')->find($t->term_id), (int) $class->unit_id)[$t->component][1] ?? null;
        $sheet = DB::table('result_sheets')->where(['class_id' => $class->id, 'term_id' => $t->term_id])->first();
        if ($sheet) {
            $max = collect(Results::scheme($sheet)['components'])->firstWhere('code', $t->component)['max'] ?? null;
        }
        $this->e->check($max !== null, 'The column of this test is no longer in the result format of the class.');

        return [$people, (float) $max];
    }

    public function transferPage(int $id, int $class)
    {
        $t = $this->find($id);
        $class = $this->classOf($t, $class, 'results.enter');
        [$people, $max] = $this->transferable($t, $class);

        return view('cbt.transfer', compact('t', 'class', 'people', 'max') + ['rows' => $this->proposal($t, $class, $people, $max), 'name' => self::components((int) $t->level, DB::table('catalog')->find($t->term_id), (int) $class->unit_id)[$t->component][0] ?? $t->component]);
    }

    public function transfer(Request $r, int $id, int $class)
    {
        $d = $r->validate(['conflict' => 'nullable|in:keep,replace', 'reason' => 'nullable|string|max:240']);
        $count = DB::transaction(function () use ($id, $class, $d) {
            DB::table('cbt_tests')->where('id', $id)->lockForUpdate()->first();
            $t = $this->find($id);
            $class = $this->classOf($t, $class, 'results.enter');
            AcademicCalendar::assertWritable($t->term_id, 'cbt_transfer');
            [$people, $max] = $this->transferable($t, $class);
            $sheet = app(Results::class)->sheet($class->id, $t->term_id, true);
            $sheet = DB::table('result_sheets')->lockForUpdate()->find($sheet->id);
            Marks::guard($class, $sheet, (int) $t->subject, 'cbt_transfer');
            $rows = $this->proposal($t, $class, $people, $max);
            $this->e->check((bool) $rows, 'No learner of this class has taken the test.');
            $clash = array_filter($rows, fn ($x) => $x['conflict']);
            if ($clash) {
                $this->e->check(in_array($d['conflict'] ?? null, ['keep', 'replace'], true), count($clash).' learner(s) already have another mark in this column. Choose whether to keep or replace those marks.');
                $this->e->check(mb_strlen(trim($d['reason'] ?? '')) >= 5, 'Give a reason for keeping or replacing the marks already there.');
            }
            $write = array_filter($rows, fn ($x) => ! $x['conflict'] || $d['conflict'] === 'replace');
            $write && Marks::write($class, $sheet, (int) $t->subject, array_map(fn ($x) => [$t->component => $x['value']], $write), 'cbt');
            $replaced = $clash && $d['conflict'] === 'replace' ? count($clash) : 0;
            DB::table('cbt_transfers')->insert(['test_id' => $id, 'class_id' => $class->id, 'sheet_id' => $sheet->id, 'component' => $t->component, 'written' => count($write), 'kept' => $clash && ! $replaced ? count($clash) : 0, 'replaced' => $replaced, 'reason' => $clash ? trim($d['reason']) : null, 'officer' => auth()->id(), 'created_at' => now()]);
            Registry::audit('cbt.transferred', ['test' => $id, 'class' => $class->id, 'sheet' => $sheet->id, 'written' => count($write), 'conflicts' => count($clash), 'choice' => $clash ? $d['conflict'] : null]);

            return count($write);
        });

        return redirect("/cbt/tests/$id/results?class=$class")->with('status', "$count score(s) went into the result sheet.");
    }
}
