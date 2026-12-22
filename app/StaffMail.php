<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Messages typed by the Board for staff (owner request, 20 December 2026): to all staff, to a group, or to people chosen
 * by name. Every member of staff finds the message in the portal under "Messages"; those with an email address that
 * works also get it there (App\Mailer). Steps: write, look at it and send a test, send.
 *
 * Who: mail.send, for the staff of the officer's own offices and schools. mail.manage at headquarters: the sender, the
 * automatic emails and corrections of Board addresses.
 */
class StaffMail
{
    const PEOPLE = 300; // chosen by name in one message

    const PLACES = ['hq' => 'SUBEB headquarters', 'offices' => 'All LGEA offices', 'schools' => 'All schools'];

    const WORK = ['teaching' => 'Teaching staff only', 'other' => 'Non-teaching staff only', 'heads' => 'Head teachers only'];

    public function __construct(private Education $e) {}

    // ---- Who gets it ------------------------------------------------------------------------------------------

    /** Staff now at work in the places of this officer. */
    private function staff()
    {
        return DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->join('units as u', 'u.id', 'h.unit_id')
            ->where(['p.kind' => 'staff', 'u.active' => 1])->whereNull('p.archived_at')->whereIn('h.unit_id', $this->e->units('mail.send')->select('units.id'));
    }

    /** The people of an audience: ['to' => all|group|people, 'place', 'department', 'work', 'people' => [ids]]. */
    private function receivers(array $a)
    {
        $q = $this->staff();
        if ($a['to'] === 'people') {
            return $q->whereIn('p.id', $a['people'] ?? []);
        }
        if ($a['to'] === 'all') {
            return $q;
        }
        [$kind, $id] = array_pad(explode(':', $a['place'] ?? ''), 2, null);
        match ($kind) {
            'hq' => $q->where('u.kind', 'hq'), 'offices' => $q->where('u.kind', 'lgea'), 'schools' => $q->where('u.kind', 'school'), 'unit' => $q->where('u.id', (int) $id),
            'area' => $q->where(fn ($q) => $q->where('u.id', (int) $id)->orWhere('u.parent_id', (int) $id)), default => null,
        };
        if (! empty($a['department'])) {
            $q->whereIn('h.department', DB::table('catalog')->whereIn('type', ['subeb_department', 'lgea_department'])->where('name', $a['department'])->select('id'));
        }
        if (! empty($a['work'])) {
            $q->join('appointments as x', fn ($j) => $j->on('x.person_id', 'p.id')->where('x.current', 1));
            $a['work'] === 'heads' ? $q->whereIn('x.designation', DB::table('catalog')->where('code', StaffLists::HEAD)->select('id'))
                : $q->whereIn('x.work', DB::table('catalog')->where(['type' => 'work', 'eligible' => $a['work'] === 'teaching' ? 1 : 0])->select('id'));
        }

        return $q;
    }

    /** Addresses that really receive email. Made-up staff never get one at a Board address. */
    private function addresses($receivers)
    {
        return DB::table('staff_emails as s')->join('people as q', 'q.id', 's.person_id')->whereIn('s.person_id', $receivers->select('p.id'))->where('s.current', 1)
            ->where(fn ($q) => $q->where('s.kind', 'own')->when(Mailer::live(), fn ($q) => $q->orWhere(fn ($q) => $q->where('s.kind', 'board')->where(fn ($q) => $q->whereNull('q.extra')->orWhere('q.extra', 'not like', '%"sample":true%')))));
    }

    private function count(array $a): array
    {
        $to = $this->addresses($this->receivers($a));

        return ['people' => $this->receivers($a)->count('p.id'), 'reached' => (clone $to)->distinct()->count('s.person_id'), 'emails' => $to->count()];
    }

    /** "All staff", "Lafia LGEA and its schools, Teaching staff only", "Musa Bello and 2 others". */
    public static function words(array $a): string
    {
        if ($a['to'] === 'all') {
            return 'All staff';
        }
        if ($a['to'] === 'people') {
            $n = count($a['people'] ?? []);
            $first = DB::table('people')->where('id', $a['people'][0] ?? 0)->first(['first_name', 'surname']);

            return $first ? "$first->first_name $first->surname".($n > 1 ? ' and '.($n - 1).' '.Str::plural('other', $n - 1) : '') : 'Nobody chosen yet';
        }
        [$kind, $id] = array_pad(explode(':', $a['place'] ?? ''), 2, null);
        $name = $id ? DB::table('units')->where('id', $id)->value('name').($kind === 'area' ? ' and its schools' : '') : (self::PLACES[$kind] ?? 'All offices and schools');

        return implode(', ', array_filter([$name, $a['department'] ?? null, self::WORK[$a['work'] ?? ''] ?? null]));
    }

    /** What the marks in a text become, for each person. */
    public static function marks(array $people): array
    {
        return DB::table('people as p')->leftJoin('staff_emails as s', fn ($j) => $j->on('s.person_id', 'p.id')->where(['s.kind' => 'board', 's.current' => 1]))->whereIn('p.id', array_filter($people))->get(['p.id', 'p.first_name', 'p.surname', 'p.identifier', 's.address'])
            ->mapWithKeys(fn ($p) => [$p->id => ['name' => trim("$p->first_name $p->surname"), 'first_name' => (string) $p->first_name, 'user_id' => $p->identifier, 'board_email' => $p->address ?? '']])->all();
    }

    private static function fill(string $html, array $marks): string
    {
        return preg_replace_callback('/\{('.implode('|', array_keys(Mailer::MARKS)).')\}/', fn ($m) => e($marks[$m[1]] ?? ''), $html);
    }

    /** The marks of the officer who writes, for a preview. */
    private static function mine(): array
    {
        $me = Ops::me();
        $own = $me && $me->kind === 'staff' ? self::marks([$me->id])[$me->id] : [];

        return $own + ['name' => auth()->user()->name, 'first_name' => Str::before(auth()->user()->name, ' '), 'user_id' => auth()->user()->username ?? 'STF/2026/HQ/00001', 'board_email' => 'first.surname@'.StaffEmail::domain()];
    }

    private function allow(): int
    {
        $unit = Scope::home('mail.send');
        abort_unless($unit, 403);

        return (int) $unit;
    }

    private function listed()
    {
        return DB::table('mails as m')->join('users as o', 'o.id', 'm.officer')->whereIn('m.unit_id', $this->e->units('mail.send')->select('units.id'))->where(fn ($q) => $q->where('m.state', 'sent')->orWhere('m.officer', auth()->id()));
    }

    /** A message this officer may open: a draft of their own, or one sent by the offices they are responsible for. */
    private function find(int $id): object
    {
        $this->allow();
        $m = $this->listed()->where('m.id', $id)->first(['m.*', 'o.name as writer']);
        abort_unless($m, 404);
        $m->audience = json_decode($m->audience, true);

        return $m;
    }

    // ---- Writing ----------------------------------------------------------------------------------------------

    public function index()
    {
        $this->allow();
        $sends = fn (array $states) => DB::table('mail_sends')->whereColumn('mail_id', 'm.id')->whereIn('state', $states)->selectRaw('count(*)');
        $rows = $this->listed()->select('m.id', 'm.subject', 'm.audience', 'm.state', 'm.people', 'm.sent_at', 'm.updated_at', 'o.name as writer')
            ->selectSub(DB::table('mail_receipts')->whereColumn('mail_id', 'm.id')->whereNotNull('read_at')->selectRaw('count(*)'), 'opened')
            ->selectSub($sends(['sent']), 'emailed')->selectSub($sends(['waiting', 'sending']), 'waiting')->selectSub($sends(['failed']), 'failed')
            ->orderByRaw("m.state = 'draft' desc")->orderByDesc('m.id')->paginate(25);

        return view('mail.index', ['rows' => $rows, 'ready' => Mailer::ready(), 'manage' => Ops::root('mail.manage')]);
    }

    public function write(Request $r, ?int $id = null)
    {
        $this->allow();
        $m = $id ? $this->find($id) : null;
        $units = $this->e->units('mail.send')->whereIn('units.kind', ['hq', 'lgea', 'school'])->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('units.name')->get(['units.id', 'units.name', 'units.kind', 'l.name as lgea']);
        $a = $m->audience ?? ($r->filled('person') ? ['to' => 'people', 'people' => [$r->integer('person')]] : ['to' => 'all']);
        $ids = array_slice((array) old('people', $a['people'] ?? []), 0, self::PEOPLE);

        // A sent message opens as a new one with the same words.
        return view('mail.write', ['m' => $m?->state === 'sent' ? null : $m, 'subject' => $m->subject ?? '', 'body' => $m->body ?? '', 'a' => $a, 'units' => $units,
            'departments' => DB::table('catalog')->whereIn('type', ['subeb_department', 'lgea_department'])->where('active', 1)->orderBy('name')->distinct()->pluck('name'),
            'chosen' => $this->staff()->whereIn('p.id', $ids)->orderBy('p.surname')->get(['p.id', 'p.first_name', 'p.surname', 'u.name as place']), 'starts' => self::starts()]);
    }

    /** Ready layouts to begin with. */
    private static function starts(): array
    {
        $sign = '<p>Thank you.</p><p><strong>[Your name]</strong><br>[Your office]</p>';
        $facts = fn (array $x) => '<table><tbody>'.implode('', array_map(fn ($k, $v) => "<tr><td><strong>$k</strong></td><td>$v</td></tr>", array_keys($x), $x)).'</tbody></table>';

        return [
            'Announcement' => '<h2>[Headline]</h2><p>Dear {name},</p><p>[Say the most important thing first, in one or two sentences.]</p><p>[Then the details.]</p>'.$sign,
            'Meeting' => '<h2>Invitation to a meeting</h2><p>Dear {name},</p><p>You are invited to a meeting about [subject].</p>'.$facts(['Date' => '[Day and date]', 'Time' => '[Time]', 'Place' => '[Place]', 'Bring with you' => '[Papers]']).'<p>Please come on time.</p>'.$sign,
            'Circular' => '<p><strong>Ref:</strong> [Number]<br><strong>Date:</strong> [Date]</p><h2>[Subject of the circular]</h2><p>All staff are informed that:</p><ol><li>[First point]</li><li>[Second point]</li><li>[Third point]</li></ol><p>This takes effect from [date].</p>'.$sign,
            'Reminder' => '<h2>Reminder: [subject]</h2><p>Dear {name},</p><p>Please remember to [what to do] before <strong>[date]</strong>.</p><blockquote>[What happens when it is late]</blockquote>'.$sign,
        ];
    }

    /** Staff found by name or user ID, for the "chosen staff" box. */
    public function people(Request $r)
    {
        $this->allow();
        $q = $this->staff();
        foreach (preg_split('/\s+/', trim($r->validate(['q' => 'required|string|min:2|max:80'])['q']), 4) as $w) {
            $like = '%'.addcslashes($w, '%_\\').'%';
            $q->where(fn ($q) => $q->where('p.first_name', 'like', $like)->orWhere('p.middle_name', 'like', $like)->orWhere('p.surname', 'like', $like)->orWhere('p.identifier', 'like', $like));
        }

        return response()->json($q->orderBy('p.surname')->orderBy('p.first_name')->limit(12)->get(['p.id', 'p.first_name', 'p.surname', 'p.identifier', 'u.name as place'])->map(fn ($p) => ['id' => $p->id, 'name' => "$p->first_name $p->surname", 'about' => "$p->identifier, $p->place"]));
    }

    public function save(Request $r)
    {
        $unit = $this->allow();
        $d = $r->validate(['id' => 'nullable|integer', 'subject' => 'required|string|max:150', 'body' => 'required|string|max:400000', 'to' => 'required|in:all,group,people', 'place' => ['nullable', 'regex:/^(hq|offices|schools|(unit|area):\d{1,18})$/D'],
            'department' => 'nullable|string|max:160', 'work' => 'nullable|in:'.implode(',', array_keys(self::WORK)), 'people' => 'nullable|array|max:'.self::PEOPLE, 'people.*' => 'integer|distinct', 'next' => 'nullable|in:draft,look'],
            ['subject.required' => 'Write the subject.', 'body.required' => 'Write the message.', 'people.max' => 'Choose at most '.self::PEOPLE.' people. Use a group for more.']);
        $body = Mailer::clean($d['body']);
        $this->e->check(RichText::plain($body) !== '' || Mailer::pictures($body), 'Write the message.');
        $a = match ($d['to']) {
            'all' => ['to' => 'all'], 'people' => ['to' => 'people', 'people' => $this->staff()->whereIn('p.id', $d['people'] ?? [])->pluck('p.id')->all()],
            default => ['to' => 'group'] + array_filter(['place' => $d['place'] ?? null, 'department' => $d['department'] ?? null, 'work' => $d['work'] ?? null]),
        };
        $this->e->check($a['to'] !== 'people' || $a['people'], 'Choose at least one member of staff.');
        $this->e->check($a['to'] !== 'group' || count($a) > 1, 'Choose the group: a place, a department or the kind of staff.');
        $row = ['subject' => trim($d['subject']), 'body' => $body, 'audience' => json_encode($a), 'updated_at' => now()];
        if (! empty($d['id'])) {
            $m = $this->find((int) $d['id']);
            abort_unless($m->state === 'draft', 409);
            DB::table('mails')->where(['id' => $id = $m->id, 'state' => 'draft'])->update($row);
        } else {
            $id = DB::table('mails')->insertGetId($row + ['unit_id' => $unit, 'state' => 'draft', 'officer' => auth()->id(), 'created_at' => now()]);
        }

        return ($d['next'] ?? 'look') === 'draft' ? redirect("/mail/write/$id")->with('status', 'Draft saved.') : redirect("/mail/$id");
    }

    /** The email as it will look, from the page where it is being written. */
    public function preview(Request $r)
    {
        $this->allow();
        $d = $r->validate(['subject' => 'nullable|string|max:150', 'body' => 'nullable|string|max:400000']);

        return $this->framed($d['subject'] ?? '', Mailer::clean($d['body'] ?? '') ?: '<p>Your message appears here.</p>', self::mine());
    }

    private function framed(string $subject, string $body, array $marks)
    {
        return response(Mailer::frame($subject, self::fill($body, $marks)));
    }

    public function image(Request $r)
    {
        $this->allow();
        $r->validate(['image' => 'required|file|max:8192'], ['image.max' => 'The picture is larger than 8 MB.', 'image.uploaded' => 'The picture could not be uploaded. Try a smaller one.']);
        $bytes = (string) file_get_contents($r->file('image')->getRealPath());
        $info = @getimagesizefromstring($bytes);
        $this->e->check($info && in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true) && $info[0] * $info[1] <= 40000000, 'Use a JPG, PNG, WebP or GIF picture.');
        $jpeg = $info['mime'] === 'image/jpeg';
        try {
            // Drawn again: smaller to send, and nothing hidden in the file survives.
            $image = \Intervention\Image\ImageManager::gd()->read($bytes)->scaleDown(1200, 1600);
            $out = (string) ($jpeg ? $image->toJpeg(82) : $image->toPng());
        } catch (\Throwable) {
            $this->e->check(false, 'The picture could not be opened.');
        }
        $id = (string) Str::uuid();
        abort_unless(Images::put("mail/$id", $out), 500);
        DB::table('mail_images')->insert(['id' => $id, 'mime' => $jpeg ? 'image/jpeg' : 'image/png', 'officer' => auth()->id(), 'created_at' => now()]);

        return response()->json(['url' => "/mail-media/$id"]);
    }

    /** Pictures and the logo, open to mail programs, which cannot sign in. The addresses cannot be guessed. */
    public function media(string $name)
    {
        if (str_starts_with($name, 'logo-')) {
            [$mime, $bytes] = ['image/png', Mailer::logo(substr($name, 5, 36))];
        } else {
            $mime = DB::table('mail_images')->where('id', $name)->value('mime');
            $bytes = $mime ? Images::get("mail/$name") : null;
        }
        abort_unless($bytes, 404);

        return response($bytes, 200, ['Content-Type' => $mime]);
    }

    // ---- Looking and sending ----------------------------------------------------------------------------------

    public function show(int $id)
    {
        $m = $this->find($id);
        $sends = fn () => DB::table('mail_sends as x')->where('x.mail_id', $id);

        return view('mail.show', ['m' => $m, 'to' => self::words($m->audience), 'n' => $m->state === 'draft' ? $this->count($m->audience) : null, 'ready' => Mailer::ready(), 'manage' => Ops::root('mail.manage'), 'mine' => StaffEmail::reach((int) auth()->id())[0] ?? '',
            'states' => $sends()->groupBy('x.state')->selectRaw('x.state, count(*) as n')->pluck('n', 'state'), 'opened' => DB::table('mail_receipts')->where('mail_id', $id)->whereNotNull('read_at')->count(),
            'failed' => $sends()->leftJoin('people as p', 'p.id', 'x.person_id')->where('x.state', 'failed')->orderBy('x.id')->limit(50)->get(['p.first_name', 'p.surname', 'x.address', 'x.reason'])]);
    }

    public function view(int $id)
    {
        $m = $this->find($id);
        $a = $m->audience;
        // One chosen person: the preview shows the email with that person's name.
        $marks = $a['to'] === 'people' && count($a['people']) === 1 ? (self::marks($a['people'])[$a['people'][0]] ?? self::mine()) : self::mine();

        return $this->framed($m->subject, $m->body, $marks);
    }

    public function act(Request $r, int $id)
    {
        $m = $this->find($id);
        $action = $r->validate(['action' => 'required|in:test,send,more,again,delete'])['action'];
        Impersonation::guard('mail.send');
        if ($action === 'delete') {
            abort_unless($m->state === 'draft', 409);
            DB::table('mails')->where(['id' => $id, 'state' => 'draft'])->delete();

            return redirect('/mail')->with('status', 'Draft deleted.');
        }
        if ($action === 'test') {
            $to = strtolower($r->validate(['address' => 'required|email|max:190'], ['address.required' => 'Write the email address for the test.'])['address']);
            $this->e->check(Mailer::ready(), 'Brevo is not set up yet, so no test can be sent.');
            $wrong = Mailer::test($m->subject, $m->body, $to, self::mine());
            $this->e->check(! $wrong, (string) $wrong);
            Registry::audit('mail.test', ['mail' => $id]);

            return back()->with('status', "A test was sent to $to.");
        }
        if ($action === 'send') {
            $n = DB::transaction(fn () => $this->release($id));
            $why = Mailer::pump($id, 15);

            return redirect("/mail/$id")->with('status', 'Sent to '.number_format($n).' staff.')->with('why', DB::table('mail_sends')->where('mail_id', $id)->exists() ? $why : null);
        }
        abort_unless($m->state === 'sent', 409);
        if ($action === 'again') {
            $this->e->check(Mailer::ready(), 'Brevo is not set up yet.');
            DB::table('mail_sends')->where(['mail_id' => $id, 'state' => 'failed'])->update(['state' => 'waiting', 'reason' => null, 'created_at' => now()]);
            Registry::audit('mail.again', ['mail' => $id]);
        }
        $why = Mailer::pump($id, 15);
        $left = DB::table('mail_sends')->where('mail_id', $id)->whereIn('state', ['waiting', 'sending'])->count();

        return $r->expectsJson() ? response()->json(['left' => $left, 'why' => $why]) : redirect("/mail/$id")->with('why', $why);
    }

    /** Puts the message in everybody's inbox and lists the emails to send. Once only. */
    private function release(int $id): int
    {
        $m = DB::table('mails')->lockForUpdate()->find($id);
        $this->e->check($m && $m->state === 'draft', 'This message was sent already.');
        $a = json_decode($m->audience, true);
        $people = $this->receivers($a)->pluck('p.id')->unique()->values();
        $this->e->check($people->isNotEmpty(), 'Nobody is in this group now. Change who gets it.');
        $people->chunk(1000)->each(fn ($part) => DB::table('mail_receipts')->insert($part->map(fn ($p) => ['mail_id' => $id, 'person_id' => $p])->values()->all()));
        $state = Mailer::ready() ? ['state' => 'waiting', 'reason' => null] : ['state' => 'failed', 'reason' => 'Brevo was not set up yet.'];
        $this->addresses($this->receivers($a))->orderBy('s.id')->get(['s.person_id', 's.address'])->filter(fn ($s) => StaffEmail::real($s->address))->chunk(1000)
            ->each(fn ($part) => DB::table('mail_sends')->insert($part->map(fn ($s) => ['mail_id' => $id, 'person_id' => $s->person_id, 'address' => $s->address, 'created_at' => now()] + $state)->values()->all()));
        DB::table('mails')->where('id', $id)->update(['state' => 'sent', 'people' => $people->count(), 'sent_at' => now()]);
        Registry::audit('mail.sent', ['mail' => $id, 'audience' => $a, 'people' => $people->count()]);

        return $people->count();
    }

    // ---- Settings ---------------------------------------------------------------------------------------------

    public function settings(Request $r)
    {
        abort_unless(Ops::root('mail.manage'), 403);
        if ($r->isMethod('post')) {
            Impersonation::guard('mail.settings');
            $rules = ['sender_name' => 'required|string|max:60', 'sender_address' => 'nullable|email|max:190', 'reply_to' => 'nullable|email|max:190', 'domain' => ['required', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,20}$/D'], 'rights' => 'required|string|max:600', 'live' => 'boolean'];
            foreach (array_keys(Mailer::AUTO) as $code) {
                $rules += [$code.'_subject' => 'required|string|max:150', $code.'_body' => 'required|string|max:4000', $code.'_on' => 'boolean'];
            }
            $d = $r->validate($rules, ['domain.regex' => 'Write the domain like nsubeb.com, in small letters.']);
            $values = ['live' => $r->boolean('live') ? '1' : '0', 'sender_address' => strtolower($d['sender_address'] ?? ''), 'reply_to' => strtolower($d['reply_to'] ?? ''), 'sender_name' => $d['sender_name'], 'domain' => $d['domain'], 'rights' => str_replace("\r\n", "\n", $d['rights'])];
            foreach (array_keys(Mailer::AUTO) as $code) {
                // The forgotten-password email cannot be switched off.
                $values += ["$code.subject" => $d[$code.'_subject'], "$code.body" => str_replace("\r\n", "\n", $d[$code.'_body']), "$code.on" => $r->boolean($code.'_on') || $code === 'reset' ? '1' : '0'];
            }
            DB::transaction(fn () => Mailer::save($values));

            return redirect('/mail/settings')->with('status', 'Email settings saved.');
        }

        return view('mail.settings', ['key' => config('brevo.key') !== '']);
    }

    /** An automatic email with made-up details, as it will look. */
    public function sample(string $code)
    {
        abort_unless(Ops::root('mail.manage') && isset(Mailer::AUTO[$code]), 403);
        $marks = self::mine() + ['minutes' => '60', 'time' => now('Africa/Lagos')->format('j F Y, g:i a')];

        return response(Mailer::frame(Mailer::setting("$code.subject"), Mailer::words($code, $marks), [Mailer::AUTO[$code][2], url('/login')], Mailer::WHY));
    }

    // ---- The staff's own inbox --------------------------------------------------------------------------------

    private static function me(): object
    {
        $me = Ops::me();
        abort_unless($me && $me->kind === 'staff', 403);

        return $me;
    }

    public static function unread(): int
    {
        $me = auth()->check() ? Ops::me() : null;

        return $me && $me->kind === 'staff' ? DB::table('mail_receipts')->where('person_id', $me->id)->whereNull('read_at')->count() : 0;
    }

    public function inbox()
    {
        return view('mail.inbox', ['rows' => DB::table('mail_receipts as c')->join('mails as m', 'm.id', 'c.mail_id')->join('units as u', 'u.id', 'm.unit_id')->where('c.person_id', self::me()->id)
            ->orderByDesc('m.sent_at')->orderByDesc('m.id')->select('m.id', 'm.subject', 'm.body', 'm.sent_at', 'c.read_at', 'u.name as place')->paginate(20)]);
    }

    private static function received(int $id): object
    {
        $m = DB::table('mail_receipts as c')->join('mails as m', 'm.id', 'c.mail_id')->join('units as u', 'u.id', 'm.unit_id')->where(['c.person_id' => self::me()->id, 'm.id' => $id])->first(['m.*', 'u.name as place', 'c.read_at', 'c.id as receipt']);
        abort_unless($m, 404);

        return $m;
    }

    public function read(int $id)
    {
        $m = self::received($id);
        // Somebody looking through this account has not read it for the person.
        $m->read_at || Impersonation::active() || DB::table('mail_receipts')->where('id', $m->receipt)->update(['read_at' => now()]);

        return view('mail.read', ['m' => $m]);
    }

    public function open(int $id)
    {
        $m = self::received($id);
        $me = self::me()->id;

        return $this->framed($m->subject, $m->body, self::marks([$me])[$me]);
    }
}
