<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Arms of a school's classes, /class-arms (owner decision, 19 December 2026).
 *
 * HQ decides which classes a school has (its school type). The school's EMIS officer, overseen by the head, registers
 * the arms of each class (Primary 1A, 1B). Arms belong to the school and its class level, never to a session; the class
 * of one session (class_groups) is made from them when it is needed. HQ and LGEA offices register arms for the schools in
 * their area too, because many schools only send them the list on paper. The audit record shows who did it.
 */
class ClassArms
{
    const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    const MOST = 30;

    public function __construct(private Education $e) {}

    // ---- Shared with admission and class subjects ---------------------------------------------------------------

    /** The user holds arms.manage at the school or at an office above it. */
    public static function canManage(int $unit): bool
    {
        return app(Registry::class)->units(auth()->user(), 'arms.manage')->where('units.id', $unit)->where('units.kind', 'school')->exists();
    }

    /** Registered arms of a school, in order, grouped by class level. */
    public static function of(int $unit)
    {
        return DB::table('school_arms')->where('unit_id', $unit)->orderBy('arm')->get()->groupBy('level');
    }

    /** Primary 1 + A = Primary 1A; Primary 1 + Gold = Primary 1 Gold. */
    public static function name(string $level, ?string $arm): string
    {
        return $level.($arm === null ? '' : (preg_match('/^[A-Z]$/D', $arm) ? '' : ' ').$arm);
    }

    /** The class of a level and arm (null when the class has no arms) in a session. Made when $create, otherwise its id may be null. */
    public static function group(int $unit, object $level, ?object $arm, int $session, bool $create = false): object
    {
        $key = ['unit_id' => $unit, 'session' => $session, 'level' => $level->id];
        $name = self::name($level->name, $arm?->arm);
        $found = DB::table('class_groups')->where($key)->when($arm, fn ($q) => $q->where('arm', $arm->id), fn ($q) => $q->whereNull('arm')->where('name', $name))->first();
        if ($found) {
            return $found;
        }
        $class = $key + ['name' => $name, 'arm' => $arm?->id];
        if (! $create) {
            return (object) ($class + ['id' => null]);
        }
        $id = (int) DB::table('class_groups')->insertGetId($class);
        ClassSubjects::inheritTeachers($id);
        Registry::audit('class.created', ['class' => $id, 'unit' => $unit, 'name' => $name]);

        return (object) ($class + ['id' => $id]);
    }

    /** Makes the arms' classes in the current session, so teachers can be assigned before anyone is admitted. */
    public static function prepare(int $unit): void
    {
        $session = AcademicCalendar::current('session');
        if (! $session || AcademicCalendar::status($session) === 'closed' || Impersonation::current()?->mode === 'view') {
            return;
        }
        $have = DB::table('class_groups')->where(['unit_id' => $unit, 'session' => $session->id])->whereNotNull('arm')->pluck('arm')->flip();
        $levels = Standards::classLevels($unit)->keyBy('id');
        $missing = self::of($unit)->flatten(1)->filter(fn ($a) => ! isset($have[$a->id]) && isset($levels[$a->level]));
        if ($missing->isNotEmpty()) {
            DB::transaction(function () use ($unit, $session, $levels, $missing) {
                DB::table('units')->where('id', $unit)->lockForUpdate()->first();
                $missing->each(fn ($a) => self::group($unit, $levels[$a->level], $a, (int) $session->id, true));
            });
        }
    }

    /** Registers the arm of a class made another way (the class action of the school profile). */
    public static function adopt(int $class): void
    {
        $c = DB::table('class_groups as c')->join('catalog as l', 'l.id', 'c.level')->where('c.id', $class)->select('c.*', 'l.name as level_name')->first();
        $arm = trim(stripos($c->name, $c->level_name) === 0 ? substr($c->name, strlen($c->level_name)) : $c->name);
        if ($arm !== '') {
            $key = ['unit_id' => $c->unit_id, 'level' => $c->level, 'arm' => $arm];
            DB::table('school_arms')->insertOrIgnore($key + ['officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('class_groups')->where('id', $class)->update(['arm' => DB::table('school_arms')->where($key)->value('id')]);
        }
    }

    // ---- Page -------------------------------------------------------------------------------------------------

    private static function schools()
    {
        return app(Registry::class)->units(auth()->user(), 'school.view')->where('units.kind', 'school')->where('units.active', 1)
            ->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
    }

    public function index(Request $r)
    {
        $schools = self::schools();
        // Head teachers hold arms.manage at their school without school.view.
        $own = app(Registry::class)->units(auth()->user(), 'arms.manage')->where('units.kind', 'school')->where('units.active', 1)->leftJoin('units as l', 'l.id', 'units.parent_id')->get(['units.id', 'units.name', 'l.name as lgea']);
        $schools = $schools->concat($own)->unique('id')->values();
        abort_if($schools->isEmpty(), 403);
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 404);
        $school = $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
        $manage = $school && self::canManage($school->id);
        $manage && self::prepare($school->id);
        $session = AcademicCalendar::current('session');
        $levels = collect();
        if ($school) {
            $count = DB::table('placements as p')->join('class_groups as c', 'c.id', 'p.class_id')->where(['c.unit_id' => $school->id, 'c.session' => $session->id ?? 0, 'p.current' => 1])
                ->groupBy('c.level', 'c.arm')->selectRaw('c.level, c.arm, count(*) as n')->get();
            $arms = self::of($school->id);
            $levels = Standards::classLevels($school->id)->map(fn ($l) => (object) ['id' => (int) $l->id, 'name' => $l->name, 'education' => $l->education_name, 'learners' => (int) $count->where('level', $l->id)->sum('n'),
                'arms' => ($arms[$l->id] ?? collect())->map(fn ($a) => (object) ['id' => (int) $a->id, 'arm' => $a->arm, 'name' => self::name($l->name, $a->arm), 'learners' => (int) $count->where('arm', $a->id)->sum('n')])]);
        }
        return view('class-arms', ['school' => $school, 'schools' => $schools, 'session' => $session, 'levels' => $levels, 'manage' => $manage]);
    }

    // ---- Saving -----------------------------------------------------------------------------------------------

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:add,rename,delete', 'school' => 'required|integer', 'arm_id' => 'required_unless:action,add|integer']);
        $unit = (int) $d['school'];
        abort_unless(self::canManage($unit), 403);
        $message = DB::transaction(function () use ($r, $d, $unit) {
            // The same lock as an admission, so an arm cannot go while learners are being admitted into it.
            DB::table('units')->where('id', $unit)->lockForUpdate()->first();
            if ($d['action'] === 'add') {
                return $this->add($r, $unit);
            }
            $arm = DB::table('school_arms as a')->join('catalog as l', 'l.id', 'a.level')->where(['a.unit_id' => $unit, 'a.id' => $d['arm_id']])->select('a.*', 'l.name as level_name')->first();
            abort_unless($arm, 404);

            return $d['action'] === 'rename' ? $this->rename($r, $arm) : $this->delete($arm);
        });

        return redirect("/class-arms?school=$unit")->with('status', $message);
    }

    /** A letter as a capital, a name Like This. */
    private function tidy(string $arm): string
    {
        $arm = trim(preg_replace('/\s+/', ' ', $arm));
        $this->e->check(preg_match('/^[A-Za-z0-9][A-Za-z0-9 ]{0,19}$/D', $arm), 'An arm is a letter or a short name, for example A or Gold.');

        return strlen($arm) === 1 ? strtoupper($arm) : ucwords(strtolower($arm));
    }

    /** Classes of this arm, or of the class without arms, in sessions that are not closed. Closed sessions never change. */
    private static function live(array $where)
    {
        return DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->where($where)->where(fn ($q) => $q->whereNull('s.status')->orWhere('s.status', '!=', 'closed'))->select('c.*');
    }

    private function add(Request $r, int $unit): string
    {
        $d = $r->validate(['levels' => 'required|array|min:1', 'levels.*' => 'integer', 'arms' => 'array', 'arms.*' => 'string|max:20', 'other' => 'nullable|string|max:300'], ['levels.required' => 'Tick at least one class.']);
        $offered = Standards::classLevels($unit)->keyBy('id');
        $arms = collect($d['arms'] ?? [])->concat(preg_split('/[,;\n]+/', $d['other'] ?? ''))->filter(fn ($a) => trim((string) $a) !== '')->map(fn ($a) => $this->tidy($a))->unique()->values();
        $this->e->check($arms->isNotEmpty(), 'Tick the arms, or write their names.');
        $added = [];
        $moved = '';
        foreach (array_unique(array_map('intval', $d['levels'])) as $id) {
            $level = $offered[$id] ?? null;
            $this->e->check($level, 'Choose classes this school offers.');
            $have = DB::table('school_arms')->where(['unit_id' => $unit, 'level' => $id])->pluck('arm')->map(fn ($a) => strtolower($a))->all();
            $new = $arms->reject(fn ($a) => in_array(strtolower($a), $have, true))->values();
            $this->e->check(count($have) + $new->count() <= self::MOST, "$level->name can have at most ".self::MOST.' arms.');
            foreach ($new as $i => $arm) {
                $row = DB::table('school_arms')->insertGetId(['unit_id' => $unit, 'level' => $id, 'arm' => $arm, 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                $added[] = $name = self::name($level->name, $arm);
                if ($have || $i) {
                    continue;
                }
                // First arm of a class that had none: the class as it was becomes this arm, with its learners.
                foreach (self::live(['c.unit_id' => $unit, 'c.level' => $id, 'c.name' => $level->name])->whereNull('c.arm')->get() as $c) {
                    if (! DB::table('class_groups')->where(['unit_id' => $unit, 'session' => $c->session, 'name' => $name])->exists()) {
                        DB::table('class_groups')->where('id', $c->id)->update(['name' => $name, 'arm' => $row]);
                        $n = DB::table('placements')->where(['class_id' => $c->id, 'current' => 1])->count();
                        $n && $moved .= " Moved: $n ".Str::plural('learner', $n)." from $level->name, now in $name.";
                    }
                }
            }
        }
        self::prepare($unit);
        $added && Registry::audit('class_arms.added', ['unit' => $unit, 'arms' => $added]);

        return ($added ? count($added).' '.Str::plural('arm', count($added)).' added: '.implode(', ', array_slice($added, 0, 8)).(count($added) > 8 ? ' and more' : '').'.' : 'Those arms are already there.').$moved;
    }

    private function rename(Request $r, object $arm): string
    {
        $new = $this->tidy($r->validate(['name' => 'required|string|max:20'])['name']);
        $this->e->check(! DB::table('school_arms')->where(['unit_id' => $arm->unit_id, 'level' => $arm->level, 'arm' => $new])->where('id', '!=', $arm->id)->exists(), "$arm->level_name already has an arm $new.");
        $name = self::name($arm->level_name, $new);
        foreach (self::live(['c.arm' => $arm->id])->get() as $c) {
            $this->e->check(! DB::table('class_groups')->where(['unit_id' => $arm->unit_id, 'session' => $c->session, 'name' => $name])->where('id', '!=', $c->id)->exists(), "There is already a class called $name.");
            DB::table('class_groups')->where('id', $c->id)->update(['name' => $name]);
        }
        DB::table('school_arms')->where('id', $arm->id)->update(['arm' => $new, 'updated_at' => now()]);
        $old = self::name($arm->level_name, $arm->arm);
        Registry::audit('class_arms.renamed', ['unit' => $arm->unit_id, 'arm' => $arm->id, 'from' => $old, 'to' => $name]);

        return "$old is now $name.";
    }

    private function delete(object $arm): string
    {
        $name = self::name($arm->level_name, $arm->arm);
        foreach (self::live(['c.arm' => $arm->id])->get() as $c) {
            $n = DB::table('placements')->where(['class_id' => $c->id, 'current' => 1])->count();
            $this->e->check(! $n, "$name has $n ".Str::plural('learner', $n).', so it cannot be deleted. Move them to another arm first.');
            DB::table('teaching')->where('class_id', $c->id)->delete();
            $this->e->check(! Standards::usage('class_groups', $c), "$name already has school records (past learners, registers or results), so it cannot be deleted. You can rename it.");
            DB::table('class_groups')->where('id', $c->id)->delete();
        }
        DB::table('school_arms')->where('id', $arm->id)->delete();
        Registry::audit('class_arms.deleted', ['unit' => $arm->unit_id, 'name' => $name]);

        return "$name deleted.";
    }
}
