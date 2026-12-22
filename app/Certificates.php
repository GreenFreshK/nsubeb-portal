<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Graduates and their certificates (owner request, 19 December 2026). A learner graduates when a promotion decision moves
 * them out of the last class of an education level: Primary 6 or JSS 3. Primary 6 graduates still go on to JSS 1, in the
 * same school or another one, with the same user ID; after JSS 3 basic education is complete.
 *
 * The certificate is made together with the decision. It keeps what was printed on the day, and a check code that is in
 * its QR code and its barcode. Anybody can check that code at /verify. A wrong certificate is replaced by a new one or
 * cancelled, never changed, so a printed copy always shows its true state.
 */
class Certificates
{
    const FAMILY = 'certificate';

    const RIGHT = 'references.manage';

    const SHARED = 'certificate:board';

    const STATES = ['next' => 'Went on to the next school', 'waiting' => 'Not in the next school yet', 'complete' => 'Basic education complete'];

    const PAGE = 50;

    // No 0, 1, I, L or O, which are easily mixed up.
    private const LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function __construct(private Education $e) {}

    // ---- Graduating classes and settings ----------------------------------------------------------------------

    private static function usual(object $education): array
    {
        $base = ['on' => true, 'title' => 'Certificate of Graduation', 'school_title' => 'Head Teacher', 'theme' => 'green', 'letters' => 'PRI', 'stage' => 'Primary Education',
            'statement' => 'has completed Primary Education in the {session} session and is ready for Junior Secondary School.'];

        return match ($education->code) {
            'education-primary' => $base,
            'education-junior-secondary' => ['school_title' => 'Principal', 'theme' => 'navy', 'letters' => 'JSS', 'stage' => 'Basic Education',
                'statement' => 'has completed Junior Secondary Education in the {session} session, and with it the full course of Basic Education.'] + $base,
            default => ['on' => false, 'theme' => 'wine', 'letters' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $education->name).'XXX', 0, 3)), 'stage' => $education->name, 'statement' => "has completed $education->name in the {session} session."] + $base,
        };
    }

    private static function stored(string $code): array
    {
        $row = Ops::definition(self::FAMILY, Standards::hq(), $code);

        return $row ? json_decode($row->body, true) : [];
    }

    /** The settings of one education level, with what the whole board shares. */
    public static function settings(object $education): array
    {
        return self::stored(self::FAMILY.':'.$education->code) + self::usual($education) + self::board();
    }

    public static function board(): array
    {
        return self::stored(self::SHARED) + ['signer' => '', 'signer_title' => Branding::current()['signatory'] ?: 'Executive Chairman', 'signature' => null];
    }

    /** The education level that ends with this class, or null: the next class belongs to another level, or there is none. */
    public static function ending(int $level): ?object
    {
        $education = DB::table('catalog')->where('type', 'education')->find(DB::table('catalog')->where('id', $level)->value('parent_id'));
        $same = $education && DB::table('catalog as g')->join('catalog as l', 'l.id', 'g.target_id')->where(['g.type' => 'progression', 'g.active' => 1, 'g.parent_id' => $level, 'l.parent_id' => $education->id])->exists();

        return $same ? null : $education;
    }

    /** Level id => whether nothing follows it, for the last classes of the levels that give a certificate. */
    private static function classes(): array
    {
        $out = [];
        foreach (DB::table('catalog as l')->join('catalog as e', 'e.id', 'l.parent_id')->where(['l.type' => 'level', 'e.type' => 'education'])->pluck('l.id') as $level) {
            $education = self::ending((int) $level);
            if ($education && self::settings($education)['on']) {
                $out[(int) $level] = ! DB::table('catalog')->where(['type' => 'progression', 'active' => 1, 'parent_id' => $level])->whereNotNull('target_id')->exists();
            }
        }

        return $out;
    }

    // ---- Making certificates ----------------------------------------------------------------------------------

    /** The certificate of a decision that was carried out, when it is a graduation. */
    public static function issue(int $promotion): ?int
    {
        $m = DB::table('promotions')->find($promotion);
        if (! $m || $m->state !== 'done' || ! $m->live || ! in_array($m->outcome, ['completed', 'promoted'], true)) {
            return null;
        }
        $education = self::ending((int) $m->from_level);
        if (! $education || ! ($set = self::settings($education))['on']) {
            return null;
        }
        if (DB::table('certificates')->where(['person_id' => $m->person_id, 'education' => $education->id, 'live' => 1])->exists()) {
            return null;
        }

        return self::make($m, $education, $set);
    }

    private static function make(object $m, object $education, array $set): int
    {
        // One count for the state and the year, so numbers follow each other without gaps.
        DB::table('catalog')->where('id', $education->id)->lockForUpdate()->first();
        $p = DB::table('people')->find($m->person_id);
        $school = DB::table('units as u')->leftJoin('units as o', 'o.id', 'u.parent_id')->where('u.id', $m->unit_id)->first(['u.id', 'u.name', 'o.name as lgea']);
        $session = DB::table('catalog')->find($m->from_session);
        $brand = Branding::current(Standards::hq());
        $head = DB::table('postings as h')->join('people as p', 'p.id', 'h.person_id')->join('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->join('catalog as d', 'd.id', 'a.designation')
            ->where(['h.unit_id' => $school->id, 'h.current' => 1, 'd.code' => 'designation-head-teacher'])->whereNull('p.archived_at')->orderBy('h.id')->first(['p.first_name', 'p.middle_name', 'p.surname']);
        $full = fn ($x) => trim(preg_replace('/\s+/', ' ', "$x->first_name $x->middle_name $x->surname"));
        $prefix = (preg_replace('/[^A-Z0-9]/', '', strtoupper($brand['short_name'])) ?: 'BOARD').'/'.today()->year.'/'.$set['letters'].'/';
        $last = DB::table('certificates')->where('number', 'like', $prefix.'%')->max('number');
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (DB::table('certificates')->where('code_hash', hash('sha256', $code))->exists());
        $snapshot = ['board' => $brand['board_name'], 'logo' => $brand['logo'], 'title' => $set['title'], 'stage' => $set['stage'], 'name' => $full($p), 'school' => $school->name, 'lgea' => $school->lgea,
            'statement' => str_replace(['{session}', '{school}'], [$session->name, $school->name], $set['statement']), 'identifier' => $p->identifier, 'school_signer' => $head ? $full($head) : '', 'school_title' => $set['school_title'],
            'signer' => $set['signer'], 'signer_title' => $set['signer_title'], 'signature' => $set['signature'], 'session' => $session->name, 'year' => preg_match('/(\d{4})\D*$/', $session->name, $y) ? $y[1] : (string) today()->year,
            'date' => today()->format('j F Y'), 'theme' => $set['theme'], 'sample' => (bool) (json_decode((string) $p->extra, true)['sample'] ?? false)];
        $id = (int) DB::table('certificates')->insertGetId(['number' => $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT), 'person_id' => $p->id, 'unit_id' => $school->id, 'education' => $education->id,
            'session' => $session->id, 'promotion_id' => $m->id, 'code_hash' => hash('sha256', $code), 'code' => Crypt::encryptString($code), 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'issued_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('certificate.issued', ['id' => $id, 'person' => $p->id, 'unit' => $school->id]);

        return $id;
    }

    private static function end(object $c, string $state, ?string $reason, ?int $by = null): void
    {
        DB::table('certificates')->where('id', $c->id)->update(['state' => $state, 'live' => null, 'reason' => $reason, 'replaced_by' => $by, 'updated_at' => now()]);
        Registry::audit('certificate.'.$state, ['id' => $c->id, 'person' => $c->person_id, 'reason' => $reason]);
    }

    /** A graduation that is taken back takes its certificate with it. */
    public static function withdraw(int $promotion): void
    {
        foreach (DB::table('certificates')->where(['promotion_id' => $promotion, 'live' => 1])->lockForUpdate()->get() as $c) {
            self::end($c, 'cancelled', 'The graduation was taken back');
        }
    }

    // ---- Graduates --------------------------------------------------------------------------------------------

    private function graduates(array $f, array $classes)
    {
        $final = array_keys(array_filter($classes)) ?: [0];
        $marks = implode(',', $final);
        $state = "case when m.from_level in ($marks) then 'complete' when m.outcome = 'promoted' or m.accepted_at is not null then 'next' else 'waiting' end";

        return DB::table('promotions as m')->join('people as p', 'p.id', 'm.person_id')->join('units as u', 'u.id', 'm.unit_id')->leftJoin('units as o', 'o.id', 'u.parent_id')->join('catalog as s', 's.id', 'm.from_session')->join('catalog as l', 'l.id', 'm.from_level')
            ->leftJoin('certificates as c', 'c.id', DB::raw('(select max(x.id) from certificates x where x.promotion_id = m.id)'))->leftJoin('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1)->whereNull('e.closed_on'))->leftJoin('units as n', 'n.id', 'e.unit_id')
            ->where(['m.state' => 'done', 'm.live' => 1])->whereIn('m.outcome', ['completed', 'promoted'])->whereIn('m.from_level', array_keys($classes) ?: [0])->whereNull('p.archived_at')->whereIn('m.unit_id', $this->e->units('learner.enrol')->where('units.kind', 'school')->select('units.id'))
            ->when($f['school'] ?? null, fn ($q, $v) => $q->where('m.unit_id', $v))->when($f['session'] ?? null, fn ($q, $v) => $q->where('m.from_session', $v))->when($f['level'] ?? null, fn ($q, $v) => $q->where('m.from_level', $v))
            ->when($f['state'] ?? null, fn ($q, $v) => $q->whereRaw("($state) = ?", [$v]))
            ->when(trim((string) ($f['q'] ?? '')), fn ($q, $v) => $q->where(fn ($w) => collect(preg_split('/\s+/', $v))->each(fn ($word) => $w->whereRaw("concat_ws(' ', p.first_name, p.middle_name, p.surname, p.identifier, c.number) like ?", ['%'.addcslashes($word, '%_\\').'%']))))
            ->selectRaw("$state as step");
    }

    private static function filters(): array
    {
        return ['school' => 'nullable|integer', 'session' => 'nullable|integer', 'level' => 'nullable|integer', 'state' => 'nullable|in:'.implode(',', array_keys(self::STATES)), 'q' => 'nullable|string|max:80'];
    }

    public function index(Request $r)
    {
        $schools = $this->e->units('learner.enrol')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
        abort_if($schools->isEmpty(), 403);
        $f = $r->validate(self::filters());
        abort_if(($f['school'] ?? null) && ! $schools->contains('id', $f['school']), 403);
        $classes = self::classes();
        $all = DB::query()->fromSub($this->graduates(array_diff_key($f, ['state' => 1]), $classes)->addSelect('c.state as paper'), 'g')->selectRaw("count(*) as total, coalesce(sum(step = 'next'), 0) as next, coalesce(sum(step = 'waiting'), 0) as waiting, coalesce(sum(step = 'complete'), 0) as complete, coalesce(sum(paper is null), 0) as missing")->first();
        $rows = $this->graduates($f, $classes)->addSelect('m.id', 'm.person_id', 'p.first_name', 'p.middle_name', 'p.surname', 'p.identifier', 'u.name as school', 'o.name as lgea', 's.name as session', 'l.name as level', 'n.name as now_in', 'm.outcome', 'm.accepted_at', 'c.id as certificate', 'c.number', 'c.state as paper', 'c.reason')
            ->orderByDesc('s.name')->orderBy('u.name')->orderBy('p.surname')->orderBy('p.first_name')->orderBy('m.id')->simplePaginate(self::PAGE)->withQueryString();

        return view('graduates', ['schools' => $schools, 'f' => $f, 'counts' => $all, 'rows' => $rows, 'cancel' => Ops::root('promotion.approve'), 'design' => Ops::root(self::RIGHT),
            'sessions' => DB::table('catalog')->where('type', 'session')->whereIn('id', DB::table('promotions')->select('from_session'))->orderByDesc('name')->get(['id', 'name']), 'levels' => DB::table('catalog')->whereIn('id', array_keys($classes))->orderBy('position')->get(['id', 'name'])]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:missing,replace,cancel', 'id' => 'required_unless:action,missing|integer', 'reason' => 'required_if:action,cancel|nullable|string|min:5|max:200'], ['reason.required_if' => 'Write why the certificate is cancelled.']);
        $message = DB::transaction(function () use ($r, $d) {
            if ($d['action'] === 'missing') {
                // Those who graduated before certificates were switched on. A cancelled certificate is not made again here.
                $ids = $this->graduates($r->validate(self::filters()), self::classes())->whereNull('c.id')->orderBy('m.id')->limit(300)->select('m.id')->pluck('id');
                $n = $ids->map(fn ($id) => self::issue((int) $id))->filter()->count();

                return $n ? "$n ".Str::plural('certificate', $n).' made.' : 'Every graduate already has a certificate.';
            }
            $c = DB::table('certificates')->lockForUpdate()->find($d['id']);
            abort_unless($c, 404);
            $this->e->allow('learner.enrol', (int) $c->unit_id);
            $name = json_decode($c->snapshot, true)['name'];
            if ($d['action'] === 'cancel') {
                abort_unless(Ops::root('promotion.approve'), 403);
                $this->e->check($c->live, 'This certificate is no longer valid already.');
                self::end($c, 'cancelled', trim($d['reason']));

                return "The certificate of $name is cancelled. Anybody who checks it will see that.";
            }
            $m = DB::table('promotions')->where(['state' => 'done', 'live' => 1])->find($c->promotion_id);
            $this->e->check($m, 'The graduation was taken back, so there is nothing to certify.');
            $this->e->check((int) DB::table('certificates')->where('promotion_id', $m->id)->max('id') === (int) $c->id, 'A newer certificate exists. Reload the page.');
            // What headquarters cancelled, only headquarters gives again.
            abort_if($c->state === 'cancelled' && ! Ops::root('promotion.approve'), 403);
            $education = DB::table('catalog')->find($c->education);
            $c->live ? self::end($c, 'replaced', null) : null;
            $new = self::make($m, $education, self::settings($education));
            $c->live && DB::table('certificates')->where('id', $c->id)->update(['replaced_by' => $new]);

            return "$name has a new certificate with the details as they are now. The old one is no longer valid.";
        });

        return back()->with('status', $message);
    }

    // ---- Showing and printing ---------------------------------------------------------------------------------

    private static function site(): string
    {
        // A test portal may run on another port than the one it was set up with.
        return rtrim(app()->environment('production') ? (string) config('app.url') : request()->root(), '/');
    }

    /** What CertificateArt draws. */
    private static function drawing(object $c): array
    {
        $code = Crypt::decryptString($c->code);
        $site = self::site();

        return json_decode($c->snapshot, true) + ['number' => $c->number, 'code' => implode('-', str_split($code, 4)), 'url' => "$site/verify/certificate/$code", 'site' => preg_replace('#^https?://#', '', $site).'/verify'];
    }

    /** Own certificates, those of learners in view, and those of graduates of the officer's schools. */
    private function open(object $c): bool
    {
        return DB::table('people')->where(['id' => $c->person_id, 'user_id' => auth()->id()])->exists() || Ops::can('learner.enrol', (int) $c->unit_id) || $this->e->people('learner')->where('p.id', $c->person_id)->exists();
    }

    public static function of(int $person)
    {
        return DB::table('certificates as c')->join('catalog as s', 's.id', 'c.session')->where(['c.person_id' => $person, 'c.live' => 1])->orderBy('c.id')->get(['c.id', 'c.number', 'c.snapshot', 's.name as session'])->map(function ($c) {
            $c->body = json_decode($c->snapshot);

            return $c;
        });
    }

    public function show(int $id)
    {
        $c = DB::table('certificates')->find($id);
        abort_unless($c && $this->open($c), 404);

        return view('certificate', ['c' => $c, 'body' => json_decode($c->snapshot)]);
    }

    private static function picture(string $svg)
    {
        return response($svg, 200, ['Content-Type' => 'image/svg+xml; charset=utf-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function image(int $id)
    {
        $c = DB::table('certificates')->find($id);
        abort_unless($c && $c->live && $this->open($c), 404);

        return self::picture(CertificateArt::svg(self::drawing($c)));
    }

    public function pdf(Request $r)
    {
        $ids = $r->validate(['ids' => 'required|array|min:1|max:'.self::PAGE, 'ids.*' => 'integer|distinct'], ['ids.required' => 'Tick at least one graduate.', 'ids.max' => 'At most '.self::PAGE.' certificates in one file.'])['ids'];
        $list = DB::table('certificates')->whereIn('id', $ids)->where('live', 1)->orderBy('unit_id')->orderBy('number')->get();
        abort_unless($list->count() === count($ids) && $list->every(fn ($c) => $this->open($c)), 404);
        app()->runningInConsole() || set_time_limit(300);
        Registry::audit('certificate.printed', ['ids' => $list->pluck('id')]);
        $name = $list->count() === 1 ? Str::slug('certificate '.json_decode($list[0]->snapshot)->name) : 'certificates-'.$list->count();

        return response(CertificateArt::pdf($list->map(fn ($c) => self::drawing($c))->all()), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    // ---- Checking a certificate, open to everybody --------------------------------------------------------------

    public function check(Request $r)
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($r->validate(['code' => 'nullable|string|max:60'])['code'] ?? '')));

        return $code ? redirect('/verify/certificate/'.substr($code, 0, 40)) : view('certificate-check', ['status' => null, 'c' => null, 'code' => '']);
    }

    public function verify(Request $r, string $code)
    {
        $code = strtoupper(str_replace('-', '', $code));
        $c = strlen($code) === 12 ? DB::table('certificates')->where('code_hash', hash('sha256', $code))->first() : null;
        $status = $c ? $c->state : 'unknown';
        DB::table('certificate_checks')->insert(['certificate_id' => $c?->id, 'result' => $status, 'user_id' => auth()->id(), 'client' => hash_hmac('sha256', (string) $r->ip(), (string) config('app.key')), 'created_at' => now()]);

        // Whoever holds the code holds the certificate, so this page shows what is printed on it and nothing else.
        return response()->view('certificate-check', ['status' => $status, 'c' => $c, 'body' => $c ? json_decode($c->snapshot) : null, 'code' => $c ? implode('-', str_split($code, 4)) : $code])->header('X-Robots-Tag', 'noindex, nofollow, noarchive')->header('Cache-Control', 'private, no-store');
    }

    // ---- Design, by headquarters --------------------------------------------------------------------------------

    private static function educations()
    {
        return DB::table('catalog')->where(['type' => 'education', 'active' => 1])->orderBy('position')->orderBy('id')->get(['id', 'code', 'name']);
    }

    public function design()
    {
        abort_unless(Ops::root(self::RIGHT), 403);

        return view('certificate-design', ['board' => self::board(), 'list' => self::educations()->map(fn ($e) => (object) ['education' => $e, 'set' => self::settings($e)])]);
    }

    public function saveDesign(Request $r)
    {
        abort_unless(Ops::root(self::RIGHT), 403);
        $what = $r->validate(['what' => 'required|string|max:60'])['what'];
        if ($what === 'board') {
            $d = $r->validate(['signer' => 'nullable|string|max:80', 'signer_title' => 'required|string|max:60', 'signature' => 'nullable|file', 'remove' => 'boolean']);
            $body = ['signer' => trim((string) ($d['signer'] ?? '')), 'signer_title' => trim($d['signer_title']), 'signature' => $r->boolean('remove') ? null : self::board()['signature']];
            if ($r->hasFile('signature')) {
                $body['signature'] = Branding::storeImage($r->file('signature'), 'logo');
            }
            [$code, $title] = [self::SHARED, 'Certificate signature'];
        } else {
            $education = self::educations()->firstWhere('code', $what);
            abort_unless($education, 404);
            $d = $r->validate(['on' => 'boolean', 'title' => 'required|string|max:60', 'stage' => 'required|string|max:40', 'statement' => 'required|string|max:200', 'school_title' => 'required|string|max:40', 'theme' => 'required|in:'.implode(',', array_keys(CertificateArt::THEMES))]);
            $body = ['on' => $r->boolean('on')] + array_map('trim', array_diff_key($d, ['on' => 1])) + ['letters' => self::settings($education)['letters']];
            [$code, $title] = [self::FAMILY.':'.$education->code, "$education->name certificate"];
        }
        DB::transaction(function () use ($code, $title, $body) {
            Ops::transition(self::FAMILY, self::RIGHT, Ops::draft(self::FAMILY, self::RIGHT, Standards::hq(), $code, $title, $body, today()->toDateString()), 'publish');
        });

        return redirect('/certificate-design#'.$what)->with('status', 'Saved. New certificates look like this. Certificates already given stay as they are.');
    }

    /** The design with made-up details. */
    public function preview(string $code)
    {
        abort_unless(Ops::root(self::RIGHT), 403);
        $education = self::educations()->firstWhere('code', $code);
        abort_unless($education, 404);
        $set = self::settings($education);
        $brand = Branding::current(Standards::hq());
        $session = AcademicCalendar::current('session')->name ?? '2025/2026';

        return self::picture(CertificateArt::svg(['board' => $brand['board_name'], 'logo' => $brand['logo'], 'name' => 'Name of the Learner', 'school' => 'Name of the School', 'lgea' => 'Local Government', 'statement' => str_replace(['{session}', '{school}'], [$session, 'the school'], $set['statement']),
            'number' => 'PREVIEW', 'identifier' => 'STU/0000/XXX-XXX/00000', 'school_signer' => 'Name of the '.$set['school_title'], 'year' => substr($session, -4), 'date' => today()->format('j F Y'), 'site' => preg_replace('#^https?://#', '', self::site()).'/verify', 'url' => self::site().'/verify', 'code' => 'PREV-IEWO-NLY0', 'sample' => true] + $set));
    }
}
