<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 schemes of work (R13). Central schemes are written at HQ or LGEA level with scheme.manage.
 * Schools with scheme.adapt copy a published scheme into a local draft, adapt it and publish it for themselves.
 * The scheme that applies to a school is its own published adaptation, otherwise the closest published scheme on its path.
 */
class Curriculum
{
    public function __construct(private Education $e) {}

    public static function canAuthor(int $unit): bool
    {
        $kind = DB::table('units')->where('id', $unit)->value('kind');

        return Ops::can('scheme.manage', $unit) || ($kind === 'school' && Ops::can('scheme.adapt', $unit));
    }

    public static function effective(int $unit, int $level, int $subject, int $term)
    {
        $path = Scope::path($unit);

        return DB::table('schemes')->where(['level' => $level, 'subject' => $subject, 'term_id' => $term, 'state' => 'published'])->whereIn('unit_id', $path)->get()
            ->sortBy(fn ($s) => array_search($s->unit_id, $path))->first();
    }

    public static function weekOf($term, string $day): int
    {
        return $term && $term->starts ? max(1, intdiv(\Carbon\Carbon::parse($term->starts)->diffInDays(\Carbon\Carbon::parse($day), false), 7) + 1) : 1;
    }

    /** Lines "week | topic | subtopics | objectives | reference | periods". Plain text only. */
    public static function weeks(string $text): array
    {
        $e = app(Education::class);
        $weeks = [];
        foreach (array_filter(array_map('trim', preg_split('/\R/', $text))) as $line) {
            $p = array_map('trim', explode('|', $line));
            $p = array_pad($p, 6, '');
            $e->check(ctype_digit($p[0]) && (int) $p[0] >= 1 && (int) $p[0] <= 20 && strlen($p[1]) >= 2 && strlen($p[1]) <= 200 && strlen($p[2]) <= 2000 && strlen($p[3]) <= 2000 && strlen($p[4]) <= 300 && ($p[5] === '' || (ctype_digit($p[5]) && (int) $p[5] <= 20)),
                "Week line \"$line\" must be: week | topic | subtopics | objectives | reference | periods.");
            $e->check(! isset($weeks[(int) $p[0]]), "Week {$p[0]} is repeated.");
            $weeks[(int) $p[0]] = ['week' => (int) $p[0], 'topic' => $p[1], 'subtopics' => $p[2] ?: null, 'objectives' => $p[3] ?: null, 'reference' => $p[4] ?: null, 'periods' => $p[5] === '' ? 1 : (int) $p[5]];
        }
        $e->check(count($weeks) > 0, 'Add at least one week.');
        ksort($weeks);

        return array_values($weeks);
    }

    public function index(Request $r)
    {
        // A teacher sees the NSUBEB scheme of their own subjects and ticks the weeks the class has completed (owner
        // request, 26 December 2026). Offices that write schemes keep the page below.
        if (! Ops::units('scheme.manage')->count() && LearningItems::taught()) {
            return $this->forTeacher($r);
        }
        $units = Ops::units('scheme.manage')->union(Ops::units('scheme.adapt'))->union(Ops::units('lesson.write'))->union(Ops::units('lesson.view'));
        abort_if($units->isEmpty(), 403);
        $unit = (int) ($r->integer('unit') ?: $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $filters = $r->validate(['level' => 'nullable|integer', 'subject' => 'nullable|integer', 'term' => 'nullable|integer', 'open' => 'nullable|integer']);
        $q = DB::table('schemes as s')->join('catalog as l', 'l.id', 's.level')->join('catalog as sub', 'sub.id', 's.subject')->join('catalog as t', 't.id', 's.term_id')
            ->whereIn('s.unit_id', Scope::path($unit))->select('s.*', 'l.name as level_name', 'sub.name as subject_name', 't.name as term_name');
        foreach (['level' => 's.level', 'subject' => 's.subject', 'term' => 's.term_id'] as $k => $col) {
            if ($filters[$k] ?? null) {
                $q->where($col, $filters[$k]);
            }
        }
        $schemes = $q->orderByDesc('s.id')->limit(100)->get();
        $open = ($filters['open'] ?? null) ? $schemes->firstWhere('id', $filters['open']) : null;
        $weeks = $open ? DB::table('scheme_weeks')->where('scheme_id', $open->id)->orderBy('week')->get() : collect();
        $refs = fn ($type) => DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();
        $author = self::canAuthor($unit);

        return view('operations.curriculum', compact('units', 'unit', 'schemes', 'open', 'weeks', 'author') + ['levels' => $refs('level'), 'subjects' => $refs('subject'), 'terms' => DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where(['t.type' => 'term', 't.active' => 1])->orderByDesc('s.name')->orderBy('t.position')->get(['t.*', 's.name as session_name'])]);
    }

    /** The scheme of one class and subject for a term, week by week and day by day, with the weeks completed. */
    private function forTeacher(Request $r)
    {
        $taught = LearningItems::taught();
        $pick = (string) $r->input('for', array_key_first($taught));
        abort_unless(isset($taught[$pick]), 403);
        [$class, $subject] = $taught[$pick];
        // Only the current term of the current session (owner decision, 26 December 2026).
        $now = LearningItems::currentTerm($class);
        $term = (int) ($now->position ?? 1);
        $terms = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $class->session, 'active' => 1])->orderBy('position')->get()->keyBy('position');
        $items = Content::items((int) $class->level, (int) $subject->id, $term);
        $weeks = $items->groupBy('week');
        $day = LearningItems::dayNotes($class, (int) $subject->id, $items);
        $done = DB::table('scheme_progress as p')->join('users as u', 'u.id', 'p.officer')->where(['p.class_id' => $class->id, 'p.subject' => $subject->id, 'p.term' => $term])->get(['p.week', 'p.done_at', 'u.name as by'])->keyBy('week');

        return view('operations.scheme-teacher', compact('now', 'taught', 'pick', 'class', 'subject', 'term', 'terms', 'weeks', 'done', 'day') + ['session' => DB::table('catalog')->where('id', $class->session)->value('name')]);
    }

    /** Ticks or unticks a week of the scheme as completed by the class. */
    public function week(Request $r)
    {
        $d = $r->validate(['for' => 'required|string|max:40', 'term' => 'required|integer|between:1,3', 'week' => 'required|integer|between:1,20', 'done' => 'nullable|boolean']);
        // Only weeks of the current term are ticked.
        $taught = LearningItems::taught();
        abort_unless(isset($taught[$d['for']]), 403);
        [$class, $subject] = $taught[$d['for']];
        abort_unless((int) $d['term'] === (int) (LearningItems::currentTerm($class)->position ?? 0), 403, 'Only weeks of the current term can be ticked.');
        AcademicCalendar::assertWritable((int) $class->session, 'lesson_notes');
        $key = ['class_id' => $class->id, 'subject' => $subject->id, 'term' => $d['term'], 'week' => $d['week']];
        if ($r->boolean('done')) {
            // Only when the learners have a note for every day of the week that has a SUBEB lesson.
            $days = Content::items((int) $class->level, (int) $subject->id, (int) $d['term'])->where('week', $d['week']);
            $notes = LearningItems::dayNotes($class, (int) $subject->id, $days);
            $names = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
            $missing = $days->filter(fn ($i) => $notes[$i->id]['root'] && $notes[$i->id]['notes']->isEmpty())->map(fn ($i) => $names[$i->day])->values();
            $this->e->check($days->contains(fn ($i) => $notes[$i->id]['root']), 'This week has no SUBEB lessons yet, so there is nothing to complete.');
            $this->e->check($missing->isEmpty(), 'Add a note for your learners first, on '.$missing->implode(', ').'. Then mark the week as completed.');
            DB::table('scheme_progress')->insertOrIgnore($key + ['officer' => auth()->id(), 'done_at' => now()]);
        } else {
            DB::table('scheme_progress')->where($key)->delete();
        }
        Registry::audit($r->boolean('done') ? 'scheme.week.done' : 'scheme.week.undone', $key);

        return back()->with('status', 'Week '.$d['week'].($r->boolean('done') ? ' marked as completed.' : ' is no longer marked as completed.'));
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:create,publish,archive,adapt'])['action'];

        return DB::transaction(function () use ($r, $action) {
            if ($action === 'create') {
                $d = $r->validate(['unit' => 'required|integer', 'level' => 'required|integer|exists:catalog,id,type,level,active,1', 'subject' => 'required|integer|exists:catalog,id,type,subject,active,1',
                    'term' => 'required|integer|exists:catalog,id,type,term', 'title' => 'required|string|max:160', 'weeks' => 'required|string|max:60000', 'replaces' => 'nullable|integer']);
                abort_unless(self::canAuthor($d['unit']), 403);
                $weeks = self::weeks($d['weeks']);
                $parent = null;
                if ($d['replaces'] ?? null) {
                    $old = DB::table('schemes')->whereIn('unit_id', Scope::path($d['unit']))->find($d['replaces']);
                    $this->e->check((bool) $old, 'Unknown scheme.');
                    $parent = $old->unit_id === $d['unit'] ? $old->parent_id : $old->id;
                }
                $id = DB::table('schemes')->insertGetId(['unit_id' => $d['unit'], 'level' => $d['level'], 'subject' => $d['subject'], 'term_id' => $d['term'], 'parent_id' => $parent,
                    'title' => $d['title'], 'state' => 'draft', 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('scheme_weeks')->insert(array_map(fn ($w) => $w + ['scheme_id' => $id], $weeks));
                Ops::step('scheme', $id, null, 'draft', null, ['weeks' => count($weeks), 'parent' => $parent]);

                return redirect("/curriculum?unit={$d['unit']}&open=$id")->with('status', 'Scheme saved as a draft.');
            }
            $s = DB::table('schemes')->lockForUpdate()->find($r->integer('scheme'));
            abort_unless($s, 404);
            if ($action === 'adapt') {
                $unit = $r->integer('unit');
                abort_unless(DB::table('units')->where(['id' => $unit, 'kind' => 'school'])->exists() && Ops::can('scheme.adapt', $unit) && in_array($s->unit_id, Scope::path($unit)) && $s->state === 'published', 403);
                $id = DB::table('schemes')->insertGetId(['unit_id' => $unit, 'level' => $s->level, 'subject' => $s->subject, 'term_id' => $s->term_id, 'parent_id' => $s->id,
                    'title' => $s->title.' (local)', 'state' => 'draft', 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('scheme_weeks')->insert(DB::table('scheme_weeks')->where('scheme_id', $s->id)->get()->map(fn ($w) => ['scheme_id' => $id] + collect($w)->except('id', 'scheme_id')->all())->all());
                Ops::step('scheme', $id, null, 'draft', 'Local adaptation of scheme '.$s->id);

                return redirect("/curriculum?unit=$unit&open=$id")->with('status', 'Local copy created. Edit it as a new version, then publish.');
            }
            abort_unless(self::canAuthor($s->unit_id), 403);
            if ($action === 'publish') {
                \App\Impersonation::guard('scheme.publish');
                $this->e->check($s->state === 'draft', 'Only drafts can be published.');
                DB::table('schemes')->where(['unit_id' => $s->unit_id, 'level' => $s->level, 'subject' => $s->subject, 'term_id' => $s->term_id, 'state' => 'published'])->update(['state' => 'superseded', 'updated_at' => now()]);
            }
            $to = $action === 'publish' ? 'published' : 'archived';
            DB::table('schemes')->where('id', $s->id)->update(['state' => $to, 'updated_at' => now()]);
            Ops::step('scheme', $s->id, $s->state, $to);

            return back()->with('status', "Scheme $to.");
        });
    }
}
