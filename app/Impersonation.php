<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 impersonation (brief section 44). Built on the existing RBAC: permissions impersonate.view and
 * impersonate.act are scoped through the unit tree by Registry::units. There are no role-name checks except the
 * existing protected platform-super-administrator role, which can never be a target.
 * All eligibility and blocking decisions are made here; views only ask this class what to show.
 */
class Impersonation
{
    const KEY = 'impersonation_id';

    const MODES = ['view' => 'impersonate.view', 'act' => 'impersonate.act'];

    /** The open impersonation row for this request, or null. Cached on the request, never across requests. */
    public static function current(): ?object
    {
        if (! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }
        $attributes = request()->attributes;
        if (! $attributes->has('impersonation.row')) {
            $id = request()->session()->get(self::KEY);
            $attributes->set('impersonation.row', $id ? DB::table('impersonation_sessions')->find($id) : null);
        }

        return $attributes->get('impersonation.row');
    }

    public static function forget(): void
    {
        if (app()->bound('request')) {
            request()->attributes->remove('impersonation.row');
        }
    }

    public static function active(): bool
    {
        $row = self::current();

        return $row !== null && $row->ended_at === null;
    }

    /** The real person behind the current request (the impersonator while impersonating). */
    public static function actorId(): ?int
    {
        return self::active() ? (int) self::current()->actor_id : auth()->id();
    }

    public static function onBehalfOf(): ?int
    {
        return self::active() ? (int) self::current()->target_id : null;
    }

    /** Every unit the user can act on with any permission, plus a learner's enrolment or a staff member's posting unit. */
    public static function scopeOf(User $u): array
    {
        $assigned = DB::select('WITH RECURSIVE allowed(id) AS (
                SELECT u.id FROM units u JOIN assignments a ON a.unit_id=u.id JOIN roles r ON r.id=a.role_id AND r.active=1
                WHERE a.user_id=? AND a.revoked_at IS NULL AND u.active=1
                UNION DISTINCT SELECT c.id FROM units c JOIN allowed ON c.parent_id=allowed.id WHERE c.active=1
            ) SELECT id FROM allowed', [$u->id]);
        $ids = array_map(fn ($r) => (int) $r->id, $assigned);
        $person = DB::table('people')->where('user_id', $u->id)->whereNull('archived_at')->first();
        if ($person) {
            $table = $person->kind === 'staff' ? 'postings' : 'enrolments';
            $unit = DB::table($table)->where(['person_id' => $person->id, 'current' => 1])->value('unit_id');
            if ($unit) {
                $ids[] = (int) $unit;
            }
        }

        return array_values(array_unique($ids));
    }

    private static function holds(User $u, array $codes): bool
    {
        return DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')
            ->join('permissions as p', 'p.id', 'pr.permission_id')->where('a.user_id', $u->id)->whereNull('a.revoked_at')->where('r.active', 1)
            ->whereIn('p.code', $codes)->exists();
    }

    /** Null when the actor may impersonate the target in the mode; otherwise the reason it is refused. */
    public static function refusal(User $actor, User $target, string $mode, bool $ongoing = false): ?string
    {
        if (! isset(self::MODES[$mode])) {
            return 'Unknown impersonation mode.';
        }
        if (! $actor->active || (! $ongoing && self::active())) {
            return 'Impersonation cannot be started from this session.';
        }
        if ($actor->id === $target->id) {
            return 'You cannot impersonate yourself.';
        }
        if (! $target->active) {
            return 'The account is not active.';
        }
        $platform = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->where(['a.user_id' => $target->id, 'r.code' => 'platform-super-administrator'])->whereNull('a.revoked_at')->exists();
        if ($platform || self::holds($target, ['access-manage'])) {
            return 'Platform and access administrators cannot be impersonated.';
        }
        $mine = self::reach($actor, $mode);
        if (! $mine) {
            return 'You do not hold this impersonation permission.';
        }
        $theirs = self::scopeOf($target);
        if (! $theirs) {
            return 'The account has no unit, so its jurisdiction cannot be checked.';
        }
        if (array_diff($theirs, $mine)) {
            return 'The account can act outside your jurisdiction.';
        }
        // An account that can itself impersonate may be impersonated only from strictly above, never by a peer.
        if (self::holds($target, array_values(self::MODES)) && ! array_diff($mine, $theirs)) {
            return 'Another officer with the same jurisdiction cannot be impersonated.';
        }

        return null;
    }

    /** Memo for the actor's reach, live only inside batch() (one directory page), never across requests. */
    private static ?array $batch = null;

    /** Runs a read-only eligibility batch (for example a directory page of eye buttons) with the actor's reach memoised. */
    public static function batch(callable $work)
    {
        self::$batch = [];
        try {
            return $work();
        } finally {
            self::$batch = null;
        }
    }

    /** Units the actor may impersonate into for a mode. */
    private static function reach(User $actor, string $mode): array
    {
        $key = $actor->id.'.'.$mode;
        if (self::$batch !== null && isset(self::$batch[$key])) {
            return self::$batch[$key];
        }
        $ids = app(Registry::class)->units($actor, self::MODES[$mode])->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (self::$batch !== null) {
            self::$batch[$key] = $ids;
        }

        return $ids;
    }

    public static function eligible(User $actor, User $target, string $mode): bool
    {
        return self::refusal($actor, $target, $mode) === null;
    }

    /**
     * Phase 3B one-click entry. Active office users assigned at the unit whom the actor may enter, widest permission
     * breadth first (distinct permissions held through their active assignments at that unit). Never by role name.
     * Each row carries the modes the actor may use on that user. Enforcement still happens in start().
     */
    public static function candidates(User $actor, int $unit)
    {
        if (self::active() || (! self::reach($actor, 'view') && ! self::reach($actor, 'act'))) {
            return collect();
        }
        $rows = DB::table('assignments as a')->join('users as u', 'u.id', 'a.user_id')->join('roles as r', 'r.id', 'a.role_id')
            ->leftJoin('permission_role as pr', 'pr.role_id', 'a.role_id')
            ->where('a.unit_id', $unit)->whereNull('a.revoked_at')->where(['r.active' => 1, 'u.active' => 1])->where('r.code', '!=', 'learner')
            ->groupBy('u.id', 'u.name', 'u.email')
            ->selectRaw("u.id, u.name, u.email, count(distinct pr.permission_id) as breadth, group_concat(distinct r.name order by r.name separator ', ') as roles")
            ->orderByDesc('breadth')->orderBy('u.id')->get();

        return $rows->map(function ($row) use ($actor) {
            $target = User::find($row->id);
            $row->modes = array_values(array_filter(array_keys(self::MODES), fn ($m) => self::refusal($actor, $target, $m) === null));

            return $row;
        })->filter(fn ($row) => $row->modes)->values();
    }

    /** Default mode for the modal, from the scoped policy impersonation_default_mode (1 = act, 0 = view). */
    public static function defaultMode(User $actor): string
    {
        $unit = (int) (app(Registry::class)->units($actor, 'impersonate.view')->orderByRaw("kind='hq' desc")->orderBy('id')->value('id') ?? 0);
        $value = $unit ? Ops::policy($unit, 'impersonation_default_mode') : Ops::POLICIES['impersonation_default_mode'][0];

        return $value === 1 ? 'act' : 'view';
    }

    /** Only same-site relative paths are accepted as the return destination. */
    public static function safeReturn(?string $path): ?string
    {
        return $path && preg_match('#^/(?!/)[A-Za-z0-9/_\-.?=&%+]*$#D', $path) && ! str_starts_with($path, '/impersonation') ? $path : null;
    }

    /** Modes the signed-in user may use on the target, for showing buttons only. Enforcement happens on start. */
    public static function modesFor(?User $target): array
    {
        $actor = auth()->user();
        if (! $actor || ! $target || self::active()) {
            return [];
        }

        return array_values(array_filter(array_keys(self::MODES), fn ($m) => self::eligible($actor, $target, $m)));
    }

    /** The central guard for actions that are never allowed while impersonating, in either mode. */
    public static function guard(string $action): void
    {
        if (! self::active()) {
            return;
        }
        throw new ImpersonationBlocked($action);
    }

    public static function minutes(User $actor): int
    {
        $unit = (int) (app(Registry::class)->units($actor, 'impersonate.view')->orderByRaw("kind='hq' desc")->orderBy('id')->value('id') ?? 0);

        return $unit ? Ops::policy($unit, 'impersonation_minutes') : Ops::POLICIES['impersonation_minutes'][0];
    }

    public function start(Request $r)
    {
        self::guard('impersonation.start');
        // No reason is asked (owner, 19 December 2026): HQ and LGEA offices oversee the schools. Who, whom and when are logged.
        $d = $r->validate(['target' => 'required|integer|exists:users,id', 'mode' => 'nullable|in:view,act', 'return_to' => 'nullable|string|max:300']);
        $actor = $r->user();
        $d['mode'] ??= self::defaultMode($actor);
        $back = self::safeReturn($d['return_to'] ?? null);
        $target = User::findOrFail($d['target']);
        $refusal = self::refusal($actor, $target, $d['mode']);
        if ($refusal) {
            Registry::audit('impersonation.refused', ['target' => $target->id, 'mode' => $d['mode'], 'reason' => $refusal]);
            abort(403, $refusal);
        }
        $id = DB::table('impersonation_sessions')->insertGetId(['actor_id' => $actor->id, 'target_id' => $target->id, 'mode' => $d['mode'], 'reason' => '',
            'started_at' => now(), 'expires_at' => now()->addMinutes(self::minutes($actor)), 'client' => hash_hmac('sha256', (string) $r->ip(), (string) config('app.key'))]);
        DB::table('audit_events')->insert(['actor_id' => $actor->id, 'on_behalf_of' => $target->id, 'action' => 'impersonation.start', 'details' => json_encode(['session' => $id, 'mode' => $d['mode']]), 'created_at' => now()]);
        $r->session()->regenerate(true);
        Auth::login($target);
        $r->session()->forget('password_hash_web');
        $r->session()->put(self::KEY, $id);
        $back ? $r->session()->put('impersonation_return', $back) : $r->session()->forget('impersonation_return');
        self::forget();

        return redirect('/dashboard')->with('status', 'You are now '.($d['mode'] === 'view' ? 'viewing' : 'acting').' as '.$target->name.'.');
    }

    /** Ends the open session and returns to the real user. Used by stop, expiry and invalidation. */
    public static function end(Request $r, string $why): void
    {
        $row = self::current();
        if (! $row) {
            return;
        }
        if ($row->ended_at === null) {
            DB::table('impersonation_sessions')->where('id', $row->id)->update(['ended_at' => now(), 'end_reason' => $why]);
        }
        DB::table('audit_events')->insert(['actor_id' => $row->actor_id, 'on_behalf_of' => $row->target_id, 'action' => 'impersonation.'.$why, 'details' => json_encode(['session' => $row->id]), 'created_at' => now()]);
        $r->session()->forget([self::KEY, 'impersonation_return']);
        $r->session()->regenerate(true);
        $actor = User::find($row->actor_id);
        if ($actor && $actor->active) {
            Auth::login($actor);
            $r->session()->forget('password_hash_web');
        } else {
            Auth::logout();
        }
        self::forget();
    }

    public function stop(Request $r)
    {
        abort_unless(self::active(), 404);
        $back = self::safeReturn($r->session()->pull('impersonation_return'));
        self::end($r, 'stop');

        return redirect($back ?? '/dashboard')->with('status', 'You are back in your own account.');
    }

    public static function banner(): ?array
    {
        if (! self::active()) {
            return null;
        }
        $row = self::current();
        $target = User::find($row->target_id);
        $unit = DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->where('a.user_id', $target->id)->whereNull('a.revoked_at')->orderByRaw("u.kind='hq' desc")->value('u.name')
            ?? DB::table('units')->whereIn('id', self::scopeOf($target))->value('name');

        $home = DB::table('assignments as a')->join('units as u', 'u.id', 'a.unit_id')->where('a.user_id', $row->actor_id)->whereNull('a.revoked_at')
            ->orderByRaw("field(u.kind,'hq','department','unit','lgea','school')")->first(['u.name', 'u.kind']);
        $back = $home ? ($home->kind === 'hq' ? Branding::current()['short_name'] : $home->name) : 'my account';

        return ['name' => $target->name, 'unit' => $unit ?? 'no unit', 'mode' => $row->mode, 'expires' => \Carbon\Carbon::parse($row->expires_at)->format('H:i'), 'back' => $back];
    }

    /** HQ log of impersonation sessions with the audited actions taken in each. */
    public function index(Request $r)
    {
        abort_unless(app(Registry::class)->root($r->user(), 'impersonate.view') || app(Registry::class)->root($r->user(), 'access-manage'), 403);
        $f = $r->validate(['actor' => 'nullable|string|max:120', 'target' => 'nullable|string|max:120', 'state' => 'nullable|in:open,ended', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'session' => 'nullable|integer']);
        $q = DB::table('impersonation_sessions as s')->join('users as a', 'a.id', 's.actor_id')->join('users as t', 't.id', 's.target_id')
            ->select('s.*', 'a.name as actor_name', 'a.email as actor_email', 't.name as target_name', 't.email as target_email');
        foreach (['actor' => 'a', 'target' => 't'] as $k => $alias) {
            if ($f[$k] ?? null) {
                $q->where(fn ($b) => $b->where("$alias.name", 'like', '%'.$f[$k].'%')->orWhere("$alias.email", 'like', '%'.$f[$k].'%'));
            }
        }
        if (($f['state'] ?? null) === 'open') {
            $q->whereNull('s.ended_at')->where('s.expires_at', '>', now());
        } elseif (($f['state'] ?? null) === 'ended') {
            $q->where(fn ($b) => $b->whereNotNull('s.ended_at')->orWhere('s.expires_at', '<=', now()));
        }
        if ($f['from'] ?? null) {
            $q->whereDate('s.started_at', '>=', $f['from']);
        }
        if ($f['to'] ?? null) {
            $q->whereDate('s.started_at', '<=', $f['to']);
        }
        $sessions = $q->orderByDesc('s.id')->paginate(25)->withQueryString();
        $open = ($f['session'] ?? null) ? DB::table('impersonation_sessions')->find($f['session']) : null;
        $actions = $open ? DB::table('audit_events')->where(['actor_id' => $open->actor_id, 'on_behalf_of' => $open->target_id])
            ->whereBetween('created_at', [$open->started_at, $open->ended_at ?? $open->expires_at])->orderBy('id')->get() : collect();

        return view('operations.impersonation', compact('sessions', 'open', 'actions', 'f'));
    }
}
