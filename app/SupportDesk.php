<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The desk of the KEMIS customer service team, /support. The team answers every thread of the state, so the right
 * support.answer is not limited to a unit. support.manage adds the settings and the team's own accounts; an account made
 * here can hold only the two customer service roles.
 */
class SupportDesk
{
    const ROLES = ['kemis-support' => 'Answers chats', 'kemis-support-lead' => 'Answers chats, manages the team and the settings'];

    const TABS = ['waiting' => 'Waiting', 'mine' => 'Mine', 'open' => 'Open', 'bot' => 'Assistant', 'closed' => 'Finished'];

    private function allow(string $right = 'support.answer'): void
    {
        abort_unless(Ops::can($right), 403);
        Impersonation::guard($right);
    }

    /** People who may answer: active accounts with the right through an active role. */
    private static function agents()
    {
        return DB::table('users as u')->join('assignments as a', 'a.user_id', 'u.id')->join('roles as r', 'r.id', 'a.role_id')->whereIn('r.code', array_keys(self::ROLES))->whereNull('a.revoked_at')->where('r.active', 1)->distinct()->orderBy('u.name');
    }

    public function index()
    {
        $this->allow();
        $s = Support::settings();

        return view('support.desk', ['data' => ['me' => (int) auth()->id(), 'replies' => $s['replies'], 'voice' => $s['voice_seconds'], 'agents' => self::agents()->where('u.active', 1)->get(['u.id', 'u.name'])], 'manages' => Ops::can('support.manage'), 'enabled' => $s['enabled']]);
    }

    public function sync(Request $r)
    {
        $this->allow();
        $d = $r->validate(['tab' => 'required|in:'.implode(',', array_keys(self::TABS)), 'q' => 'nullable|string|max:80', 'chat' => 'nullable|integer', 'after' => 'nullable|integer|min:0', 'read' => 'boolean', 'typing' => 'boolean']);
        // The session is kept alive every ten minutes while the desk is open.
        if (session('support_desk', 0) > time() - 600) {
            Support::quiet();
        } else {
            session(['support_desk' => time()]);
        }
        DB::table('support_presence')->upsert(['user_id' => auth()->id(), 'seen_at' => now()], ['user_id'], ['seen_at']);
        // Every thread counts as delivered once the desk is open.
        DB::table('support_chats')->whereColumn('agent_got', '<', 'last_id')->update(['agent_got' => DB::raw('last_id')]);
        $counts = ['waiting' => DB::table('support_chats')->where('state', 'waiting')->count(), 'mine' => DB::table('support_chats')->where(['state' => 'open', 'agent_id' => auth()->id()])->count(), 'open' => DB::table('support_chats')->whereIn('state', ['waiting', 'open'])->count(), 'bot' => DB::table('support_chats')->where('state', 'bot')->count()];

        return response()->json(['list' => $this->rows($d['tab'], $d['q'] ?? null), 'counts' => $counts, 'chat' => ($d['chat'] ?? null) ? $this->thread((int) $d['chat'], $d) : null]);
    }

    private function rows(string $tab, ?string $words): array
    {
        $q = DB::table('support_chats as c')->join('support_messages as m', 'm.id', 'c.last_id')->leftJoin('support_cases as k', 'k.id', 'c.case_id')->leftJoin('users as a', 'a.id', 'c.agent_id')->leftJoin('users as u', 'u.id', 'c.user_id');
        match ($tab) {
            'waiting' => $q->where('c.state', 'waiting')->orderByRaw('coalesce(k.handed_at, k.opened_at)'),
            'mine' => $q->where(['c.state' => 'open', 'c.agent_id' => auth()->id()]),
            'open' => $q->whereIn('c.state', ['waiting', 'open']),
            'bot' => $q->where('c.state', 'bot'),
            'closed' => $q->where('c.state', 'closed'),
        };
        if (filled($words)) {
            $like = '%'.addcslashes(trim($words), '%_\\').'%';
            $q->where(fn ($w) => $w->where('c.name', 'like', $like)->orWhere('c.contact', 'like', $like)->orWhere('u.username', 'like', $like));
        }

        return $q->orderByDesc('c.last_at')->limit(80)->selectRaw("c.id, c.name, c.kind, c.state, c.last_at, k.topic, a.name as agent, m.side, m.kind as what, left(m.body, 90) as body, (select count(*) from support_messages x where x.chat_id = c.id and x.side = 'visitor' and x.id > c.agent_read) as unread")->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'kind' => $c->kind, 'state' => $c->state, 'topic' => $c->topic, 'agent' => $c->agent ? Str::before($c->agent, ' ') : null, 'at' => strtotime($c->last_at) * 1000, 'unread' => (int) $c->unread,
                'mine' => $c->side === 'agent', 'bot' => $c->side === 'bot', 'what' => $c->what, 'text' => $c->body])->all();
    }

    private function thread(int $id, array $d): ?array
    {
        $c = DB::table('support_chats')->find($id);
        if (! $c) {
            return null;
        }
        $rows = Support::messages($id, $d['after'] ?? null);
        $last = (int) ($rows->last()->id ?? $c->last_id);
        $up = [];
        ($d['read'] ?? false) && $last > $c->agent_read && $up['agent_read'] = $last;
        ($d['typing'] ?? false) && $up['agent_typing'] = now();
        $up && DB::table('support_chats')->where('id', $id)->update($up);
        $out = ['id' => $id, 'state' => $c->state, 'got' => (int) $c->visitor_got, 'read' => (int) $c->visitor_read, 'typing' => Support::typing($c->visitor_typing), 'here' => $c->visitor_seen && strtotime($c->visitor_seen) >= time() - 45,
            'agent' => $c->agent_id ? ['id' => (int) $c->agent_id, 'name' => DB::table('users')->where('id', $c->agent_id)->value('name')] : null, 'messages' => Support::out($rows, true)];
        // Who it is changes rarely, so it goes only with the first answer.
        if (! ($d['after'] ?? null)) {
            $out += ['more' => $rows->count() === Support::PAGE, 'about' => $this->about($c)];
        }

        return $out;
    }

    /** What the team sees about the visitor. Never marks, records or a password. */
    private function about(object $c): array
    {
        $case = DB::table('support_cases')->find($c->case_id);
        $u = $c->user_id ? DB::table('users')->find($c->user_id) : null;
        $roles = $u ? DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->where('a.user_id', $u->id)->whereNull('a.revoked_at')->distinct()->pluck('r.name')->implode(', ') : null;
        $rows = ['Who' => $c->kind === 'guest' ? 'Guest, not signed in' : ($roles ?: ucfirst($c->kind)), 'User ID' => $u ? ($u->username ?? $u->email) : null, 'School or office' => $c->unit_id ? DB::table('units')->where('id', $c->unit_id)->value('name') : null,
            'Phone or email' => $c->contact, 'Topic' => $case->topic ?? null, 'Earlier requests' => (string) max(0, DB::table('support_cases')->where('chat_id', $c->id)->count() - 1)];

        return ['name' => $c->name, 'kind' => $c->kind, 'rows' => array_filter($rows, 'filled')];
    }

    public function older(Request $r, int $id)
    {
        $this->allow();
        $rows = Support::messages($id, null, (int) $r->validate(['before' => 'required|integer|min:1'])['before']);

        return response()->json(['messages' => Support::out($rows, true), 'more' => $rows->count() === Support::PAGE]);
    }

    public function send(Request $r, int $id)
    {
        $this->allow();
        $c = DB::table('support_chats')->find($id);
        abort_unless($c, 404);
        abort_if($c->state === 'closed', 422, 'This chat is finished. It opens again when the visitor writes.');
        $first = $c->agent_id === null;
        $m = Support::read($r, Support::settings());
        $first && $this->joined($id, auth()->user());

        return response()->json(['message' => Support::out(collect([Support::post($id, 'agent', $r, $m)]), true)[0]]);
    }

    private function joined(int $id, User $u): void
    {
        DB::transaction(function () use ($id, $u) {
            $c = DB::table('support_chats')->lockForUpdate()->find($id);
            DB::table('support_chats')->where('id', $id)->update(['agent_id' => $u->id, 'state' => 'open']);
            DB::table('support_cases')->where('id', $c->case_id)->update(['agent_id' => $u->id] + ($c->state === 'bot' ? ['handed_at' => now()] : []));
            Support::add($id, 'system', ['kind' => 'text', 'body' => Str::before($u->name, ' ').' is helping you now.']);
            Registry::audit('support.chat.given', ['chat' => $id, 'agent' => $u->id]);
        });
    }

    public function act(Request $r, int $id, string $action)
    {
        $this->allow();
        $c = DB::table('support_chats')->find($id);
        abort_unless($c, 404);
        abort_if($c->state === 'closed', 422, 'This chat is already finished.');
        if ($action === 'finish') {
            DB::transaction(function () use ($id, $c) {
                Support::add($id, 'system', ['kind' => 'text', 'body' => 'This chat is finished. Write again at any time.']);
                DB::table('support_chats')->where('id', $id)->update(['state' => 'closed', 'agent_typing' => null, 'agent_read' => DB::raw('last_id')]);
                DB::table('support_cases')->where('id', $c->case_id)->update(['closed_at' => now(), 'closed_by' => auth()->id()]);
                Registry::audit('support.chat.finished', ['chat' => $id]);
            });
        } else {
            $to = $action === 'take' ? auth()->id() : (int) $r->validate(['agent' => 'required|integer'])['agent'];
            abort_unless($to === auth()->id() || self::agents()->where(['u.active' => 1, 'u.id' => $to])->exists(), 422, 'Choose a member of the team.');
            (int) $c->agent_id === $to || $this->joined($id, User::findOrFail($to));
        }

        return response()->json(['ok' => true]);
    }

    // ---- Settings -----------------------------------------------------------------------------------------------

    public function settings(Request $r)
    {
        $this->allow('support.manage');
        if (! $r->isMethod('post')) {
            return view('support.settings', ['s' => Support::settings(), 'versions' => DB::table('definitions as d')->leftJoin('users as u', 'u.id', 'd.officer')->where(['d.family' => Support::FAMILY, 'd.code' => 'chat'])->orderByDesc('d.version')->limit(10)->get(['d.version', 'd.state', 'd.created_at', 'u.name'])]);
        }
        $d = $r->validate(['title' => 'required|string|max:40', 'team' => 'required|string|max:60', 'greeting' => 'required|string|max:500', 'away' => 'required|string|max:500', 'days' => 'nullable|array', 'days.*' => 'integer|between:1,7',
            'from' => 'required|date_format:H:i', 'to' => 'required|date_format:H:i|after:from', 'voice_seconds' => 'required|integer|between:15,300', 'topics' => 'required|string|max:2000', 'replies' => 'nullable|string|max:8000', 'enabled' => 'boolean', 'guests' => 'boolean', 'bot' => 'boolean', 'bot_name' => 'required|string|max:40']);
        $lines = fn (?string $t, int $most) => array_slice(array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, $most), preg_split('/\R/', (string) $t)), 'strlen'))), 0, 40);
        $body = ['enabled' => $r->boolean('enabled'), 'guests' => $r->boolean('guests'), 'bot' => $r->boolean('bot'), 'days' => array_map('intval', array_values(array_unique($d['days'] ?? []))), 'topics' => $lines($d['topics'], 80), 'replies' => $lines($d['replies'] ?? '', 500), 'voice_seconds' => (int) $d['voice_seconds']] + array_intersect_key($d, Support::DEFAULTS);
        DB::transaction(function () use ($body) {
            $id = Ops::draft(Support::FAMILY, 'support.manage', Standards::hq(), 'chat', 'Customer service chat', $body, today()->toDateString());
            Ops::transition(Support::FAMILY, 'support.manage', $id, 'publish');
        });

        return redirect('/support/settings')->with('status', 'Saved. The chat uses these settings now.');
    }

    // ---- The team -----------------------------------------------------------------------------------------------

    public function team(Request $r)
    {
        $this->allow('support.manage');
        $shown = null;
        if ($r->isMethod('post')) {
            $shown = $this->change($r);
        }
        $rows = self::agents()->get(['u.id', 'u.name', 'u.email', 'u.active', 'r.code as role'])->map(function ($u) {
            $u->seen = DB::table('support_presence')->where('user_id', $u->id)->value('seen_at');
            $u->open = DB::table('support_chats')->where(['agent_id' => $u->id, 'state' => 'open'])->count();

            return $u;
        });

        // A new password is shown on this answer only. It is not kept anywhere, also not in the session.
        return response()->view('support.team', compact('rows', 'shown'));
    }

    private function change(Request $r): array
    {
        $action = $r->validate(['action' => 'required|in:add,password,stop,start'])['action'];

        return DB::transaction(function () use ($r, $action) {
            $password = implode('-', array_map(fn () => Str::password(5, symbols: false), range(1, 4)));
            if ($action === 'add') {
                $d = $r->validate(['name' => 'required|string|min:3|max:120', 'email' => 'required|email|max:254|unique:users,email', 'role' => 'required|in:'.implode(',', array_keys(self::ROLES))]);
                $u = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => $password]);
                $grant = ['user_id' => $u->id, 'role_id' => DB::table('roles')->where('code', $d['role'])->value('id'), 'unit_id' => Standards::hq()];
                DB::table('assignments')->insert($grant + ['created_at' => now(), 'updated_at' => now()]);
                Registry::audit('access.grant', $grant);

                return ['words' => "$u->name can sign in now.", 'login' => $u->email, 'password' => $password];
            }
            $u = User::lockForUpdate()->findOrFail($r->validate(['user' => 'required|integer'])['user']);
            // Only accounts that are customer service and nothing else are managed here.
            $codes = DB::table('assignments as a')->join('roles as x', 'x.id', 'a.role_id')->where('a.user_id', $u->id)->whereNull('a.revoked_at')->pluck('x.code')->all();
            abort_if(! $codes || array_diff($codes, array_keys(self::ROLES)), 403);
            abort_if($u->id === auth()->id(), 403, 'Use My account for your own account.');
            if ($action === 'password') {
                $u->password = $password;
                $u->setRememberToken(null);
                $u->save();
                Registry::audit('support.password', ['user_id' => $u->id]);

                return ['words' => "New password for $u->name.", 'login' => $u->email, 'password' => $password];
            }
            $u->active = $action === 'start';
            $u->save();
            // Chats of a person who leaves go back to the queue.
            $u->active || DB::table('support_chats')->where(['agent_id' => $u->id, 'state' => 'open'])->update(['agent_id' => null, 'state' => 'waiting']);
            Registry::audit('support.account', ['user_id' => $u->id, 'active' => $u->active]);

            return ['words' => $u->active ? "$u->name can sign in again." : "$u->name can no longer sign in. Open chats went back to Waiting."];
        });
    }
}
