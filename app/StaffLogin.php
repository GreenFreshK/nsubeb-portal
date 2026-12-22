<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff sign-in, /staff/logins (owner request, 20 December 2026), as for learners (App\LearnerLogin): a user ID that never
 * changes and a password the portal makes, kept encrypted so the school can print a login card. Two differences: staff
 * may choose their own password, which is then no longer shown to anybody, and an account with more rights than a
 * teacher (a head, an officer) is never shown or changed by a school, only changed by headquarters.
 */
class StaffLogin
{
    const TEACHER = 'teacher';

    const OTHER = 'staff-member';

    public function __construct(private Education $e) {}

    // ---- Accounts ---------------------------------------------------------------------------------------------

    /** Gives a member of staff an account. One already linked keeps its password and only gets the user ID as well. */
    public static function open(int $person, int $unit): void
    {
        $p = DB::table('people')->where(['id' => $person, 'kind' => 'staff'])->first();
        if ($p->user_id) {
            DB::table('users')->where('id', $p->user_id)->whereNull('username')->update(['username' => $p->identifier, 'updated_at' => now()]);
        } else {
            $password = LearnerLogin::password(4);
            $p->user_id = DB::table('users')->insertGetId(['name' => mb_substr(trim("$p->first_name $p->surname"), 0, 120), 'username' => $p->identifier, 'password' => LearnerLogin::hash($password), 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('people')->where('id', $person)->update(['user_id' => $p->user_id]);
            DB::table('staff_logins')->updateOrInsert(['person_id' => $person], ['secret' => Crypt::encryptString($password), 'officer' => auth()->id(), 'changed_at' => now()]);
        }
        self::belong($person, $unit);
        StaffRecord::measure($person);
    }

    /** The teacher or staff role at the person's school and at no other. Other roles are given under Manage access. */
    public static function belong(int $person, int $unit): void
    {
        $p = DB::table('people as p')->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->join('catalog as w', 'w.id', 'a.work')->where('p.id', $person)->first(['p.user_id', 'w.eligible']);
        if (! $p?->user_id) {
            return;
        }
        $roles = DB::table('roles')->whereIn('code', [self::TEACHER, self::OTHER])->pluck('id', 'code');
        $role = $roles[$p->eligible ? self::TEACHER : self::OTHER] ?? null;
        DB::table('assignments')->where('user_id', $p->user_id)->whereIn('role_id', $roles)->whereNull('revoked_at')->where(fn ($q) => $q->where('unit_id', '!=', $unit)->orWhere('role_id', '!=', $role))->update(['revoked_at' => now()]);
        $has = DB::table('assignments')->where(['user_id' => $p->user_id, 'unit_id' => $unit])->whereNull('revoked_at')->exists();
        if ($role && ! $has) {
            DB::table('assignments')->updateOrInsert(['user_id' => $p->user_id, 'role_id' => $role, 'unit_id' => $unit], ['revoked_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Staff now posted at a unit (or at any open unit) who cannot sign in with a user ID yet. */
    private static function without(?int $unit = null)
    {
        return DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('units as s', 's.id', 'h.unit_id')->leftJoin('users as u', 'u.id', 'p.user_id')
            ->where(['p.kind' => 'staff', 's.active' => 1])->whereNull('p.archived_at')->whereNull('u.username')->when($unit, fn ($q) => $q->where('h.unit_id', $unit))->orderBy('h.id');
    }

    /** User IDs and logins for staff who were added without them. Returns how many. */
    public static function backfill(?int $unit = null): int
    {
        StaffEmail::backfill($unit);
        $rows = self::without($unit)->get(['p.id', 'p.identifier', 'h.unit_id', 'h.starts']);
        foreach ($rows as $r) {
            if (! str_starts_with($r->identifier, StaffNumber::PREFIX.'/')) {
                DB::table('people')->where('id', $r->id)->update(['identifier' => StaffNumber::next((int) $r->unit_id, $r->starts)]);
            }
            self::open((int) $r->id, (int) $r->unit_id);
        }
        $rows->isNotEmpty() && Registry::audit('staff_login.backfilled', ['count' => $rows->count(), 'unit' => $unit]);

        return $rows->count();
    }

    /** A staff account with a user ID and no more rights than a teacher: its own password may have 8 characters. */
    public static function simple(int $user): bool
    {
        return DB::table('people as p')->join('users as u', 'u.id', 'p.user_id')->where(['p.user_id' => $user, 'p.kind' => 'staff'])->whereNotNull('u.username')->exists()
            && ! DB::table('assignments as x')->join('roles as r', 'r.id', 'x.role_id')->where('x.user_id', $user)->whereNull('x.revoked_at')->whereNotIn('r.code', [self::TEACHER, self::OTHER])->exists();
    }

    /** The person chose a password, so the one on the card is forgotten. */
    public static function chosen(int $user): void
    {
        DB::table('staff_logins')->whereIn('person_id', DB::table('people')->where('user_id', $user)->select('id'))->update(['secret' => null, 'officer' => auth()->id(), 'changed_at' => now()]);
    }

    private static function change(object $p, ?string $password = null): void
    {
        $password ??= LearnerLogin::password(4);
        DB::table('users')->where('id', $p->user_id)->update(['password' => LearnerLogin::hash($password), 'remember_token' => null, 'updated_at' => now()]);
        DB::table('staff_logins')->updateOrInsert(['person_id' => $p->id], ['secret' => Crypt::encryptString($password), 'officer' => auth()->id(), 'changed_at' => now()]);
    }

    // ---- Pages ------------------------------------------------------------------------------------------------

    public static function canChange(int $unit): bool
    {
        return Ops::can('staff.password', $unit) || (Ops::can('staff.onboard', $unit) && Ops::policy($unit, 'staff_password_schools') === 1);
    }

    /** Schools of this officer, for the pages about staff. */
    public static function schools(Education $e)
    {
        return $e->units('staff.onboard')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea', 'l.id as lgea_id']);
    }

    /** The same, with the offices: headquarters and the LGEAs. */
    private static function places(Education $e)
    {
        return OfficeStaff::offices($e)->each(fn ($u) => $u->lgea = 'SUBEB and LGEA offices')->concat(self::schools($e));
    }

    public static function school(Request $r, $schools): ?object
    {
        abort_if($schools->isEmpty() || ($r->filled('school') && ! $schools->contains('id', $r->integer('school'))), 403);

        return $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
    }

    /** "more": rights beyond a teacher's. "office": rights at an office above the schools. */
    private static function staff(int $unit, ?string $q = null)
    {
        $roles = DB::table('assignments as x')->join('roles as r', 'r.id', 'x.role_id')->join('units as n', 'n.id', 'x.unit_id')->whereColumn('x.user_id', 'u.id')->whereNull('x.revoked_at')->whereNotIn('r.code', [self::TEACHER, self::OTHER]);

        return DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('users as u', 'u.id', 'p.user_id')->leftJoin('staff_logins as l', 'l.person_id', 'p.id')
            ->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->leftJoin('catalog as d', 'd.id', 'a.designation')->leftJoin('catalog as w', 'w.id', 'a.work')
            ->where(['p.kind' => 'staff', 'h.unit_id' => $unit])->whereNotNull('u.username')->whereNull('p.archived_at')
            ->when($q, fn ($b) => $b->where(fn ($b) => $b->where('p.first_name', 'like', "%$q%")->orWhere('p.surname', 'like', "%$q%")->orWhere('u.username', trim($q))))->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')
            ->select('p.id', 'p.first_name', 'p.middle_name', 'p.surname', 'p.user_id', 'u.username', 'u.active', 'l.secret', 'd.name as designation', 'w.name as work')
            ->selectSub((clone $roles)->selectRaw('count(*)'), 'more')->selectSub((clone $roles)->whereNotIn('n.kind', ['school', 'lgea'])->selectRaw('count(*)'), 'office')
            ->selectSub((clone $roles)->where(fn ($q) => $q->whereIn('r.code', Ops::ADMIN)->orWhereExists(fn ($q) => $q->from('permission_role as y')->join('permissions as z', 'z.id', 'y.permission_id')->whereColumn('y.role_id', 'r.id')->where('z.code', 'access-manage')))->selectRaw('count(*)'), 'full')
            ->selectSub(DB::table('staff_emails as s')->whereColumn('s.person_id', 'p.id')->where(['s.kind' => 'board', 's.current' => 1])->select('s.address'), 'board')->selectSub(DB::table('staff_emails as s')->whereColumn('s.person_id', 'p.id')->where('s.kind', 'own')->select('s.address'), 'own');
    }

    /** Headquarters officers without full rights: only headquarters sees their first password and gives a new one. */
    private static function headOffice(object $p): bool
    {
        return Ops::root('staff.password') && ! $p->full;
    }

    private static function mayChange(object $p, int $unit): bool
    {
        return (! $p->office || self::headOffice($p)) && (int) $p->user_id !== (int) auth()->id() && ($p->more ? Ops::can('staff.password', $unit) : self::canChange($unit));
    }

    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:80']);
        $schools = self::places($this->e);
        $school = self::school($r, $schools);
        $rows = $school ? self::staff((int) $school->id, $r->input('q'))->paginate(50)->withQueryString() : null;
        $rows?->each(function ($p) use ($school) {
            $p->password = $p->more && ! self::headOffice($p) ? null : (LearnerLogin::reveal($p->secret) ?: null);
            $p->change = self::mayChange($p, (int) $school->id);
        });

        return view('staff-logins', ['schools' => $schools, 'school' => $school, 'rows' => $rows, 'q' => (string) $r->input('q', ''), 'without' => $school ? self::without((int) $school->id)->count() : 0,
            'decide' => Ops::root('staff.password'), 'addresses' => Ops::root('mail.manage'), 'domain' => StaffEmail::domain(), 'open' => Ops::policy(LearnerLogin::headquarters(), 'staff_password_schools') === 1]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:policy,change,make,address', 'address' => 'required_if:action,address|nullable|string|max:60', 'school' => 'required_if:action,make|integer', 'person' => 'required_if:action,change,address|integer', 'password' => ['nullable', 'string', 'regex:/^\S{8,30}$/D'], 'open' => 'boolean'],
            ['password.regex' => 'A password has 8 to 30 characters and no spaces.']);
        if ($d['action'] === 'policy') {
            abort_unless(Ops::root('staff.password'), 403);
            Ops::setPolicy(LearnerLogin::headquarters(), 'staff_password_schools', $r->boolean('open') ? 1 : 0, false, today()->toDateString());

            return back()->with('status', $r->boolean('open') ? 'LGEA offices and schools may now change staff passwords.' : 'Only headquarters may now change staff passwords.');
        }
        Impersonation::guard('credentials.change');
        if ($d['action'] === 'make') {
            $this->e->allow('staff.onboard', (int) $d['school']);
            $n = DB::transaction(fn () => self::backfill((int) $d['school']));

            return redirect('/staff/logins?school='.$d['school'])->with('status', "$n ".Str::plural('login', $n).' made.');
        }
        if ($d['action'] === 'address') {
            abort_unless(Ops::root('mail.manage') && DB::table('people')->where(['id' => $d['person'], 'kind' => 'staff'])->whereNull('archived_at')->exists(), 403);
            $address = DB::transaction(fn () => StaffEmail::change((int) $d['person'], $d['address']));

            return back()->with('status', "The Board address is now $address.");
        }
        $unit = (int) DB::table('postings')->where(['person_id' => $d['person'], 'current' => 1])->value('unit_id');
        $p = $unit ? self::staff($unit)->where('p.id', $d['person'])->first() : null;
        abort_unless($p && self::mayChange($p, $unit), 403);
        DB::transaction(fn () => self::change($p, $d['password'] ?? null));
        Registry::audit('staff_login.changed', ['person' => $p->id, 'unit' => $unit]);

        return back()->with('status', "New password saved for $p->first_name $p->surname ($p->username).");
    }

    /** Login cards to print and cut, for those whose password the portal still knows. */
    public function cards(Request $r)
    {
        $r->validate(['person' => 'nullable|integer', 'from' => 'nullable|integer']);
        $school = self::school($r, self::places($this->e));
        $this->e->check($school, 'Choose the school or office.');
        $list = self::staff((int) $school->id)->where('u.active', 1)->whereNotNull('l.secret')->when($r->filled('person'), fn ($q) => $q->where('p.id', $r->integer('person')))->when($r->filled('from'), fn ($q) => $q->where('p.id', '>=', $r->integer('from')))
            ->limit(LearnerLogin::CARDS)->get()->reject(fn ($p) => $p->more && ! self::headOffice($p))->values();
        $this->e->check($list->isNotEmpty(), 'There are no login cards to print here. Staff who chose their own password have none.');
        $list->each(function ($p) {
            $p->password = LearnerLogin::reveal($p->secret) ?: 'Ask the office';
            $p->class = $p->designation ?? $p->work;
        });
        Registry::audit('staff_login.cards_printed', ['unit' => $school->id, 'count' => $list->count()]);
        $html = view('learner-login-cards', ['school' => $school, 'list' => $list, 'brand' => Branding::current(), 'address' => url('/login'), 'staff' => true])->render();

        return \App\Branding::stamp(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4'))->download("Staff login cards - $school->name.pdf");
    }
}
