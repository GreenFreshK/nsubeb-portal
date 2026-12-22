<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff transfers between schools, /staff/transfers (owner request, 20 December 2026), as for learners (App\Transfers).
 *
 * An office over both schools (the LGEA, headquarters) moves people at once. A school sends them, and the new school
 * takes them in. Headquarters may ask to approve first (policy staff_transfer_approval). The person keeps the user ID,
 * the password and the whole record; classes and subjects at the old school end, and so does every role held there.
 * Requests use the movements table, so the registry's own transfers and these never overlap.
 */
class StaffTransfers
{
    public function __construct(private Education $e) {}

    private static function open()
    {
        return DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->join('units as s', 's.id', 'm.source')->join('units as d', 'd.id', 'm.destination')->leftJoin('catalog as r', 'r.id', 'm.reason')
            ->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))->leftJoin('catalog as g', 'g.id', 'a.designation')
            ->where(['p.kind' => 'staff', 'm.pending' => 1, 's.active' => 1, 'd.active' => 1])->orderBy('p.surname')->orderBy('p.first_name')
            ->select('m.*', 'p.identifier', 'p.first_name', 'p.surname', 's.name as from', 'd.name as to', 'r.name as why', 'g.name as designation');
    }

    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:80']);
        $schools = StaffLogin::schools($this->e);
        $school = StaffLogin::school($r, $schools);
        $q = (string) $r->input('q', '');
        $data = ['schools' => $schools, 'school' => $school, 'q' => $q, 'approvals' => Ops::root('staff.approve') ? self::open()->where('m.stage', 'approve')->limit(200)->get() : collect()];
        if ($school) {
            $open = self::open()->where(fn ($b) => $b->where('m.source', $school->id)->orWhere('m.destination', $school->id))->get();
            $data += ['incoming' => $open->where('destination', $school->id)->values(), 'outgoing' => $open->where('source', $school->id)->values(), 'mine' => $schools->pluck('id')->flip(), 'ask' => $this->asks((int) $school->id),
                'rows' => DB::table('people as p')->join('postings as h', fn ($j) => $j->on('h.person_id', 'p.id')->where('h.current', 1))->leftJoin('appointments as a', fn ($j) => $j->on('a.person_id', 'p.id')->where('a.current', 1))
                    ->leftJoin('catalog as g', 'g.id', 'a.designation')->leftJoin('catalog as w', 'w.id', 'a.work')->where(['p.kind' => 'staff', 'h.unit_id' => $school->id])->whereNull('p.archived_at')->whereNotIn('p.id', $open->pluck('person_id'))
                    ->when($q !== '', fn ($b) => $b->where(fn ($b) => $b->where('p.first_name', 'like', "%$q%")->orWhere('p.surname', 'like', "%$q%")->orWhere('p.identifier', trim($q))->orWhere('p.official', trim($q))))
                    ->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')->select('p.id', 'p.identifier', 'p.first_name', 'p.middle_name', 'p.surname', 'g.name as designation', 'w.name as work')->paginate(50)->withQueryString(),
                'others' => DB::table('units as u')->leftJoin('units as o', 'o.id', 'u.parent_id')->where(['u.kind' => 'school', 'u.active' => 1])->where('u.id', '!=', $school->id)->orderBy('o.name')->orderBy('u.name')->get(['u.id', 'u.name', 'o.name as lgea']),
                'reasons' => DB::table('catalog')->where(['type' => 'reason', 'active' => 1])->orderBy('position')->orderBy('id')->get(['id', 'name'])];
        }

        return view('staff.transfers', $data);
    }

    private function asks(int $school): bool
    {
        return Ops::policy($school, 'staff_transfer_approval') === 1 && ! Ops::root('staff.approve');
    }

    public function save(Request $r)
    {
        Impersonation::guard('transfer.decide');
        $d = $r->validate(['action' => 'required|in:send,accept,refuse,cancel,approve', 'school' => 'nullable|integer']);
        $school = (int) ($d['school'] ?? 0);
        if ($d['action'] === 'approve' || ($d['action'] === 'refuse' && $r->boolean('office'))) {
            abort_unless(Ops::root('staff.approve'), 403);

            return DB::transaction(fn () => back()->with('status', $this->office($r, $d['action'])));
        }
        $this->e->allow('staff.onboard', $school);

        return DB::transaction(fn () => redirect("/staff/transfers?school=$school")->with('status', match ($d['action']) {
            'send' => $this->send($r, $school), 'accept' => $this->accept($r, $school), default => $this->stop($r, $school, $d['action'])
        }));
    }

    private static function count(int $n): string
    {
        return $n.' '.Str::plural('person', $n);
    }

    private function send(Request $r, int $school): string
    {
        $d = $r->validate(['people' => 'required|array|min:1|max:200', 'people.*' => 'integer|distinct', 'to' => 'required|integer', 'reason' => 'required|integer'],
            ['people.required' => 'Tick at least one person.', 'to.required' => 'Choose the new school.', 'reason.required' => 'Choose the reason.']);
        $to = DB::table('units')->where(['kind' => 'school', 'active' => 1])->where('id', '!=', $school)->find($d['to']);
        $this->e->check($to, 'Choose another school.');
        $reason = DB::table('catalog')->where(['type' => 'reason', 'active' => 1])->find($d['reason']);
        $this->e->check($reason, 'Choose the reason from the list.');
        $ask = $this->asks($school);
        $both = ! $ask && Ops::can('staff.onboard', (int) $to->id);
        foreach ($d['people'] as $id) {
            $p = DB::table('people')->where('kind', 'staff')->whereNull('archived_at')->lockForUpdate()->find($id);
            $this->e->check($p && DB::table('postings')->where(['person_id' => $id, 'unit_id' => $school, 'current' => 1])->exists(), 'Some of these people are no longer in this school. Reload the page.');
            $this->e->check(! DB::table('movements')->where(['person_id' => $id, 'pending' => 1])->exists(), "$p->first_name $p->surname already has a transfer waiting.");
            $m = DB::table('movements')->insertGetId(['person_id' => $id, 'source' => $school, 'destination' => $to->id, 'effective' => today()->toDateString(), 'requested_by' => auth()->id(), 'reason' => $reason->id, 'stage' => $ask ? 'approve' : 'acknowledge', 'policy' => json_encode(null), 'created_at' => now()]);
            if ($both) {
                $this->move(DB::table('movements')->find($m), $p);
            } else {
                Library::send($ask ? 'transfer.request' : 'transfer.approved', $ask ? $school : (int) $to->id, $m);
            }
        }
        Registry::audit('staff_transfer.sent', ['from' => $school, 'to' => $to->id, 'people' => $d['people'], 'approval' => $ask, 'moved' => $both]);
        $n = self::count(count($d['people']));

        return $ask ? "$n sent to headquarters for approval." : ($both ? "$n moved to $to->name." : "$n sent to $to->name, which now takes them in.");
    }

    private function chosen(Request $r)
    {
        $ids = $r->validate(['moves' => 'required|array|min:1|max:200', 'moves.*' => 'integer|distinct'], ['moves.required' => 'Tick at least one person.'])['moves'];
        $rows = DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->where(['m.pending' => 1, 'p.kind' => 'staff'])->whereIn('m.id', $ids)->lockForUpdate()->select('m.*', 'p.first_name', 'p.surname', 'p.user_id')->get();
        $this->e->check($rows->count() === count($ids), 'Some of these transfers were already decided. Reload the page.');

        return $rows;
    }

    private function accept(Request $r, int $school): string
    {
        $moves = $this->chosen($r);
        foreach ($moves as $m) {
            // A transfer made in the registry may name the role that has to receive it.
            $this->e->check((int) $m->destination === $school && $m->stage === 'acknowledge' && empty(json_decode($m->policy ?? 'null')->receipt_role), "$m->first_name $m->surname is not ready to be taken in here.");
            $this->move($m, $m);
        }
        Registry::audit('staff_transfer.accepted', ['to' => $school, 'moves' => $moves->pluck('id')]);

        return self::count($moves->count()).' taken in, with the whole record.';
    }

    /** The move itself: the posting, the classes left behind, the private files and the sign-in. */
    private function move(object $m, object $p): void
    {
        $name = "$p->first_name $p->surname";
        $now = DB::table('postings')->where(['person_id' => $m->person_id, 'current' => 1])->lockForUpdate()->first();
        $this->e->check($now && (int) $now->unit_id === (int) $m->source, "$name has left the old school since. Refuse this transfer.");
        $day = max(today()->toDateString(), $now->starts, $m->effective);
        $this->e->check(! DB::table('secondary_postings')->where(['person_id' => $m->person_id, 'unit_id' => $m->destination])->where('ends', '>', $day)->exists(), "$name already has a second posting at the new school. End it first.");
        DB::table('teaching')->where('person_id', $m->person_id)->whereNull('ended')->whereIn('class_id', DB::table('class_groups')->where('unit_id', $m->source)->select('id'))->update(['ended' => $day, 'slot' => null]);
        $this->e->history('postings', $m->person_id, $m->destination, ['starts' => $day, 'posting' => $this->e->ref('posting', 'posting-transfer')->id, 'reason' => 'Transfer: '.DB::table('catalog')->where('id', $m->reason)->value('name')]);
        DB::table('registry_files')->where(['person_id' => $m->person_id, 'unit_id' => $m->source])->update(['unit_id' => $m->destination]);
        $head = DB::table('catalog')->where('code', StaffLists::HEAD)->value('id');
        // Head teacher of the old school, not of the new one: the new school gives the designation.
        $a = DB::table('appointments')->where(['person_id' => $m->person_id, 'current' => 1])->first();
        if ($a && (int) $a->designation === (int) $head) {
            $new = array_diff_key((array) $a, array_flip(['id', 'person_id', 'unit_id', 'officer', 'current', 'ends']));
            $this->e->history('appointments', $m->person_id, $m->destination, ['designation' => null, 'starts' => max($day, $a->starts), 'reason' => 'Transfer', 'snapshot' => json_encode(['designation' => 'Not set'] + json_decode($a->snapshot, true))] + $new);
        }
        if ($p->user_id) {
            DB::table('assignments')->where(['unit_id' => $m->source, 'user_id' => $p->user_id])->whereNull('revoked_at')->update(['revoked_at' => now()]);
            StaffLogin::belong((int) $m->person_id, (int) $m->destination);
        }
        // The subjects were those taught in the old school.
        DB::table('staff_choices')->where('person_id', $m->person_id)->whereIn('choice', DB::table('catalog')->where('type', 'subject')->select('id'))->delete();
        StaffRecord::measure((int) $m->person_id);
        DB::table('movements')->where('id', $m->id)->update(['stage' => 'completed', 'pending' => null, 'effective' => $day, 'updated_at' => now()]);
        foreach ([$m->source, $m->destination] as $unit) {
            Library::send('transfer.completed', (int) $unit, $m->id);
        }
    }

    private function close(object $m): void
    {
        DB::table('movements')->where('id', $m->id)->update(['stage' => 'rejected', 'pending' => null, 'updated_at' => now()]);
        Library::send('transfer.rejected', (int) $m->source, $m->id);
    }

    /** The new school refuses, or the old school takes the request back. */
    private function stop(Request $r, int $school, string $action): string
    {
        $moves = $this->chosen($r);
        foreach ($moves as $m) {
            $this->e->check((int) ($action === 'cancel' ? $m->source : $m->destination) === $school, 'This transfer is not yours to decide.');
            $this->close($m);
        }
        Registry::audit('staff_transfer.'.($action === 'cancel' ? 'cancelled' : 'refused'), ['school' => $school, 'moves' => $moves->pluck('id')]);

        return $moves->count().' '.Str::plural('transfer', $moves->count()).($action === 'cancel' ? ' taken back.' : ' refused. The staff stay in their school.');
    }

    private function office(Request $r, string $action): string
    {
        $moves = $this->chosen($r);
        foreach ($moves as $m) {
            $this->e->check($m->stage === 'approve', 'Some of these transfers were already decided. Reload the page.');
            if ($action === 'refuse') {
                $this->close($m);
            } else {
                DB::table('movements')->where('id', $m->id)->update(['stage' => 'acknowledge', 'updated_at' => now()]);
                Library::send('transfer.approved', (int) $m->destination, $m->id);
            }
        }
        Registry::audit('staff_transfer.office_'.$action, ['moves' => $moves->pluck('id')]);

        return $moves->count().' '.Str::plural('transfer', $moves->count()).($action === 'refuse' ? ' refused.' : ' approved. The new school now takes the staff in.');
    }
}
