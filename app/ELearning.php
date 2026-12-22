<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10 e-learning (R08). Courses are written by school or central authors, hidden until a different
 * officer with elearning.approve approves them, and reach learners only through a class assignment by a teacher
 * of that class. Lessons reuse e-library items, quizzes reuse the CBT engine, and progress is resumable.
 */
class ELearning
{
    public function __construct(private Education $e) {}

    private function learner()
    {
        $me = Ops::me();

        return $me && $me->kind === 'learner' ? $me : null;
    }

    private function learnerClass($me): ?int
    {
        return DB::table('placements')->where(['person_id' => $me->id, 'current' => 1])->value('class_id');
    }

    public function index(Request $r)
    {
        if ($me = $this->learner()) {
            $class = $this->learnerClass($me);
            $unit = $class ? DB::table('class_groups')->where('id', $class)->value('unit_id') : DB::table('enrolments')->where(['person_id' => $me->id, 'current' => 1])->value('unit_id');
            abort_unless($unit && Ops::can('elearning.learn', $unit), 403);
            if (! $class) {
                return view('operations.elearning-learner', ['courses' => collect(), 'unplaced' => true]);
            }
            $courses = DB::table('courses as c')->join('course_classes as cc', 'cc.course_id', 'c.id')->where(['cc.class_id' => $class, 'c.state' => 'approved'])->select('c.*')->get()
                ->map(function ($c) use ($me) {
                    $total = DB::table('course_lessons')->where('course_id', $c->id)->count();
                    $done = DB::table('lesson_progress as p')->join('course_lessons as l', 'l.id', 'p.lesson_id')->where(['l.course_id' => $c->id, 'p.person_id' => $me->id])->whereNotNull('p.completed_at')->count();
                    $c->progress = $total ? round($done * 100 / $total) : 0;

                    return $c;
                });

            return view('operations.elearning-learner', compact('courses'));
        }
        $authorUnits = Ops::units('elearning.author');
        $approveUnits = Ops::units('elearning.approve');
        abort_if($authorUnits->isEmpty() && $approveUnits->isEmpty(), 403);
        $mine = DB::table('courses')->where('author', auth()->id())->orderByDesc('id')->get();
        $pending = $approveUnits->isEmpty() ? collect() : DB::table('courses')->whereIn('unit_id', $approveUnits->keys())->where('state', 'submitted')->get();
        $available = DB::table('courses')->where('state', 'approved')->whereIn('unit_id', $authorUnits->keys()->flatMap(fn ($u) => Scope::path($u))->unique())->orderBy('title')->get();
        $refs = fn ($type) => DB::table('catalog')->where(['type' => $type, 'active' => 1])->orderBy('position')->orderBy('name')->get();

        return view('operations.elearning', compact('authorUnits', 'mine', 'pending', 'available') + ['subjects' => $refs('subject'), 'levels' => $refs('level')]);
    }

    /** Course visibility: author, approvers over the course unit, teachers who can assign it, or an assigned learner once approved. */
    private function course(int $id)
    {
        $c = DB::table('courses')->find($id);
        abort_unless($c, 404);
        if ($me = $this->learner()) {
            $class = $this->learnerClass($me);
            abort_unless($c->state === 'approved' && $class && DB::table('course_classes')->where(['course_id' => $id, 'class_id' => $class])->exists(), 403);

            return [$c, 'learner'];
        }
        if ($c->author === auth()->id()) {
            return [$c, 'author'];
        }
        if (Ops::can('elearning.approve', $c->unit_id)) {
            return [$c, 'approver'];
        }
        $teacherUnits = Ops::units('elearning.author')->keys();
        abort_unless($c->state === 'approved' && $teacherUnits->contains(fn ($u) => in_array($c->unit_id, Scope::path($u))), 403);

        return [$c, 'teacher'];
    }

    public function show(Request $r, int $id)
    {
        [$course, $role] = $this->course($id);
        $lessons = DB::table('course_lessons')->where('course_id', $id)->orderBy('position')->get();
        $me = $this->learner();
        $progress = $me ? DB::table('lesson_progress')->where('person_id', $me->id)->whereIn('lesson_id', $lessons->pluck('id'))->get()->keyBy('lesson_id') : collect();
        $open = $lessons->firstWhere('id', $r->integer('lesson')) ?? ($me ? $lessons->first(fn ($l) => ! ($progress[$l->id]->completed_at ?? null)) : null);
        if ($open && $me) {
            DB::table('lesson_progress')->insertOrIgnore(['person_id' => $me->id, 'lesson_id' => $open->id, 'opened_at' => now()]);
        }
        $readable = ELibrary::readable()->whereIn('i.id', $lessons->pluck('library_item_id')->filter())->pluck('i.id')->all();
        $classes = $role === 'learner' ? collect() : DB::table('course_classes as cc')->join('class_groups as g', 'g.id', 'cc.class_id')->where('cc.course_id', $id)->select('g.*', 'cc.test_id')->get();
        $myClasses = in_array($role, ['teacher', 'author', 'approver']) ? Ops::units('elearning.author')->filter(fn ($u) => $u->kind === 'school' && in_array($course->unit_id, Scope::path($u->id)))->flatMap(fn ($u) => Ops::classes('elearning.author', $u->id)) : collect();
        $class = $me ? $this->learnerClass($me) : null;
        $assignments = DB::table('course_assignments')->where('course_id', $id)->when($class, fn ($q) => $q->where('class_id', $class))->orderBy('due')->get();
        $submissions = DB::table('submissions as s')->join('people as p', 'p.id', 's.person_id')->whereIn('s.assignment_id', $assignments->pluck('id'))->when($me, fn ($q) => $q->where('s.person_id', $me->id))
            ->select('s.*', 'p.surname', 'p.first_name')->get()->groupBy('assignment_id');
        $library = in_array($role, ['author']) && in_array($course->state, ['draft', 'returned']) ? ELibrary::readable()->orderBy('i.title')->limit(200)->get() : collect();
        $quiz = $class ? DB::table('course_classes')->where(['course_id' => $id, 'class_id' => $class])->value('test_id') : null;
        $steps = Ops::steps('course', $id);
        $tests = $myClasses->isEmpty() ? collect() : DB::table('cbt_tests as t')->join('cbt_targets as g', 'g.test_id', 't.id')->join('class_groups as c', 'c.id', 'g.class_id')->whereIn('g.class_id', $myClasses->pluck('id'))->where('t.state', 'published')->orderByDesc('t.id')->limit(100)->get(['t.id', 't.title', 'c.name as class_name']);

        return view('operations.course', compact('tests', 'course', 'role', 'lessons', 'progress', 'open', 'readable', 'classes', 'myClasses', 'assignments', 'submissions', 'library', 'quiz', 'steps', 'me'));
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:course,lesson,submit,approve,return,withdraw,assign,assignment,work,mark,complete'])['action'];

        return DB::transaction(function () use ($r, $action) {
            if ($action === 'course') {
                $d = $r->validate(['unit' => 'required|integer', 'subject' => 'required|integer|exists:catalog,id,type,subject', 'level' => 'nullable|integer|exists:catalog,id,type,level', 'title' => 'required|string|max:200', 'summary' => 'nullable|string|max:3000']);
                Ops::allow('elearning.author', $d['unit']);
                $id = DB::table('courses')->insertGetId(collect($d)->except('unit')->all() + ['unit_id' => $d['unit'], 'state' => 'draft', 'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                Ops::step('course', $id, null, 'draft');

                return redirect("/elearning/course/$id")->with('status', 'Course created. Add lessons, then submit it for approval.');
            }
            $c = DB::table('courses')->lockForUpdate()->find($r->integer('course'));
            abort_unless($c, 404);
            [, $role] = $this->course($c->id);
            switch ($action) {
                case 'lesson':
                    abort_unless($role === 'author' && in_array($c->state, ['draft', 'returned']), 403);
                    $d = $r->validate(['title' => 'required|string|max:200', 'body' => 'nullable|string|max:100000', 'library_item_id' => 'nullable|integer']);
                    $this->e->check(! ($d['library_item_id'] ?? null) || ELibrary::readable()->where('i.id', $d['library_item_id'])->exists(), 'Choose a published e-library item you can read.');
                    $this->e->check(filled($d['body'] ?? null) || ($d['library_item_id'] ?? null), 'Add text or an e-library item.');
                    DB::table('course_lessons')->insert($d + ['course_id' => $c->id, 'position' => (int) DB::table('course_lessons')->where('course_id', $c->id)->max('position') + 1, 'created_at' => now(), 'updated_at' => now()]);

                    return back()->with('status', 'Lesson added.');
                case 'submit':
                    abort_unless($role === 'author', 403);
                    $this->e->check(in_array($c->state, ['draft', 'returned']) && DB::table('course_lessons')->where('course_id', $c->id)->exists(), 'Add at least one lesson to a draft before submitting.');

                    return $this->move($c, 'submitted', $r->input('comment'));
                case 'approve':
                case 'return':
                    \App\Impersonation::guard('course.moderate');
                    abort_unless($role === 'approver' && $c->author !== auth()->id(), 403);
                    $this->e->check($c->state === 'submitted', 'Only submitted courses can be moderated.');
                    abort_unless(Ops::holdsRole(Ops::workflow('course')?->approval_role, $c->unit_id), 403);
                    if ($action === 'return') {
                        $r->validate(['comment' => 'required|string|max:500']);
                    }
                    if ($action === 'approve') {
                        DB::table('courses')->where('id', $c->id)->update(['approved_by' => auth()->id()]);
                        Library::send('course.approved', $c->unit_id, $c->id);
                    }

                    return $this->move($c, $action === 'approve' ? 'approved' : 'returned', $r->input('comment'));
                case 'withdraw':
                    abort_unless(in_array($role, ['author', 'approver']), 403);

                    return $this->move($c, 'withdrawn', $r->input('comment'));
                case 'assign':
                    $d = $r->validate(['class' => 'required|integer', 'test' => 'nullable|integer']);
                    $class = Ops::classAllowed('elearning.author', $d['class']);
                    $this->e->check($c->state === 'approved' && in_array($c->unit_id, Scope::path($class->unit_id)), 'Only approved courses available to this school can be assigned.');
                    $this->e->check(! ($d['test'] ?? null) || DB::table('cbt_targets')->where(['test_id' => $d['test'], 'class_id' => $class->id])->exists(), 'The quiz must be a CBT test for this class.');
                    DB::table('course_classes')->updateOrInsert(['course_id' => $c->id, 'class_id' => $class->id], ['officer' => auth()->id(), 'test_id' => $d['test'] ?? null, 'created_at' => now()]);
                    Registry::audit('course.assigned', ['course' => $c->id, 'class' => $class->id]);

                    return back()->with('status', 'Course assigned to the class.');
                case 'assignment':
                    $d = $r->validate(['class' => 'required|integer', 'title' => 'required|string|max:200', 'instructions' => 'required|string|max:5000', 'due' => 'required|date_format:Y-m-d|after_or_equal:today', 'maximum' => 'required|numeric|min:1|max:100']);
                    Ops::classAllowed('elearning.author', $d['class']);
                    $this->e->check(DB::table('course_classes')->where(['course_id' => $c->id, 'class_id' => $d['class']])->exists(), 'Assign the course to the class first.');
                    DB::table('course_assignments')->insert(collect($d)->except('class')->all() + ['course_id' => $c->id, 'class_id' => $d['class'], 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

                    return back()->with('status', 'Assignment set.');
                case 'work':
                    $me = $this->learner();
                    abort_unless($me && $role === 'learner', 403);
                    $d = $r->validate(['assignment' => 'required|integer', 'body' => 'required|string|max:20000']);
                    $a = DB::table('course_assignments')->where(['id' => $d['assignment'], 'course_id' => $c->id, 'class_id' => $this->learnerClass($me)])->first();
                    $this->e->check((bool) $a, 'Assignment not found for your class.');
                    $this->e->check(! DB::table('submissions')->where(['assignment_id' => $a->id, 'person_id' => $me->id])->exists(), 'You have already submitted this assignment.');
                    DB::table('submissions')->insert(['assignment_id' => $a->id, 'person_id' => $me->id, 'body' => $d['body'], 'created_at' => now(), 'updated_at' => now()]);
                    Registry::audit('course.submission', ['assignment' => $a->id, 'late' => today()->toDateString() > $a->due]);

                    return back()->with('status', today()->toDateString() > $a->due ? 'Submitted after the due date.' : 'Submitted.');
                case 'mark':
                    $d = $r->validate(['submission' => 'required|integer', 'score' => 'required|numeric|min:0', 'feedback' => 'nullable|string|max:3000']);
                    $s = DB::table('submissions')->lockForUpdate()->find($d['submission']);
                    $a = $s ? DB::table('course_assignments')->where('course_id', $c->id)->find($s->assignment_id) : null;
                    abort_unless($a, 404);
                    Ops::classAllowed('elearning.author', $a->class_id);
                    $this->e->check(Results::tenths($d['score']) !== null && $d['score'] <= $a->maximum, "Score must be between 0 and $a->maximum with at most one decimal place.");
                    DB::table('submissions')->where('id', $s->id)->update(['score' => $d['score'], 'feedback' => $d['feedback'] ?? null, 'marked_by' => auth()->id(), 'marked_at' => now(), 'updated_at' => now()]);

                    return back()->with('status', 'Feedback saved.');
                default: // complete
                    $me = $this->learner();
                    abort_unless($me && $role === 'learner', 403);
                    $lesson = DB::table('course_lessons')->where(['course_id' => $c->id, 'id' => $r->integer('lesson')])->first();
                    abort_unless($lesson, 404);
                    DB::table('lesson_progress')->updateOrInsert(['person_id' => $me->id, 'lesson_id' => $lesson->id], ['completed_at' => now(), 'opened_at' => DB::raw('coalesce(opened_at, now())')]);

                    return redirect("/elearning/course/$c->id")->with('status', 'Lesson completed.');
            }
        });
    }

    private function move($c, string $to, ?string $comment)
    {
        DB::table('courses')->where('id', $c->id)->update(['state' => $to, 'updated_at' => now()]);
        Ops::step('course', $c->id, $c->state, $to, $comment);

        return back()->with('status', "Course $to.");
    }

    /** Class progress: completed lessons per learner, assignment submissions and marks. */
    public function progress(Request $r, int $id)
    {
        [$course, $role] = $this->course($id);
        abort_if($role === 'learner', 403);
        $class = Ops::classAllowed('elearning.author', $r->integer('class'));
        $lessons = DB::table('course_lessons')->where('course_id', $id)->pluck('id');
        $rows = Ops::roster($class->id)->map(fn ($p) => [$p->identifier, $p->surname.', '.$p->first_name,
            DB::table('lesson_progress')->where('person_id', $p->id)->whereIn('lesson_id', $lessons)->whereNotNull('completed_at')->count().' of '.$lessons->count(),
            DB::table('submissions as s')->join('course_assignments as a', 'a.id', 's.assignment_id')->where(['a.course_id' => $id, 's.person_id' => $p->id])->count()]);

        return Ops::export($r->query('export', 'pdf') === 'xlsx' ? 'xlsx' : 'pdf', 'Course progress', ['Registry ID', 'Name', 'Lessons completed', 'Assignments submitted'], $rows, 'course-progress-'.$id, ['Course' => $course->title, 'Class' => $class->name]);
    }
}
