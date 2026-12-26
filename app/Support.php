<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Customer service chat, the visitor's side (owner request, 20 December 2026). Everybody has one thread: a signed-in
 * user by account, a guest by a random code in a cookie, of which only the hash is kept. Each time a visitor asks for
 * help a case starts; the KEMIS team closes it (see SupportDesk). Text, pictures and voice notes are private files that
 * only the visitor and the team can open. Nothing here works while somebody is impersonated.
 */
class Support
{
    const FAMILY = 'support';

    const COOKIE = 'support_guest';

    const PURPOSE = 'support';

    // A guest's thread stays on the device this long, because school computers are shared.
    const GUEST_MINUTES = 7 * 24 * 60;

    // Somebody on the team is online when the desk was open within this many seconds.
    const ONLINE = 75;

    const TYPING = 6;

    const PAGE = 60;

    // Protected ceilings: largest picture and voice note (KB), messages a minute and files an hour for one thread.
    const IMAGE_KB = 8192;

    const VOICE_KB = 6144;

    const PER_MINUTE = 40;

    const FILES_HOUR = 60;

    const NEW_GUESTS_HOUR = 120;

    const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    const DEFAULTS = ['enabled' => true, 'guests' => true, 'bot' => true, 'bot_name' => 'Assistant', 'title' => 'Customer service', 'team' => 'KEMIS Customer Service',
        'greeting' => 'Hello! How can we help you? Write a message, send a picture or record a voice note.',
        'away' => 'Thank you for your message. We are away now. We will answer here when we are back.',
        'days' => [1, 2, 3, 4, 5], 'from' => '08:00', 'to' => '17:00', 'voice_seconds' => 120,
        'topics' => ['I cannot sign in', 'Admission', 'Results', 'Lessons and tests', 'Staff records', 'Something else'],
        'replies' => ['Thank you for writing to us. Let me check that for you.', 'Please send us your user ID. Never send your password.', 'Ask your school office for a new login card. They can print it for you.', 'Is there anything else we can help you with?']];

    // ---- Settings and opening hours ------------------------------------------------------------------------------

    public static function settings(): array
    {
        $body = DB::table('definitions')->where(['family' => self::FAMILY, 'code' => 'chat', 'state' => 'published'])->orderByDesc('version')->value('body');

        return array_merge(self::DEFAULTS, $body ? json_decode($body, true) : []);
    }

    public static function online(): bool
    {
        return DB::table('support_presence')->where('seen_at', '>=', now()->subSeconds(self::ONLINE))->exists();
    }

    /** What the visitor reads under the title. */
    public static function status(array $s): array
    {
        if (self::online()) {
            return ['online' => true, 'words' => 'Online now'];
        }
        $now = now('Africa/Lagos');
        if (in_array($now->dayOfWeekIso, $s['days'], true) && $now->format('H:i') >= $s['from'] && $now->format('H:i') < $s['to']) {
            return ['online' => false, 'words' => 'We will answer soon'];
        }
        for ($i = 0; $i < 8; $i++) {
            $day = $now->copy()->addDays($i);
            if (in_array($day->dayOfWeekIso, $s['days'], true) && ($i > 0 || $now->format('H:i') < $s['from'])) {
                return ['online' => false, 'words' => 'Back '.($i === 0 ? 'today' : ($i === 1 ? 'tomorrow' : 'on '.self::DAYS[$day->dayOfWeekIso])).' at '.$s['from']];
            }
        }

        return ['online' => false, 'words' => 'Leave a message'];
    }

    public static function away(array $s): bool
    {
        $now = now('Africa/Lagos');

        return ! self::online() && ! (in_array($now->dayOfWeekIso, $s['days'], true) && $now->format('H:i') >= $s['from'] && $now->format('H:i') < $s['to']);
    }

    /** Whether the chat button shows on this page: not for the team itself, under impersonation or during a test. */
    public static function widget(): ?array
    {
        if (Impersonation::active() || request()->is('chat', 'kemis', 'support', 'support/*') || (request()->is('learn/attempt/*') && ! request()->is('learn/attempt/*/result'))) {
            return null;
        }
        $s = self::settings();
        if (! $s['enabled'] || (! auth()->check() && ! $s['guests']) || (auth()->check() && Ops::can('support.answer'))) {
            return null;
        }

        return ['title' => $s['title'], 'has' => (bool) self::mine()];
    }

    // ---- Whose thread -------------------------------------------------------------------------------------------

    public static function mine(): ?object
    {
        if (Impersonation::active()) {
            return null;
        }
        if (auth()->check()) {
            return DB::table('support_chats')->where('user_id', auth()->id())->first();
        }
        $token = request()->cookie(self::COOKIE);

        return is_string($token) && $token !== '' ? DB::table('support_chats')->where('guest', hash('sha256', $token))->whereNull('user_id')->first() : null;
    }

    public static function ready(): array
    {
        abort_if(Impersonation::active(), 403, 'Return to your own account to use the chat.');
        $s = self::settings();
        abort_unless($s['enabled'] && ($s['guests'] || auth()->check()), 403, 'The chat is closed now.');

        return $s;
    }

    private static function start(array $d): object
    {
        $row = ['state' => 'closed', 'created_at' => now(), 'last_at' => now()];
        if ($u = auth()->user()) {
            $person = Ops::me();
            $row += ['user_id' => $u->id, 'name' => Str::limit($u->name, 80, ''), 'kind' => $person->kind ?? 'staff', 'unit_id' => Dashboard::contextUnit($u)];
            DB::table('support_chats')->insertOrIgnore($row);

            return self::mine();
        }
        $key = 'support-new:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, self::NEW_GUESTS_HOUR), 429, 'Too many new chats from this place. Try again later.');
        RateLimiter::hit($key, 3600);
        $token = Str::random(48);
        $id = DB::table('support_chats')->insertGetId($row + ['guest' => hash('sha256', $token), 'name' => trim($d['name']), 'contact' => $d['contact'] ?? null, 'kind' => 'guest']);
        Cookie::queue(Cookie::make(self::COOKIE, $token, self::GUEST_MINUTES, '/', null, request()->isSecure(), true, false, 'lax'));

        return DB::table('support_chats')->find($id);
    }

    // ---- Messages -----------------------------------------------------------------------------------------------

    /** Checks one message of either side and keeps its file. The key makes a repeated send harmless. */
    public static function read(Request $r, array $s): array
    {
        $d = $r->validate(['kind' => 'required|in:text,image,voice', 'key' => 'required|uuid', 'text' => 'nullable|required_if:kind,text|string|max:4000', 'seconds' => 'nullable|required_if:kind,voice|integer|min:1|max:'.($s['voice_seconds'] + 5),
            'file' => 'nullable|required_unless:kind,text|file|max:'.max(self::IMAGE_KB, self::VOICE_KB)]);

        return ['kind' => $d['kind'], 'key' => $d['key'], 'body' => filled($d['text'] ?? null) ? trim($d['text']) : null, 'seconds' => $d['kind'] === 'voice' ? (int) $d['seconds'] : null];
    }

    private static function store(Request $r, string $kind): ?string
    {
        if ($kind === 'text') {
            return null;
        }

        return $kind === 'image' ? PrivateFiles::image($r->file('file'), self::PURPOSE, Standards::hq(), 'picture') : PrivateFiles::audio($r->file('file'), self::PURPOSE, Standards::hq(), self::VOICE_KB);
    }

    public static function limit(int $chat, string $side, bool $file): void
    {
        $m = "support:$side:$chat";
        abort_if(RateLimiter::tooManyAttempts($m, self::PER_MINUTE) || ($file && RateLimiter::tooManyAttempts("$m:files", self::FILES_HOUR)), 429, 'You are sending too fast. Wait a minute.');
        RateLimiter::hit($m, 60);
        $file && RateLimiter::hit("$m:files", 3600);
    }

    public static function post(int $chat, string $side, Request $r, array $m, ?string $topic = null): object
    {
        $sent = DB::table('support_messages')->where(['chat_id' => $chat, 'key' => $m['key']])->first();
        if ($sent) {
            return $sent;
        }
        self::limit($chat, $side, $m['kind'] !== 'text');

        return self::add($chat, $side, $m + ['file_id' => self::store($r, $m['kind'])], $topic);
    }

    public static function add(int $chat, string $side, array $m, ?string $topic = null): object
    {
        return DB::transaction(function () use ($chat, $side, $m, $topic) {
            $c = DB::table('support_chats')->lockForUpdate()->find($chat);
            $sent = isset($m['key']) ? DB::table('support_messages')->where(['chat_id' => $chat, 'key' => $m['key']])->first() : null;
            if ($sent) {
                return $sent;
            }
            $up = ['last_at' => now()];
            $new = $side === 'visitor' && $c->state === 'closed';
            if ($new) {
                // The assistant takes written questions; a picture or a voice note goes to a person at once.
                $bot = $m['kind'] === 'text' && self::settings()['bot'];
                $up += ['state' => $bot ? 'bot' : 'waiting', 'agent_id' => null, 'case_id' => DB::table('support_cases')->insertGetId(['chat_id' => $chat, 'topic' => $topic, 'opened_at' => now()])];
            }
            $id = DB::table('support_messages')->insertGetId(['chat_id' => $chat, 'case_id' => $up['case_id'] ?? $c->case_id, 'side' => $side, 'user_id' => in_array($side, ['system', 'bot'], true) ? null : auth()->id(), 'created_at' => now()] + $m);
            if ($side === 'visitor') {
                $up += ['visitor_read' => $id, 'visitor_got' => $id, 'visitor_typing' => null];
            } elseif ($side === 'agent') {
                $up += ['agent_read' => $id, 'agent_got' => $id, 'agent_typing' => null, 'state' => 'open', 'agent_id' => $c->agent_id ?? auth()->id()];
                DB::table('support_cases')->where('id', $c->case_id)->update(['agent_id' => $up['agent_id']]);
                DB::table('support_cases')->where('id', $c->case_id)->whereNull('first_reply_at')->update(['first_reply_at' => now()]);
            }
            DB::table('support_chats')->where('id', $chat)->update($up + ['last_id' => $id]);
            if ($side === 'visitor' && $c->state === 'bot' && $m['kind'] !== 'text') {
                SupportBot::human($chat);
            }
            if ($new && ! $bot && self::away($s = self::settings())) {
                self::add($chat, 'system', ['kind' => 'text', 'body' => $s['away']]);
            }

            return DB::table('support_messages')->find($id);
        });
    }

    /** Messages as both screens need them. A visitor sees only the first name of a member of the team. */
    public static function out($rows, bool $desk): array
    {
        $bot = $rows->contains('side', 'bot') ? self::settings()['bot_name'] : null;
        $names = DB::table('users')->whereIn('id', $rows->where('side', 'agent')->pluck('user_id')->unique())->pluck('name', 'id');

        return $rows->map(fn ($m) => ['id' => (int) $m->id, 'side' => $m->side, 'kind' => $m->kind, 'text' => $m->body, 'url' => $m->file_id ? "/chat/file/$m->file_id" : null, 'seconds' => $m->seconds === null ? null : (int) $m->seconds, 'key' => $m->key,
            'at' => strtotime($m->created_at) * 1000, 'by' => $m->side === 'agent' ? ($desk ? $names[$m->user_id] ?? '' : Str::before($names[$m->user_id] ?? '', ' ')) : ($m->side === 'bot' ? $bot : null)] + ($m->extra ? json_decode($m->extra, true) : []))->values()->all();
    }

    public static function messages(int $chat, ?int $after, ?int $before = null)
    {
        $q = DB::table('support_messages')->where('chat_id', $chat);
        if ($after) {
            return $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        }

        return $q->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    public static function typing(?string $at): bool
    {
        return $at !== null && strtotime($at) >= time() - self::TYPING;
    }

    /** For requests that come every second or two: the session is not written, so a notice meant for the next page is not used up. */
    public static function quiet(): void
    {
        session()->setHandler(new \Illuminate\Session\NullSessionHandler);
    }

    // ---- Requests of the visitor --------------------------------------------------------------------------------

    private static function state(?object $c, array $s): array
    {
        $case = $c ? DB::table('support_cases')->find($c->case_id) : null;

        return self::status($s) + ['chat' => $c ? ['state' => $c->state, 'got' => (int) $c->agent_got, 'read' => (int) $c->agent_read, 'seen' => (int) $c->visitor_read, 'typing' => self::typing($c->agent_typing),
            'agent' => $c->agent_id && $c->state === 'open' ? Str::before((string) DB::table('users')->where('id', $c->agent_id)->value('name'), ' ') : null,
            'rate' => $c->state === 'closed' && $case && $case->first_reply_at && $case->rating === null] : null];
    }

    public function page()
    {
        $s = self::settings();
        if (auth()->check() && ! Impersonation::active() && Ops::can('support.answer')) {
            return redirect('/support');
        }

        return view('support.page', ['s' => $s, 'open' => $s['enabled'] && ($s['guests'] || auth()->check()) && ! Impersonation::active()]);
    }

    public function boot()
    {
        $s = self::ready();
        $c = self::mine();
        $rows = $c ? self::messages($c->id, null) : collect();

        return response()->json(['csrf' => csrf_token(), 'title' => $s['title'], 'team' => $s['team'], 'greeting' => $s['greeting'], 'topics' => $s['topics'], 'voice' => $s['voice_seconds'], 'bot' => $s['bot'] ? $s['bot_name'] : null, 'ai' => $s['bot'] && SupportBot::ai(auth()->check() && (Ops::me()->kind ?? '') === 'learner'), 'name' => auth()->user()?->name, 'guest' => ! auth()->check(),
            'messages' => self::out($rows, false), 'more' => $rows->count() === self::PAGE] + self::state($c, $s));
    }

    public function send(Request $r)
    {
        $s = self::ready();
        $m = self::read($r, $s);
        $c = self::mine();
        $d = $r->validate(['topic' => 'nullable|string|max:80'] + ($c || auth()->check() ? [] : ['name' => 'required|string|min:2|max:60', 'contact' => 'nullable|string|max:120']));
        $c ??= self::start($d);
        $sent = self::post($c->id, 'visitor', $r, $m, in_array($d['topic'] ?? null, $s['topics'], true) ? $d['topic'] : null);

        return response()->json(['message' => self::out(collect([$sent]), false)[0]] + self::state(DB::table('support_chats')->find($c->id), $s));
    }

    /** Asked every second or two while the chat is open: new messages, ticks, typing and who is online. */
    public function sync(Request $r)
    {
        $s = self::ready();
        self::quiet();
        $c = self::mine();
        if (! $c) {
            return response()->json(['gone' => true, 'messages' => []] + self::state(null, $s));
        }
        SupportBot::rescue($c);
        $d = $r->validate(['after' => 'nullable|integer|min:0', 'read' => 'boolean', 'typing' => 'boolean']);
        $rows = self::messages($c->id, $d['after'] ?? null);
        $last = (int) ($rows->last()->id ?? $c->last_id);
        $up = [];
        $last > $c->visitor_got && $up['visitor_got'] = $last;
        ($d['read'] ?? false) && $last > $c->visitor_read && $up['visitor_read'] = $last;
        ($d['typing'] ?? false) && $up['visitor_typing'] = now();
        (! $c->visitor_seen || strtotime($c->visitor_seen) < time() - 20) && $up['visitor_seen'] = now();
        $up && DB::table('support_chats')->where('id', $c->id)->update($up);
        $c = (object) array_merge((array) $c, $up);

        return response()->json(['messages' => self::out($rows, false), 'unread' => DB::table('support_messages')->where('chat_id', $c->id)->where('side', '<>', 'visitor')->where('id', '>', $c->visitor_read)->count()] + self::state($c, $s));
    }

    public function older(Request $r)
    {
        self::ready();
        $c = self::mine();
        abort_unless($c, 404);
        $rows = self::messages($c->id, null, (int) $r->validate(['before' => 'required|integer|min:1'])['before']);

        return response()->json(['messages' => self::out($rows, false), 'more' => $rows->count() === self::PAGE]);
    }

    public function rate(Request $r)
    {
        self::ready();
        $d = $r->validate(['stars' => 'required|integer|min:1|max:5', 'note' => 'nullable|string|max:500']);
        $c = self::mine();
        abort_unless($c && $c->state === 'closed', 403);
        DB::table('support_cases')->where('id', $c->case_id)->whereNull('rating')->update(['rating' => $d['stars'], 'note' => $d['note'] ?? null]);

        return response()->json(['ok' => true]);
    }

    /** A guest on a shared computer leaves: the thread stays with the team, the device forgets it. */
    public function leave()
    {
        $c = self::mine();
        abort_unless($c && ! auth()->check(), 403);
        DB::table('support_chats')->where('id', $c->id)->update(['guest' => null]);
        Cookie::queue(Cookie::forget(self::COOKIE));

        return response()->json(['ok' => true]);
    }

    public function file(string $id)
    {
        $f = PrivateFiles::find($id, self::PURPOSE);
        $chat = (int) DB::table('support_messages')->where('file_id', $id)->value('chat_id');
        $mine = self::mine();
        abort_unless($chat && (($mine && (int) $mine->id === $chat) || (auth()->check() && ! Impersonation::active() && Ops::can('support.answer'))), 403);

        if (str_starts_with($f->mime, 'image/')) {
            return PrivateFiles::send($f);
        }

        // A file response answers range requests, which iPhones need to play sound.
        $path = tempnam(sys_get_temp_dir(), 'chat');
        file_put_contents($path, PrivateFiles::bytes($f->id));

        return response()->file($path, ['Content-Type' => $f->mime, 'Content-Disposition' => ($f->mime === 'application/pdf' ? 'attachment' : 'inline').'; filename="'.$f->name.'"', 'X-Content-Type-Options' => 'nosniff'])->deleteFileAfterSend(true);
    }
}
