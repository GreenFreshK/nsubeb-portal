<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Learners' sign-in, /learners/logins (owner decision, 19 December 2026), after the KEMIS login PINs and cards.
 *
 * Every learner gets an account when registered: the user ID (App\LearnerNumber) never changes, the password is made by
 * the portal. As in KEMIS the password is also kept encrypted, so the school can print it on a login card. Whoever may
 * admit learners at a school sees and prints them. Headquarters changes passwords and decides whether LGEA offices and
 * schools may too (policy learner_password_schools). Learners cannot change their own. An old password stops working at
 * once, also where the learner is still signed in (App\Http\Protect).
 */
class LearnerLogin
{
    // Easy to read on paper: no l, i, o, 0 or 1.
    const LETTERS = 'abcdefghjkmnpqrstuvwxyz';

    const DIGITS = '23456789';

    const CARDS = 500;

    public function __construct(private Education $e) {}

    // ---- Accounts ---------------------------------------------------------------------------------------------

    /** As many letters as digits, mixed: three of each for a learner, four for staff. */
    public static function password(int $each = 3): string
    {
        $p = '';
        foreach (array_merge(array_fill(0, $each, self::LETTERS), array_fill(0, $each, self::DIGITS)) as $set) {
            $p .= $set[random_int(0, strlen($set) - 1)];
        }
        for ($i = 2 * $each - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$p[$i], $p[$j]] = [$p[$j], $p[$i]];
        }

        return $p;
    }

    /** A lighter hash, so a whole class is admitted in seconds. It is made stronger when the learner first signs in. */
    public static function hash(string $password): string
    {
        return Hash::make($password, ['rounds' => min(8, (int) config('hashing.bcrypt.rounds', 12))]);
    }

    /** Gives a learner an account with a user ID and password, or completes the account already linked. */
    public static function open(int $person, int $unit, bool $active = true): void
    {
        $p = DB::table('people')->where(['id' => $person, 'kind' => 'learner'])->first();
        $password = self::password();
        $row = ['username' => $p->identifier, 'password' => self::hash($password), 'active' => $active, 'updated_at' => now()];
        if ($p->user_id) {
            DB::table('users')->where('id', $p->user_id)->update($row);
        } else {
            $id = DB::table('users')->insertGetId($row + ['name' => mb_substr(trim("$p->first_name $p->surname"), 0, 120), 'created_at' => now()]);
            DB::table('people')->where('id', $person)->update(['user_id' => $id]);
        }
        DB::table('learner_logins')->updateOrInsert(['person_id' => $person], ['secret' => Crypt::encryptString($password), 'officer' => auth()->id(), 'changed_at' => now()]);
        self::belong($p->user_id ?? $id, $unit);
    }

    /** The learner role at the learner's school, and at no other. */
    public static function belong(int $user, int $unit): void
    {
        if ($role = DB::table('roles')->where('code', 'learner')->value('id')) {
            DB::table('assignments')->where(['user_id' => $user, 'role_id' => $role])->where('unit_id', '!=', $unit)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('assignments')->updateOrInsert(['user_id' => $user, 'role_id' => $role, 'unit_id' => $unit], ['revoked_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Learners at open schools who have no user ID yet get one, in the order they were registered. Returns how many. */
    public static function backfill(): int
    {
        $rows = DB::table('people as p')->join('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1))->join('units as u', 'u.id', 'e.unit_id')->leftJoin('users as a', 'a.id', 'p.user_id')
            ->where(['p.kind' => 'learner', 'u.kind' => 'school', 'u.active' => 1])->whereNull('p.archived_at')->whereNull('a.username')->orderBy('e.id')->get(['p.id', 'e.unit_id', 'e.starts', 'e.closed_on']);
        foreach ($rows as $r) {
            DB::table('people')->where('id', $r->id)->update(['identifier' => LearnerNumber::next((int) $r->unit_id, $r->starts)]);
            self::open((int) $r->id, (int) $r->unit_id, ! $r->closed_on);
        }
        $rows->isNotEmpty() && Registry::audit('learner_login.backfilled', ['count' => $rows->count()]);

        return $rows->count();
    }

    private static function change(object $learner, ?string $password = null): void
    {
        $password ??= self::password();
        DB::table('users')->where('id', $learner->user_id)->update(['password' => self::hash($password), 'remember_token' => null, 'updated_at' => now()]);
        DB::table('learner_logins')->where('person_id', $learner->id)->update(['secret' => Crypt::encryptString($password), 'version' => DB::raw('version + 1'), 'officer' => auth()->id(), 'changed_at' => now()]);
    }

    /** Sign-in is open while the learner is enrolled. */
    public static function allow(?int $user, bool $active): void
    {
        $user && DB::table('users')->where('id', $user)->update(['active' => $active, 'updated_at' => now()]);
    }

    /** Version of a learner's password, or null when the account is not a learner's. */
    public static function version(int $user): ?int
    {
        $v = DB::table('learner_logins as l')->join('people as p', 'p.id', 'l.person_id')->where('p.user_id', $user)->value('l.version');

        return $v === null ? null : (int) $v;
    }

    public static function reveal(?string $secret): string
    {
        try {
            return $secret ? Crypt::decryptString($secret) : '';
        } catch (\Throwable) {
            return ''; // the portal key was changed since; a new password must be made
        }
    }

    // ---- Who may ----------------------------------------------------------------------------------------------

    public static function canSee(int $unit): bool
    {
        return Ops::can('learner.enrol', $unit);
    }

    public static function canChange(int $unit): bool
    {
        return Ops::can('learner.password', $unit) || (self::canSee($unit) && Ops::policy($unit, 'learner_password_schools') === 1);
    }

    /** The headquarters in use. A retired one may still be on record. */
    public static function headquarters(): int
    {
        return (int) DB::table('units')->where(['kind' => 'hq', 'active' => 1])->orderBy('id')->value('id');
    }

    // ---- Pages ------------------------------------------------------------------------------------------------

    private function schools()
    {
        return $this->e->units('learner.enrol')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
    }

    private static function learners(int $unit)
    {
        return DB::table('people as p')->join('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1)->whereNull('e.closed_on'))->join('users as u', 'u.id', 'p.user_id')->join('learner_logins as l', 'l.person_id', 'p.id')
            ->leftJoin('placements as pl', fn ($j) => $j->on('pl.person_id', 'p.id')->where('pl.current', 1))->leftJoin('class_groups as c', 'c.id', 'pl.class_id')
            ->where('e.unit_id', $unit)->whereNull('p.archived_at')->orderBy('c.name')->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')
            ->select('p.id', 'p.first_name', 'p.middle_name', 'p.surname', 'p.user_id', 'u.username', 'u.active', 'l.secret', 'l.changed_at', 'c.id as class_id', 'c.name as class');
    }

    private static function filter($q, Request $r)
    {
        return $q->when($r->filled('class'), fn ($q) => $r->input('class') === 'none' ? $q->whereNull('c.id') : $q->where('c.id', $r->integer('class')))
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($b) => $b->where('p.first_name', 'like', '%'.$r->input('q').'%')->orWhere('p.surname', 'like', '%'.$r->input('q').'%')->orWhere('u.username', trim($r->input('q')))));
    }

    private function school(Request $r, $schools): ?object
    {
        abort_if($schools->isEmpty(), 403);
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 403);

        return $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
    }

    public function index(Request $r)
    {
        $r->validate(['class' => ['nullable', 'regex:/^(none|\d{1,18})$/D'], 'q' => 'nullable|string|max:80']);
        $schools = $this->schools();
        $school = $this->school($r, $schools);
        $rows = $classes = null;
        if ($school) {
            $classes = self::learners($school->id)->reorder()->groupBy('c.id', 'c.name')->orderBy('c.name')->select('c.id', 'c.name')->selectRaw('count(*) as n')->get();
            $rows = self::filter(self::learners($school->id), $r)->paginate(50)->withQueryString();
        }
        return view('learner-logins', ['schools' => $schools, 'school' => $school, 'classes' => $classes, 'rows' => $rows, 'change' => $school && self::canChange($school->id),
            'decide' => Ops::root('learner.password'), 'open' => Ops::policy(self::headquarters(), 'learner_password_schools') === 1, 'query' => $r->only('class', 'q')]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:policy,change,class', 'person' => 'required_if:action,change|integer', 'password' => ['nullable', 'string', 'regex:/^\S{6,30}$/D'], 'class' => 'required_if:action,class|integer', 'open' => 'boolean'],
            ['password.regex' => 'A password has 6 to 30 characters and no spaces.']);
        if ($d['action'] === 'policy') {
            abort_unless(Ops::root('learner.password'), 403);
            Ops::setPolicy(self::headquarters(), 'learner_password_schools', $r->boolean('open') ? 1 : 0, false, today()->toDateString());

            return back()->with('status', $r->boolean('open') ? 'LGEA offices and schools may now change learner passwords.' : 'Only headquarters may now change learner passwords.');
        }
        Impersonation::guard('credentials.change');
        if ($d['action'] === 'class') {
            $class = DB::table('class_groups')->find($d['class']);
            abort_unless($class && self::canChange((int) $class->unit_id), 403);
            $list = self::learners((int) $class->unit_id)->where('c.id', $class->id)->get();
            $this->e->check($list->isNotEmpty(), 'This class has no learners.');
            DB::transaction(fn () => $list->each(fn ($p) => self::change($p)));
            Registry::audit('learner_login.class_changed', ['class' => $class->id, 'unit' => $class->unit_id, 'count' => $list->count()]);

            return redirect("/learners/logins?school=$class->unit_id&class=$class->id")->with('status', "New passwords made for {$list->count()} ".Str::plural('learner', $list->count())." in $class->name. Print the login cards again.");
        }
        $unit = (int) DB::table('enrolments')->where(['person_id' => $d['person'], 'current' => 1])->value('unit_id');
        abort_unless($unit && self::canChange($unit), 403);
        $p = self::learners($unit)->where('p.id', $d['person'])->first();
        $this->e->check($p, 'This learner has no login.');
        DB::transaction(fn () => self::change($p, $d['password'] ?? null));
        Registry::audit('learner_login.changed', ['person' => $p->id, 'unit' => $unit]);

        return back()->with('status', "New password saved for $p->first_name $p->surname ($p->username). Choose Show to see it, or print the login card again.");
    }

    /** Login cards to print and cut: a class, the whole school, or one learner. */
    public function cards(Request $r)
    {
        $r->validate(['class' => ['nullable', 'regex:/^(none|\d{1,18})$/D'], 'person' => 'nullable|integer']);
        $school = $this->school($r, $this->schools());
        $this->e->check($school, 'Choose the school.');
        $list = self::filter(self::learners($school->id), $r)->where('u.active', 1)->when($r->filled('person'), fn ($q) => $q->where('p.id', $r->integer('person')))->limit(self::CARDS + 1)->get();
        $this->e->check($list->isNotEmpty(), 'There are no learners to print cards for.');
        $this->e->check($list->count() <= self::CARDS, 'Print at most '.self::CARDS.' cards at a time. Choose a class.');
        $list->each(fn ($p) => $p->password = self::reveal($p->secret) ?: 'Ask the office');
        Registry::audit('learner_login.cards_printed', ['unit' => $school->id, 'class' => $r->input('class'), 'count' => $list->count()]);
        $html = view('learner-login-cards', ['school' => $school, 'list' => $list, 'brand' => Branding::current(), 'address' => url('/login')])->render();

        return \App\Branding::stamp(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4'))->download('Login cards - '.($r->filled('class') && $list[0]->class ? $list[0]->class : $school->name).'.pdf');
    }
}
