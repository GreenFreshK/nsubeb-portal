<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Class subjects (owner decisions of 18 December 2026), modelled on the KEMIS assign-subject screens.
 *
 * Subjects belong to a school's class level (Primary 1, set up by HQ in /standards/levels) and never to a session:
 * table level_subjects (unit_id, level, subject, active). Every arm of that level (Primary 1A, 1B) in every session
 * inherits them, so a school assigns them once. Teachers stay per arm and session (table teaching, slot
 * "class-subject"); a new arm takes over the teachers of the same arm in the previous session (inheritTeachers).
 *
 * Who may do what:
 *  - school users with academic.manage at their own school assign subjects (with a teacher per row, or "No teacher
 *    yet"), activate, deactivate, delete and set each arm's teachers;
 *  - HQ and LGEA offices (academic.manage held at an office unit) add subjects, without teachers, to class levels
 *    of the schools in their area. Other changes for a school are made by impersonating a school user in act mode.
 */
class ClassSubjects
{
    public function __construct(private Education $e) {}

    // ---- Shared look-ups ------------------------------------------------------------------------------------

    /** The school users may manage directly: their own assignment is at the school and holds academic.manage. */
    public static function canManage(int $unit): bool
    {
        return DB::table('assignments')->where(['user_id' => auth()->id(), 'unit_id' => $unit])->whereNull('revoked_at')->exists()
            && app(Registry::class)->units(auth()->user(), 'academic.manage')->where('units.id', $unit)->exists();
    }

    /** Schools the user may see. */
    private static function schools()
    {
        return app(Registry::class)->units(auth()->user(), 'school.view')->where('units.kind', 'school')->where('units.active', 1)
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->select('units.id', 'units.name', 'units.code', 'l.name as lgea')->get();
    }

    /**
     * Schools the user may assign to as an office (HQ or LGEA): academic.manage over schools, held through an
     * assignment at an office unit, not at a school. Office assignments carry no teachers; the school adds them.
     */
    public static function officeSchools()
    {
        $atOffice = DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->where('a.user_id', auth()->id())->whereNull('a.revoked_at')->where('u.kind', '!=', 'school')->exists();
        if (! $atOffice) {
            return collect();
        }

        return app(Registry::class)->units(auth()->user(), 'academic.manage')->where('units.kind', 'school')->where('units.active', 1)
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->select('units.id', 'units.name', 'l.id as lgea_id', 'l.name as lgea')->get();
    }

    /** Active staff posted at the school now, for the teacher choice. */
    public static function teachers(int $unit)
    {
        return DB::table('people as p')->join('postings as s', 's.person_id', 'p.id')->where(['s.unit_id' => $unit, 's.current' => 1, 'p.kind' => 'staff'])->whereNull('p.archived_at')
            ->orderBy('p.surname')->orderBy('p.first_name')->select('p.id', 'p.first_name', 'p.surname', 'p.identifier')->distinct()->get();
    }

    /** Subject ids of the published curriculum for a class level: core and provisional items, plus optional ones if asked. */
    public static function curriculum(string $level, bool $optional = false): array
    {
        $def = Standards::published('curriculum')->first();
        $items = $def ? (json_decode($def->body, true)['levels'][$level]['items'] ?? []) : [];
        $codes = array_column(array_filter($items, fn ($i) => in_array($i['status'], $optional ? ['core', 'provisional', 'optional'] : ['core', 'provisional'], true)), 'code');

        return DB::table('catalog')->where(['type' => 'subject', 'active' => 1])->whereIn('code', $codes)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Subject ids a class (arm) inherits from its level: active ones, or the deactivated ones. */
    public static function ofClass(int $class, bool $active = true): array
    {
        $c = DB::table('class_groups')->find($class);

        return $c ? DB::table('level_subjects')->where(['unit_id' => $c->unit_id, 'level' => $c->level, 'active' => $active ? 1 : 0])->pluck('subject')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** What already uses a subject in any arm of a school's level: scores, CBT tests, lesson notes or diary entries. */
    public static function usage(int $unit, int $level, int $subject): array
    {
        $classes = DB::table('class_groups')->where(['unit_id' => $unit, 'level' => $level])->pluck('id');
        $why = [];
        $scores = DB::table('scores as s')->join('result_sheets as r', 'r.id', 's.sheet_id')->whereIn('r.class_id', $classes)->where('s.subject', $subject)->count();
        $scores && $why[] = "$scores score(s)";
        ($n = DB::table('cbt_tests')->where('subject', $subject)->whereIn('id', DB::table('cbt_targets')->whereIn('class_id', $classes)->select('test_id'))->count()) && $why[] = "$n CBT test(s)";
        foreach (['lesson_notes' => 'lesson note(s)', 'diary_entries' => 'diary entr(ies)'] as $table => $label) {
            ($n = DB::table($table)->whereIn('class_id', $classes)->where('subject', $subject)->count()) && $why[] = "$n $label";
        }

        return $why;
    }

    /** Adds subjects to school levels, keeping what exists (a deactivated subject stays deactivated). Returns how many were new. */
    public static function apply(iterable $pairs, array $subjects): int
    {
        $added = 0;
        foreach ($pairs as [$unit, $level]) {
            foreach ($subjects as $subject) {
                $added += DB::table('level_subjects')->insertOrIgnore(['unit_id' => $unit, 'level' => $level, 'subject' => $subject, 'active' => 1, 'assigned_by' => auth()->id(), 'assigned_at' => now()]);
            }
        }

        return $added;
    }

    /**
     * A new arm takes over the teachers of the same arm (same school, level and name) in the latest earlier
     * session, for teachers still posted at the school. Called when a class is created.
     */
    public static function inheritTeachers(int $class): int
    {
        $c = DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->where('c.id', $class)->select('c.*', 's.starts')->first();
        if (! $c) {
            return 0;
        }
        $previous = DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->where(['c.unit_id' => $c->unit_id, 'c.level' => $c->level, 'c.name' => $c->name])
            ->where('c.id', '!=', $c->id)->when($c->starts, fn ($q, $d) => $q->where('s.starts', '<', $d))->orderByDesc('s.starts')->value('c.id');
        if (! $previous) {
            return 0;
        }
        $posted = self::teachers((int) $c->unit_id)->pluck('id')->flip();
        $copied = 0;
        foreach (DB::table('teaching')->where('class_id', $previous)->whereNotNull('subject')->whereNull('ended')->get() as $t) {
            if (isset($posted[$t->person_id]) && ! DB::table('teaching')->where('slot', "$c->id-$t->subject")->exists()) {
                DB::table('teaching')->insert(['class_id' => $c->id, 'subject' => $t->subject, 'person_id' => $t->person_id, 'slot' => "$c->id-$t->subject"]);
                $copied++;
            }
        }

        return $copied;
    }

    /** Subjects of a school level with classification. */
    public static function levelRows(int $unit, int $level)
    {
        return DB::table('level_subjects as ls')->join('catalog as s', 's.id', 'ls.subject')->leftJoin('catalog as k', 'k.id', 's.parent_id')
            ->where(['ls.unit_id' => $unit, 'ls.level' => $level])->orderBy('k.position')->orderBy('s.position')->orderBy('s.name')
            ->select('ls.subject', 'ls.active', 's.name', 's.short_name', 'k.name as category')->get();
    }

    /** An arm's inherited subjects with its current teacher for each. */
    public static function armRows(object $c)
    {
        return DB::table('level_subjects as ls')->join('catalog as s', 's.id', 'ls.subject')->leftJoin('catalog as k', 'k.id', 's.parent_id')
            ->leftJoin('teaching as t', fn ($j) => $j->on('t.subject', 'ls.subject')->where('t.class_id', $c->id)->whereNull('t.ended'))
            ->leftJoin('people as p', 'p.id', 't.person_id')->where(['ls.unit_id' => $c->unit_id, 'ls.level' => $c->level, 'ls.active' => 1])
            ->orderBy('k.position')->orderBy('s.position')->orderBy('s.name')
            ->select('ls.subject', 's.name', 'k.name as category', 'p.id as teacher_id', DB::raw("trim(concat(coalesce(p.first_name,''),' ',coalesce(p.surname,''))) as teacher"))->get();
    }

    /** Arms of a school level in the current session. */
    private static function arms(int $unit, int $level, ?object $session)
    {
        return $session ? DB::table('class_groups')->where(['unit_id' => $unit, 'level' => $level, 'session' => $session->id])->orderBy('name')->get() : collect();
    }

    private static function subjectChoices()
    {
        return DB::table('catalog as s')->leftJoin('catalog as k', 'k.id', 's.parent_id')->where(['s.type' => 'subject', 's.active' => 1])->orderBy('k.position')->orderBy('s.position')
            ->select('s.id', 's.name', 'k.name as category')->get();
    }

    private function school(Request $r): ?object
    {
        $schools = self::schools();
        // A named school must be one the user may see; it never falls back to another school.
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 404);
        $id = $r->integer('school') ?: (int) (DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->where(['a.user_id' => auth()->id(), 'u.kind' => 'school'])->whereNull('a.revoked_at')->value('u.id') ?? 0);

        return $schools->firstWhere('id', $id) ?? ($schools->count() === 1 ? $schools->first() : null);
    }

    private function classOf(int $class): object
    {
        $c = DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->leftJoin('catalog as s', 's.id', 'c.session')->where('c.id', $class)
            ->select('c.*', 'l.name as level_name', 'l.code as level_code', 's.name as session_name')->first();
        abort_unless($c && self::schools()->contains('id', $c->unit_id), 404);

        return $c;
    }

    private function levelOf(object $school, int $level): object
    {
        $l = Standards::classLevels($school->id)->firstWhere('id', $level);
        abort_unless($l, 404);

        return $l;
    }

    /** Level writes are not tied to a session; they follow the calendar lock of the current session when there is one. */
    private static function guardLevels(): void
    {
        if ($s = AcademicCalendar::current('session')) {
            AcademicCalendar::assertWritable((int) $s->id, 'class_subjects');
        }
    }

    // ---- Pages ----------------------------------------------------------------------------------------------

    public function index(Request $r)
    {
        abort_unless(self::schools()->isNotEmpty(), 403);
        $school = $this->school($r);
        $session = AcademicCalendar::current('session');
        $levels = collect();
        $school && self::canManage($school->id) && ClassArms::prepare($school->id);
        if ($school) {
            $subjects = DB::table('level_subjects as ls')->join('catalog as s', 's.id', 'ls.subject')->where('ls.unit_id', $school->id)
                ->orderBy('s.position')->orderBy('s.name')->get(['ls.level', 'ls.active', 's.name'])->groupBy('level');
            $arms = $session ? DB::table('class_groups')->where(['unit_id' => $school->id, 'session' => $session->id])->orderBy('name')->get()->groupBy('level') : collect();
            $taught = DB::table('teaching as t')->join('class_groups as c', 'c.id', 't.class_id')
                ->join('level_subjects as ls', fn ($j) => $j->on('ls.unit_id', 'c.unit_id')->on('ls.level', 'c.level')->on('ls.subject', 't.subject')->where('ls.active', 1))
                ->where('c.unit_id', $school->id)->where('c.session', $session->id ?? 0)->whereNull('t.ended')->groupBy('t.class_id')->selectRaw('t.class_id, count(*) n')->pluck('n', 'class_id');
            $levels = Standards::classLevels($school->id)->map(function ($l) use ($subjects, $arms, $taught) {
                $list = $subjects[$l->id] ?? collect();
                $active = $list->where('active', 1);

                return (object) ['id' => $l->id, 'name' => $l->name, 'education' => $l->education_name, 'active' => $active->count(), 'inactive' => $list->where('active', 0)->count(),
                    'names' => $active->pluck('name')->all(),
                    'arms' => ($arms[$l->id] ?? collect())->map(fn ($a) => (object) ['id' => $a->id, 'name' => $a->name, 'taught' => (int) ($taught[$a->id] ?? 0)])->all()];
            });
        }

        return view('class-subjects.index', ['school' => $school, 'schools' => self::schools(), 'session' => $session, 'levels' => $levels,
            'manage' => $school && self::canManage($school->id), 'office' => self::officeSchools()->isNotEmpty(), 'title' => 'Class subjects']);
    }

    public function level(Request $r, int $level)
    {
        $school = $this->school($r);
        abort_unless($school, 404);
        $l = $this->levelOf($school, $level);
        $rows = self::levelRows($school->id, $level);
        $session = AcademicCalendar::current('session');

        return view('class-subjects.level', ['school' => $school, 'level' => $l, 'rows' => $rows, 'session' => $session, 'manage' => self::canManage($school->id),
            'usage' => $rows->mapWithKeys(fn ($s) => [$s->subject => self::usage($school->id, $level, (int) $s->subject)]),
            'arms' => self::arms($school->id, $level, $session)->map(fn ($a) => (object) ['id' => $a->id, 'name' => $a->name, 'rows' => self::armRows($a)]),
            'title' => $l->name.' subjects']);
    }

    /** /class-subjects/{class}: the arm's level page. */
    public function show(int $class)
    {
        $c = $this->classOf($class);

        return redirect("/class-subjects/level/$c->level?school=$c->unit_id");
    }

    /** One arm's teachers: a row per inherited subject. */
    public function assign(int $class)
    {
        $c = $this->classOf($class);
        abort_unless(self::canManage($c->unit_id), 403);

        return view('class-subjects.assign', ['c' => $c, 'rows' => self::armRows($c), 'teachers' => self::teachers($c->unit_id), 'title' => 'Teachers: '.$c->name]);
    }

    /** The KEMIS-style form: subject rows, then the class levels they apply to. */
    public function bulk(Request $r)
    {
        $session = AcademicCalendar::current('session');
        $base = ['session' => $session, 'subjects' => self::subjectChoices(), 'title' => 'Assign subjects to classes', 'picked' => array_map('intval', (array) $r->input('level', []))];
        $school = $this->school($r);
        if ($school && self::canManage($school->id)) {
            return view('class-subjects.bulk', $base + ['mode' => 'school', 'school' => $school, 'levels' => Standards::classLevels($school->id), 'teachers' => self::teachers($school->id)]);
        }
        $offices = self::officeSchools();
        abort_if($offices->isEmpty(), 403);
        $levels = DB::table('catalog as l')->leftJoin('catalog as e', 'e.id', 'l.parent_id')->where(['l.type' => 'level', 'l.active' => 1])->orderBy('e.position')->orderBy('l.position')
            ->select('l.id', 'l.code', 'l.name', 'e.name as education_name')->get();

        return view('class-subjects.bulk', $base + ['mode' => 'office', 'offices' => $offices, 'levels' => $levels]);
    }

    // ---- Saving ---------------------------------------------------------------------------------------------

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:bulk,activate,deactivate,delete,curriculum,teachers'])['action'];
        if ($action === 'bulk') {
            return $this->saveBulk($r);
        }
        if ($action === 'teachers') {
            $c = $this->classOf($r->integer('class_id'));
            abort_unless(self::canManage($c->unit_id), 403);
            AcademicCalendar::assertWritable((int) $c->session, 'class_subjects');

            return DB::transaction(fn () => redirect("/class-subjects/level/$c->level?school=$c->unit_id")->with('status', $this->saveTeachers($r, $c)));
        }
        $school = $this->school($r);
        abort_unless($school && self::canManage($school->id), 403);
        $l = $this->levelOf($school, $r->integer('level'));
        self::guardLevels();

        return DB::transaction(function () use ($r, $school, $l, $action) {
            $message = $action === 'curriculum' ? $this->fromCurriculum($r, $school, $l) : $this->status($r, $school, $l, $action);

            return redirect("/class-subjects/level/$l->id?school=$school->id")->with('status', $message);
        });
    }

    /**
     * Subject and teacher rows as a school enters them. A teacher is required in every row; "later" is the way out
     * when no teacher is available yet (an existing teacher is then kept).
     */
    private function schoolRows(Request $r, int $unit, bool $withSubjects = true): array
    {
        $rules = ['subject' => 'required|array|min:1|max:40', 'subject.*' => 'required|integer|distinct|exists:catalog,id,type,subject,active,1', 'teacher' => 'required|array', 'teacher.*' => 'required'];
        $msg = 'Choose a teacher in every row, or "No teacher yet" if none is available.';
        $d = $r->validate($rules, ['subject.*.distinct' => 'Each subject can be chosen once.', 'subject.*.required' => 'Choose a subject in every row, or remove the empty row.', 'teacher.*.required' => $msg, 'teacher.required' => $msg]);
        $this->e->check(count($d['teacher']) === count($d['subject']), $msg);
        $posted = self::teachers($unit)->pluck('id')->flip();
        $rows = [];
        foreach (array_values($d['subject']) as $i => $subject) {
            $t = (string) array_values($d['teacher'])[$i];
            $this->e->check($t === 'later' || (ctype_digit($t) && isset($posted[(int) $t])), 'Choose a teacher posted at this school.');
            $rows[(int) $subject] = $t === 'later' ? null : (int) $t;
        }

        return $rows;
    }

    /** Sets one arm's teacher for one subject; the old teaching row is ended and kept. Returns whether it changed. */
    private static function setTeacher(object $c, int $subject, ?int $teacher): bool
    {
        if ($teacher === null) {
            return false;
        }
        $current = DB::table('teaching')->where(['class_id' => $c->id, 'subject' => $subject])->whereNull('ended')->first();
        if ((int) ($current->person_id ?? 0) === $teacher) {
            return false;
        }
        if ($current) {
            DB::table('teaching')->where('id', $current->id)->update(['ended' => today()->toDateString(), 'slot' => null]);
        }
        DB::table('teaching')->insert(['class_id' => $c->id, 'subject' => $subject, 'person_id' => $teacher, 'slot' => "$c->id-$subject"]);

        return true;
    }

    private function saveTeachers(Request $r, object $c): string
    {
        $rows = $this->schoolRows($r, (int) $c->unit_id);
        $inherited = array_flip(self::ofClass($c->id));
        $changed = 0;
        foreach ($rows as $subject => $teacher) {
            $this->e->check(isset($inherited[$subject]), "Only subjects of $c->level_name can be given a teacher here.");
            $changed += (int) self::setTeacher($c, $subject, $teacher);
        }
        Registry::audit('class_subjects.teachers', ['class' => $c->id, 'rows' => $rows]);

        return "$c->name: $changed teacher assignment(s) changed.";
    }

    private function saveBulk(Request $r)
    {
        $session = AcademicCalendar::current('session');
        self::guardLevels();
        $school = $this->school($r);

        return DB::transaction(function () use ($r, $session, $school) {
            if ($school && self::canManage($school->id)) {
                $d = $r->validate(['levels' => 'required|array|min:1', 'levels.*' => 'integer'], ['levels.required' => 'Tick at least one class.']);
                $allowed = Standards::classLevels($school->id)->pluck('id')->map(fn ($id) => (int) $id);
                $levels = array_values(array_unique(array_map('intval', $d['levels'])));
                $this->e->check(! array_diff($levels, $allowed->all()), 'Choose classes this school offers.');
                $rows = $this->schoolRows($r, $school->id);
                $added = self::apply(array_map(fn ($l) => [$school->id, $l], $levels), array_keys($rows));
                // Re-activate what the school itself chooses again.
                DB::table('level_subjects')->where('unit_id', $school->id)->whereIn('level', $levels)->whereIn('subject', array_keys($rows))->update(['active' => 1]);
                $changed = 0;
                foreach ($levels as $level) {
                    foreach (self::arms($school->id, $level, $session) as $arm) {
                        foreach ($rows as $subject => $teacher) {
                            $changed += (int) self::setTeacher($arm, $subject, $teacher);
                        }
                    }
                }
                Registry::audit('class_subjects.bulk_assigned', ['school' => $school->id, 'levels' => $levels, 'rows' => $rows]);

                return redirect("/class-subjects?school=$school->id")->with('status', count($levels)." class(es): $added subject(s) added".($changed ? ", $changed teacher assignment(s) set" : '').'.');
            }
            $offices = self::officeSchools();
            abort_if($offices->isEmpty(), 403);
            $d = $r->validate(['subject' => 'required|array|min:1|max:40', 'subject.*' => 'required|integer|distinct|exists:catalog,id,type,subject,active,1',
                'levels' => 'required|array|min:1', 'levels.*' => 'integer|exists:catalog,id,type,level', 'lgea' => 'nullable|integer', 'target' => 'nullable|integer'],
                ['levels.required' => 'Tick at least one class.', 'subject.*.distinct' => 'Each subject can be chosen once.', 'subject.*.required' => 'Choose a subject in every row, or remove the empty row.']);
            $targets = $offices->when($d['lgea'] ?? null, fn ($c, $l) => $c->where('lgea_id', $l))->when($d['target'] ?? null, fn ($c, $s) => $c->where('id', $s));
            $this->e->check($targets->isNotEmpty(), 'Choose schools in your area (a school must be in the chosen LGEA).');
            $pairs = [];
            foreach ($targets as $t) {
                $offered = Standards::classLevels((int) $t->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
                foreach (array_intersect(array_map('intval', $d['levels']), $offered) as $level) {
                    $pairs[] = [(int) $t->id, $level];
                }
            }
            $this->e->check((bool) $pairs, 'None of the chosen schools offers those classes.');
            $added = self::apply($pairs, array_map('intval', $d['subject']));
            Registry::audit('class_subjects.bulk_assigned', ['office' => true, 'schools' => $targets->pluck('id'), 'levels' => $d['levels'], 'subjects' => $d['subject'], 'added' => $added]);
            $schools = count(array_unique(array_column($pairs, 0)));

            return redirect('/class-subjects'.(($d['target'] ?? null) ? '?school='.$d['target'] : ''))->with('status', "$added subject(s) added to ".count($pairs)." class(es) in $schools school(s). Schools add the teachers.");
        });
    }

    private function fromCurriculum(Request $r, object $school, object $l): string
    {
        $subjects = self::curriculum($l->code, $r->boolean('optional'));
        $this->e->check((bool) $subjects, "The published curriculum has no subjects for $l->name.");
        $added = self::apply([[$school->id, $l->id]], $subjects);
        Registry::audit('class_subjects.curriculum', ['school' => $school->id, 'level' => $l->id, 'subjects' => $subjects, 'added' => $added]);

        return "$added subject(s) added from the curriculum for $l->name".($added ? '.' : ' (all were already assigned).');
    }

    /** Activate, deactivate or delete one or many subjects of a school level. Delete is refused while scores or notes use it. */
    private function status(Request $r, object $school, object $l, string $action): string
    {
        $d = $r->validate(['subjects' => 'required|array|min:1', 'subjects.*' => 'integer'], ['subjects.required' => 'Tick at least one subject.']);
        $key = ['ls.unit_id' => $school->id, 'ls.level' => $l->id];
        $rows = DB::table('level_subjects as ls')->join('catalog as s', 's.id', 'ls.subject')->where($key)->whereIn('ls.subject', $d['subjects'])->get(['ls.subject', 's.name']);
        $this->e->check($rows->isNotEmpty(), 'Unknown subject.');
        $scope = DB::table('level_subjects')->where(['unit_id' => $school->id, 'level' => $l->id]);
        if ($action !== 'delete') {
            (clone $scope)->whereIn('subject', $rows->pluck('subject'))->update(['active' => $action === 'activate' ? 1 : 0]);
            Registry::audit("class_subjects.$action", ['school' => $school->id, 'level' => $l->id, 'subjects' => $rows->pluck('subject')]);

            return $rows->count().' subject(s) '.($action === 'activate' ? 'activated' : 'deactivated')." for $l->name.";
        }
        $deleted = $kept = [];
        $arms = DB::table('class_groups')->where(['unit_id' => $school->id, 'level' => $l->id])->pluck('id');
        foreach ($rows as $row) {
            if ($why = self::usage($school->id, $l->id, (int) $row->subject)) {
                $kept[] = "$row->name (".implode(', ', $why).')';

                continue;
            }
            DB::table('teaching')->whereIn('class_id', $arms)->where('subject', $row->subject)->whereNull('ended')->update(['ended' => today()->toDateString(), 'slot' => null]);
            (clone $scope)->where('subject', $row->subject)->delete();
            $deleted[] = $row->name;
        }
        $this->e->check((bool) $deleted, 'Nothing was deleted: '.implode('; ', $kept).' are in use. Deactivate them instead.');
        Registry::audit('class_subjects.deleted', ['school' => $school->id, 'level' => $l->id, 'deleted' => $deleted, 'kept' => $kept]);

        return count($deleted).' subject(s) deleted.'.($kept ? ' Kept because they are in use: '.implode('; ', $kept).'.' : '');
    }
}
