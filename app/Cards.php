<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 6: digital and printable identity cards with opaque QR verification handles (R09, R10).
 * Card designs are versioned definitions (family card_design) managed by cards.manage at any scope.
 */
class Cards
{
    // Printable fields are allowlisted; birth dates, contacts and confidential custom fields are never printed.
    const FIELDS = ['name' => 'Name', 'identifier' => 'Registry ID', 'official' => 'Staff file number', 'admission' => 'Admission number', 'unit' => 'School or office',
        'lga' => 'LGA', 'designation' => 'Designation', 'category' => 'Category', 'class' => 'Class', 'level' => 'Level', 'gender' => 'Gender'];

    public function __construct(private Education $e) {}

    public static function body(Request $r): array
    {
        $d = $r->validate(['kind' => 'required|in:staff,learner', 'prefix' => 'required|regex:/^[A-Z][A-Z0-9-]{1,11}$/D', 'validity_days' => 'required|integer|min:30|max:3650',
            'fields' => 'required|array|min:1|max:8', 'fields.*' => 'in:'.implode(',', array_keys(self::FIELDS)), 'photo_document' => 'nullable|exists:catalog,code,type,document',
            'colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'], 'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'], 'heading' => 'required|string|max:60',
            'subheading' => 'nullable|string|max:80', 'back_text' => 'nullable|string|max:300', 'signatory' => 'nullable|string|max:60']);
        $d['fields'] = array_values(array_unique($d['fields']));

        return $d;
    }

    public function designs(Request $r)
    {
        $units = Ops::units('cards.manage');
        abort_if($units->isEmpty(), 403);
        $unit = Ops::home('cards.manage', $r);
        if ($r->isMethod('post')) {
            return DB::transaction(function () use ($r, $unit) {
                if ($r->filled('id')) {
                    Ops::transition('card_design', 'cards.manage', $r->integer('id'), $r->validate(['action' => 'required|in:publish,archive'])['action']);
                } else {
                    $m = $r->validate(['code' => 'required|regex:/^[a-z][a-z0-9-]{1,40}$/D', 'title' => 'required|string|max:120', 'effective' => 'required|date_format:Y-m-d']);
                    Ops::draft('card_design', 'cards.manage', $unit, $m['code'], $m['title'], self::body($r), $m['effective']);
                }

                return redirect("/cards/designs?unit=$unit")->with('status', 'Card design saved.');
            });
        }
        $versions = DB::table('definitions')->where('family', 'card_design')->where('unit_id', $unit)->orderBy('code')->orderByDesc('version')->get();
        $inherited = Ops::definitions('card_design', $unit);
        $documents = DB::table('catalog')->where(['type' => 'document', 'active' => 1])->orderBy('name')->get();
        $copy = $r->filled('copy') ? DB::table('definitions')->where('family', 'card_design')->whereIn('unit_id', Scope::path($unit))->find($r->integer('copy')) : null;

        return view('operations.card-designs', compact('units', 'unit', 'versions', 'inherited', 'documents', 'copy'));
    }

    /** People who can hold a card at the unit: current posting or open enrolment, not archived. */
    public static function eligible(string $kind, int $unit)
    {
        $table = $kind === 'staff' ? 'postings' : 'enrolments';

        return DB::table('people as p')->join("$table as h", 'h.person_id', 'p.id')->where(['h.unit_id' => $unit, 'h.current' => 1, 'p.kind' => $kind])
            ->whereNull('p.archived_at')->when($kind === 'learner', fn ($q) => $q->whereNull('h.closed_on'))->select('p.*');
    }

    public function snapshot($person, int $unit, array $fields): array
    {
        $u = DB::table('units as u')->leftJoin('lgas as l', 'l.id', 'u.lga_id')->where('u.id', $unit)->select('u.name', 'l.name as lga')->first();
        $values = ['name' => trim($person->first_name.' '.($person->middle_name ? $person->middle_name.' ' : '').$person->surname), 'identifier' => $person->identifier,
            'official' => $person->official, 'unit' => $u->name, 'lga' => $u->lga, 'gender' => DB::table('catalog')->where('id', $person->gender)->value('name')];
        if ($person->kind === 'staff') {
            $a = DB::table('appointments')->where(['person_id' => $person->id, 'current' => 1])->first();
            $snap = json_decode($a->snapshot ?? '{}', true);
            $values += ['designation' => $snap['designation'] ?? null, 'category' => $snap['category'] ?? null];
        } else {
            $en = DB::table('enrolments')->where(['person_id' => $person->id, 'current' => 1])->first();
            $pl = DB::table('placements as p')->join('class_groups as c', 'c.id', 'p.class_id')->join('catalog as l', 'l.id', 'c.level')
                ->where(['p.person_id' => $person->id, 'p.current' => 1])->select('c.name', 'l.name as level')->first();
            $values += ['admission' => $en?->admission, 'class' => $pl?->name, 'level' => $pl?->level];
        }
        $out = [];
        foreach ($fields as $f) {
            if (isset(self::FIELDS[$f]) && filled($values[$f] ?? null)) {
                $out[$f] = (string) $values[$f];
            }
        }

        return $out;
    }

    public function issue(int $personId, $design, ?int $replaces = null): int
    {
        $person = DB::table('people')->lockForUpdate()->find($personId);
        abort_unless($person, 404);
        $body = json_decode($design->body, true);
        $this->e->check($person->kind === $body['kind'], 'This design is for '.$body['kind'].' cards.');
        $unit = (int) DB::table($person->kind === 'staff' ? 'postings' : 'enrolments')->where(['person_id' => $personId, 'current' => 1])->value('unit_id');
        $this->e->check($unit > 0 && self::eligible($person->kind, $unit)->where('p.id', $personId)->exists(), 'Only current, active records can receive a card.');
        Ops::allow('cards.issue', $unit);
        $this->e->check(in_array($design->unit_id, Scope::path($unit)), 'Design is not available for this school or office.');
        $current = DB::table('id_cards')->where(['person_id' => $personId, 'current' => 1])->lockForUpdate()->first();
        $this->e->check(! $current || $current->id === $replaces, 'An active card exists. Replace or revoke it first.');
        DB::table('definitions')->lockForUpdate()->find($design->id);
        $prefix = $body['prefix'].'-'.date('Y').'-';
        $last = DB::table('id_cards')->where('number', 'like', $prefix.'%')->max('number');
        $number = $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
        $handle = bin2hex(random_bytes(16));
        $photo = null;
        if (! empty($body['photo_document'])) {
            $photo = DB::table('registry_files as f')->join('catalog as c', 'c.id', 'f.document')->where(['f.person_id' => $personId, 'c.code' => $body['photo_document']])->orderByDesc('f.created_at')->value('f.id');
        }
        if ($current) {
            DB::table('id_cards')->where('id', $current->id)->update(['current' => null, 'state' => 'replaced', 'updated_at' => now()]);
        }
        $id = DB::table('id_cards')->insertGetId(['number' => $number, 'person_id' => $personId, 'unit_id' => $unit, 'definition_id' => $design->id,
            'handle_hash' => hash('sha256', $handle), 'handle' => Crypt::encryptString($handle), 'snapshot' => json_encode($this->snapshot($person, $unit, $body['fields'])),
            'photo_id' => $photo, 'issued_by' => auth()->id(), 'valid_until' => today()->addDays($body['validity_days'])->toDateString(), 'state' => 'active', 'current' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        if ($current) {
            DB::table('id_cards')->where('id', $current->id)->update(['replaced_by' => $id]);
        }
        Registry::audit('card.issued', ['id' => $id, 'person' => $personId, 'replaces' => $current?->id, 'design' => $design->id]);

        return $id;
    }

    public function scopeQuery(string $right = 'cards.view')
    {
        return DB::table('id_cards as c')->join('people as p', 'p.id', 'c.person_id')->join('units as u', 'u.id', 'c.unit_id')->join('definitions as d', 'd.id', 'c.definition_id')
            ->whereIn('c.unit_id', $this->e->units($right)->select('units.id'))
            ->select('c.*', 'p.kind', 'p.identifier', 'p.first_name', 'p.surname', 'u.name as unit_name', 'd.title as design', 'd.code as design_code', 'd.version');
    }

    public function index(Request $r)
    {
        $units = Ops::units('cards.view')->union(Ops::units('cards.issue'));
        abort_if($units->isEmpty(), 403);
        $unit = $r->integer('unit') ?: $units->keys()->first();
        abort_unless($units->has($unit), 403);
        $r->validate(['q' => 'nullable|string|max:80', 'state' => 'nullable|in:active,revoked,replaced,expired', 'kind' => 'nullable|in:staff,learner']);
        $right = Ops::can('cards.view', $unit) ? 'cards.view' : 'cards.issue';
        $q = $this->scopeQuery($right)->whereIn('c.unit_id', Ops::below($unit));
        if ($r->filled('state')) {
            $r->state === 'expired' ? $q->where('c.state', 'active')->where('c.valid_until', '<', today()) : $q->where('c.state', $r->state);
        }
        if ($r->filled('kind')) {
            $q->where('p.kind', $r->kind);
        }
        if ($r->filled('q')) {
            $s = $r->string('q')->toString();
            $q->where(fn ($b) => $b->where('p.surname', 'like', "%$s%")->orWhere('p.identifier', $s)->orWhere('c.number', $s));
        }
        $cards = $q->orderByDesc('c.id')->paginate(25)->withQueryString();
        $designs = Ops::definitions('card_design', $unit);
        $issue = Ops::can('cards.issue', $unit);
        $classes = DB::table('class_groups')->where('unit_id', $unit)->orderBy('name')->get();
        $reasons = DB::table('catalog')->where(['type' => 'card_revocation', 'active' => 1])->orderBy('position')->get();
        $limit = Ops::policy($unit, 'card_batch_limit');

        return view('operations.cards', compact('units', 'unit', 'cards', 'designs', 'issue', 'classes', 'reasons', 'limit'));
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:issue,bulk,replace,revoke'])['action'];

        return DB::transaction(function () use ($r, $action) {
            if (in_array($action, ['replace', 'revoke'])) {
                $card = DB::table('id_cards')->lockForUpdate()->find($r->integer('card'));
                abort_unless($card, 404);
                Ops::allow('cards.issue', $card->unit_id);
                $this->e->check($card->current && $card->state === 'active', 'Only active cards can be changed.');
                $reason = $this->e->ref('card_revocation', $r->input('reason'));
                if ($action === 'revoke') {
                    DB::table('id_cards')->where('id', $card->id)->update(['state' => 'revoked', 'current' => null, 'revoked_by' => auth()->id(), 'revoked_at' => now(), 'reason' => $reason->id, 'updated_at' => now()]);
                    Registry::audit('card.revoked', ['id' => $card->id, 'reason' => $reason->code]);

                    return back()->with('status', 'Card revoked. Its QR code no longer verifies.');
                }
                $design = DB::table('definitions')->where(['family' => 'card_design', 'state' => 'published'])->find($r->integer('design') ?: $card->definition_id)
                    ?? Ops::definition('card_design', $card->unit_id, DB::table('definitions')->where('id', $card->definition_id)->value('code'));
                $this->e->check((bool) $design, 'Select a published design.');
                DB::table('id_cards')->where('id', $card->id)->update(['revoked_by' => auth()->id(), 'revoked_at' => now(), 'reason' => $reason->id]);
                $id = $this->issue($card->person_id, $design, $card->id);

                return redirect('/cards?unit='.$card->unit_id)->with('status', 'Replacement issued. The previous card is no longer valid.')->with('printed', [$id]);
            }
            $d = $r->validate(['unit' => 'required|integer', 'design' => 'required|integer']);
            $design = DB::table('definitions')->where(['family' => 'card_design', 'state' => 'published'])->find($d['design']);
            $this->e->check((bool) $design && in_array($design->unit_id, Scope::path($d['unit'])), 'Select a published design available to this unit.');
            Ops::allow('cards.issue', $d['unit']);
            $body = json_decode($design->body, true);
            if ($action === 'issue') {
                $person = DB::table('people')->where('identifier', $r->validate(['identifier' => 'required|string|max:40'])['identifier'])->first();
                $this->e->check((bool) $person, 'Registry ID not found.');
                $ids = [$this->issue($person->id, $design)];
            } else {
                $limit = Ops::policy($d['unit'], 'card_batch_limit');
                $q = self::eligible($body['kind'], $d['unit'])->whereNotIn('p.id', DB::table('id_cards')->where('current', 1)->select('person_id'));
                if ($body['kind'] === 'learner' && $r->filled('class_id')) {
                    $q->whereIn('p.id', DB::table('placements')->where(['class_id' => $r->integer('class_id'), 'current' => 1])->select('person_id'));
                }
                $people = $q->orderBy('p.surname')->orderBy('p.id')->limit($limit + 1)->pluck('p.id');
                $this->e->check($people->count() <= $limit, "More than $limit people selected. Narrow the selection or ask for a higher configured limit.");
                $this->e->check($people->isNotEmpty(), 'Everyone selected already holds an active card.');
                $ids = $people->map(fn ($p) => $this->issue($p, $design))->all();
            }

            return redirect('/cards?unit='.$d['unit'])->with('status', count($ids).' card(s) issued.')->with('printed', $ids);
        });
    }

    public function print(Request $r)
    {
        $raw = $r->query('ids');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw))))), 0, 500);
        abort_if(! $ids, 422);
        $cards = $this->scopeQuery('cards.issue')->whereIn('c.id', $ids)->where('c.state', 'active')->get();
        abort_unless($cards->count() === count($ids), 403);
        abort_if($cards->count() > Ops::policy($cards->first()->unit_id, 'card_batch_limit'), 422);
        $brand = Ops::brand();
        $html = view('operations.card-pdf', ['cards' => $cards->map(fn ($c) => $this->present($c, true)), 'brand' => $brand])->render();
        Registry::audit('card.printed', ['ids' => $ids]);
        $pdf = \App\Branding::stamp(\Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper([0, 0, 242.65, 153.07]));

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="identity-cards.pdf"']);
    }

    /** Presentation values for a card. Photos are embedded only in authenticated PDF output. */
    public function present($c, bool $embed = false): object
    {
        $d = DB::table('definitions')->find($c->definition_id);
        $body = json_decode($d->body, true);
        $handle = Crypt::decryptString($c->handle);
        $url = rtrim(config('app.url'), '/').'/verify/'.$handle;
        $photo = null;
        if ($c->photo_id && Images::exists("registry/$c->photo_id.jpg")) {
            $photo = $embed ? 'data:image/jpeg;base64,'.base64_encode((string) Images::get("registry/$c->photo_id.jpg")) : "/cards/$c->id/photo";
        }

        return (object) ['card' => $c, 'body' => $body, 'values' => json_decode($c->snapshot, true), 'url' => $url, 'photo' => $photo,
            'qr' => $embed ? 'data:image/png;base64,'.base64_encode(Qr::png($url, 4)) : Qr::svg($url, 3), 'labels' => self::FIELDS];
    }

    public function photo(int $id)
    {
        $c = DB::table('id_cards')->find($id);
        abort_unless($c && $c->photo_id, 404);
        $own = DB::table('people')->where(['id' => $c->person_id, 'user_id' => auth()->id()])->exists();
        abort_unless($own || Ops::can('cards.view', $c->unit_id) || Ops::can('cards.issue', $c->unit_id), 403);

        $bytes = Images::get("registry/$c->photo_id.jpg");
        abort_unless($bytes !== null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    public function mine()
    {
        $card = DB::table('id_cards as c')->join('people as p', 'p.id', 'c.person_id')->where(['p.user_id' => auth()->id(), 'c.current' => 1])->select('c.*')->first();

        return view('operations.card-mine', ['card' => $card ? $this->present($card) : null]);
    }

    public static function status($card): string
    {
        if (! $card) {
            return 'unknown';
        }
        if ($card->state !== 'active') {
            return $card->state;
        }

        return $card->valid_until < today()->toDateString() ? 'expired' : 'valid';
    }

    public function verify(Request $r, string $handle)
    {
        $card = preg_match('/^[0-9a-f]{32}$/D', $handle) ? DB::table('id_cards')->where('handle_hash', hash('sha256', $handle))->first() : null;
        $status = self::status($card);
        DB::table('card_checks')->insert(['card_id' => $card?->id, 'result' => $status, 'user_id' => auth()->id(), 'client' => hash_hmac('sha256', (string) $r->ip(), (string) config('app.key')), 'created_at' => now()]);
        $detail = $card && auth()->check() && (Ops::can('cards.view', $card->unit_id) || Ops::can('cards.issue', $card->unit_id)) ? $this->present($card) : null;
        $public = null;
        if ($card) {
            $p = DB::table('people')->find($card->person_id);
            $public = ['number' => $card->number, 'kind' => $p->kind === 'staff' ? 'Staff' : 'Learner', 'valid_until' => $card->valid_until,
                'initials' => Ops::policy($card->unit_id, 'card_public_initials') ? mb_substr($p->first_name, 0, 1).'. '.mb_substr($p->surname, 0, 1).'.' : null];
        }

        return response()->view('operations.verify', ['status' => $status, 'public' => $public, 'detail' => $detail, 'brand' => Ops::brand()])->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
