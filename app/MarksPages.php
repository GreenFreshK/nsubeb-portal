<?php

namespace App;

use App\Reports\MarksReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The marks entry screens: the class grid with autosave, one learner, the class teacher's part, and the marks lists of the user. */
class MarksPages
{
    public function __construct(private Education $e, private Results $results) {}

    /** The class, term and (when asked) subject of a request, all checked. Creates the sheet when $create. */
    public function open(Request $r, bool $subject = true, bool $create = false): array
    {
        $d = $r->validate(['class' => 'required|integer', 'term' => 'required|integer', 'subject' => ($subject ? 'required' : 'nullable').'|integer']);
        $class = Ops::classAllowed('results.enter', $d['class']);
        $term = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $class->session])->find($d['term']);
        abort_unless($term, 404);
        $mine = Results::mySubjects($class)->keyBy('id');
        $one = $subject ? $mine->get($d['subject']) : null;
        abort_if($subject && ! $one, 403, 'You are not assigned to enter this subject in this class.');
        $sheet = $create ? DB::transaction(fn () => $this->results->sheet($class->id, $term->id, true)) : $this->results->sheet($class->id, $term->id);

        return [$class, $term, $one, $sheet, $mine];
    }

    public static function scheme(object $class, object $term, ?object $sheet): ?array
    {
        return $sheet ? Results::scheme($sheet) : Results::nextScheme($class, $term);
    }

    public function index(Request $r)
    {
        $schools = Ops::units('results.enter')->where('kind', 'school')->sortBy('name');
        abort_if($schools->isEmpty(), 403);
        $d = $r->validate(['school' => 'nullable|integer', 'term' => 'nullable|integer', 'class' => 'nullable|integer', 'subject' => 'nullable|integer']);
        $picked = ($d['class'] ?? null) ? Ops::classAllowed('results.enter', $d['class']) : null;
        $school = (int) ($picked->unit_id ?? $d['school'] ?? $schools->first()->id);
        abort_unless($schools->has($school), 403);
        $all = Ops::classes('results.enter', $school);
        $sessions = $all->unique('session');
        $terms = DB::table('catalog as t')->join('catalog as s', 's.id', 't.parent_id')->where('t.type', 'term')->whereIn('t.parent_id', $sessions->pluck('session'))->orderByDesc('s.name')->orderBy('t.position')->orderBy('t.starts')->select('t.*', 's.name as session_name')->get();
        $now = AcademicCalendar::current('term');
        $term = $terms->firstWhere('id', $d['term'] ?? 0) ?? ($picked ? $terms->where('parent_id', $picked->session)->firstWhere('id', $now?->id) ?? $terms->firstWhere('parent_id', $picked->session) : null)
            ?? $terms->firstWhere('id', $now?->id) ?? $terms->first();
        $classes = $term ? $all->where('session', $term->parent_id)->values() : collect();
        $class = $picked && $term && $picked->session === $term->parent_id ? $classes->firstWhere('id', $picked->id) : null;
        $subjects = $class ? Results::mySubjects($class) : collect();
        $subject = $subjects->firstWhere('id', $d['subject'] ?? 0);
        $base = compact('schools', 'school', 'terms', 'term', 'classes', 'class', 'subjects', 'subject');
        if (! $class || ! $subject) {
            $progress = $term ? Marks::progress($classes, $term) : [];
            $lists = collect();
            foreach ($class ? [$class] : $classes as $c) {
                foreach (Results::mySubjects($c) as $x) {
                    isset($progress[$c->id][$x->id]) && $lists->push((object) (['class' => $c, 'subject' => $x] + $progress[$c->id][$x->id]));
                }
            }

            return view('marks.lists', $base + compact('lists'));
        }
        $sheet = $this->results->sheet($class->id, $term->id);
        $scheme = self::scheme($class, $term, $sheet);
        $roster = Marks::roster($class, $term);
        $offered = LearnerOptions::offered($class, $roster);
        $taking = $roster->filter(fn ($p) => in_array((int) $subject->id, $offered[$p->id], true))->values();
        $scores = $sheet ? DB::table('scores')->where(['sheet_id' => $sheet->id, 'subject' => $subject->id])->get()->groupBy('person_id')->map->keyBy('component') : collect();
        $lines = $sheet ? Marks::lines($sheet, (int) $subject->id) : [];
        $closed = self::closed($term, 'score_entry');
        $teachers = Marks::teachers([$class->id])[$class->id] ?? [];
        $batches = $sheet ? DB::table('mark_batches as b')->join('users as u', 'u.id', 'b.officer')->where('b.sheet_id', $sheet->id)->where(fn ($q) => $q->where('b.subject', $subject->id)->orWhereNull('b.subject'))->orderByDesc('b.id')->limit(8)->get(['b.*', 'u.name as by']) : collect();

        return view('marks.grid', $base + compact('sheet', 'scheme', 'roster', 'taking', 'scores', 'lines', 'closed', 'batches') + ['state' => $sheet->state ?? 'draft', 'decimals' => Marks::decimals($class->unit_id),
            'teacher' => implode('; ', $teachers[$subject->id] ?? $teachers[0] ?? []), 'officer' => Ops::can('classes.all', $class->unit_id), 'ai' => MarksScan::ready($class->unit_id),
            'choice' => collect(LearnerOptions::choices(Results::subjects($class->id)->pluck('id')->map(fn ($i) => (int) $i)->all()))->first(fn ($c) => in_array((int) $subject->id, $c->subjects, true)), 'canSet' => LearnerOptions::canSet($class)]);
    }

    /** Why marks cannot be changed in the term, or null. */
    public static function closed(object $period, string $activity): ?string
    {
        try {
            AcademicCalendar::assertWritable($period, $activity);

            return null;
        } catch (ValidationException $x) {
            return collect($x->errors())->flatten()->first();
        }
    }

    /** Autosave. Good marks are saved; the others come back with what is wrong. Answers are JSON. */
    public function cells(Request $r)
    {
        $d = $r->validate(['cells' => 'required|array|max:500', 'cells.*' => 'array|max:20', 'cells.*.*' => 'nullable|string|max:300', 'was' => 'nullable|array|max:500', 'was.*' => 'array|max:20', 'was.*.*' => 'nullable|string|max:300']);
        [$class, , $subject, $sheet] = $this->open($r, true, true);

        return DB::transaction(function () use ($d, $class, $subject, $sheet) {
            $sheet = DB::table('result_sheets')->lockForUpdate()->find($sheet->id);
            [$cells, $clash, $now] = Marks::clashes((int) $sheet->id, (int) $subject->id, $d['cells'], $d['was'] ?? []);
            $done = Marks::write($class, $sheet, (int) $subject->id, $cells, 'manual', null, false);
            foreach ($clash as $p => $words) {
                $done['errors'][$p] = ($done['errors'][$p] ?? []) + $words;
            }

            return response()->json(['saved' => $done['changed'], 'errors' => (object) $done['errors'], 'now' => (object) $now, 'lines' => Marks::lines($sheet, (int) $subject->id, array_map('intval', array_keys($d['cells']))), 'at' => now()->format('H:i:s')]);
        });
    }

    /** Every subject of one learner, for officers with the whole school. */
    public function learner(Request $r)
    {
        [$class, $term, , $sheet, $mine] = $this->open($r, false);
        Ops::allow('classes.all', $class->unit_id);
        $scheme = self::scheme($class, $term, $sheet);
        $roster = Marks::roster($class, $term);
        $p = $roster->firstWhere('id', $r->integer('person')) ?? $roster->first();
        $offered = $p ? LearnerOptions::offered($class, [$p])[$p->id] : [];
        $subjects = $mine->whereIn('id', $offered);
        if ($r->isMethod('post')) {
            $this->e->check((bool) $p, 'Choose a learner.');
            $d = $r->validate(['person' => 'required|integer', 'score' => 'required|array', 'score.*' => 'array', 'score.*.*' => 'nullable|string|max:300']);
            abort_unless((int) $p->id === (int) $d['person'], 403);
            $n = DB::transaction(function () use ($d, $class, $term, $p) {
                $sheet = $this->results->sheet($class->id, $term->id, true);
                $n = 0;
                foreach ($d['score'] as $subject => $values) {
                    $n += Marks::write($class, $sheet, (int) $subject, [$p->id => $values], 'manual')['changed'];
                }

                return $n;
            });

            return redirect("/marks/learner?class=$class->id&term=$term->id&person=$p->id")->with('status', $n ? "$n mark(s) saved." : 'Nothing was changed.');
        }
        $scores = $sheet && $p ? DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $p->id])->get()->groupBy('subject')->map->keyBy('component') : collect();
        $row = $sheet && $p ? Results::compute($sheet)['learners'][$p->id] ?? null : null;

        return view('marks.learner', compact('class', 'term', 'sheet', 'scheme', 'roster', 'p', 'subjects', 'scores', 'row') + ['closed' => self::closed($term, 'score_entry'), 'state' => $sheet->state ?? 'draft', 'decimals' => Marks::decimals($class->unit_id)]);
    }

    /** The class teacher's part: comment, behaviour ratings and the attendance of the term. Saved by Results (behaviour). */
    public function remarks(Request $r)
    {
        [$class, $term, , $sheet] = $this->open($r, false, ! self::closed(DB::table('catalog')->find($r->integer('term')) ?? abort(404), 'score_entry'));
        abort_unless($sheet, 404);
        $scheme = Results::scheme($sheet);
        $roster = Marks::roster($class, $term);
        $res = Results::compute($sheet);
        $attendance = $roster->mapWithKeys(fn ($p) => [$p->id => Results::attendanceFor($p->id, $term)]);

        return view('marks.remarks', compact('class', 'term', 'sheet', 'scheme', 'roster', 'res', 'attendance') + ['behaviours' => Results::behaviours()->where('active', 1), 'closed' => self::closed($term, 'score_entry'),
            'on' => fn ($k) => ! isset($scheme['options']) || in_array($k, $scheme['options'], true), 'opened' => AcademicCalendar::timesOpened($term, $class->unit_id), 'bank' => Behaviour::comments(),
            'ratings' => DB::table('behaviour_ratings')->where('sheet_id', $sheet->id)->get()->groupBy('person_id')->map->pluck('rating', 'behaviour'), 'comments' => DB::table('result_comments')->where(['sheet_id' => $sheet->id, 'kind' => 'teacher'])->pluck('body', 'person_id'),
            'allowed' => Marks::mayRemark($class)]);
    }

    public function completion(Request $r)
    {
        return \App\Reports\Screen::show(new MarksReport, $r);
    }
}
