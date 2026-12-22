<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Learner transfers, /transfers, and a learner's record across schools, /learners/{id}/record (owner request,
 * 19 December 2026).
 *
 * The old school (or its LGEA office, or headquarters) sends one learner or many. The new school takes them in and
 * chooses the arm; an office over both schools does both. Headquarters may ask to approve transfers first (policy
 * transfer_approval). The learner keeps the user ID, the password and every record: classes, attendance, promotions and
 * report cards stay with the school that made them, and the learner's present school can open them (Results::canSee).
 * Requests use the movements table, so the checks for waiting transfers elsewhere see them.
 */
class Transfers
{
    public function __construct(private Education $e) {}

    private function schools()
    {
        return $this->e->units('learner.enrol')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
    }

    /** Transfers still open, with the class the learner is in. */
    private static function open()
    {
        return DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->join('units as s', 's.id', 'm.source')->join('units as d', 'd.id', 'm.destination')->leftJoin('catalog as r', 'r.id', 'm.reason')
            ->leftJoin('placements as pl', fn ($j) => $j->on('pl.person_id', 'p.id')->where('pl.current', 1))->leftJoin('class_groups as c', 'c.id', 'pl.class_id')->leftJoin('catalog as l', 'l.id', 'c.level')
            ->where(['p.kind' => 'learner', 'm.pending' => 1, 's.active' => 1, 'd.active' => 1])->orderBy('p.surname')->orderBy('p.first_name')
            ->select('m.*', 'p.identifier', 'p.first_name', 'p.surname', 's.name as from', 'd.name as to', 'r.name as why', 'c.name as class', 'l.id as level', 'l.name as level_name');
    }

    public function index(Request $r)
    {
        $r->validate(['class' => ['nullable', 'regex:/^(none|\d{1,18})$/D'], 'q' => 'nullable|string|max:80']);
        $schools = $this->schools();
        abort_if($schools->isEmpty(), 403);
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 403);
        $school = $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
        $approve = Ops::root('learner.approve');
        $data = ['schools' => $schools, 'school' => $school, 'approvals' => $approve ? self::open()->where('m.stage', 'approve')->limit(200)->get() : collect(), 'rows' => null, 'class' => (string) $r->input('class', ''), 'q' => (string) $r->input('q', '')];
        if ($school) {
            $learners = fn () => DB::table('people as p')->join('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1)->whereNull('e.closed_on'))->leftJoin('placements as pl', fn ($j) => $j->on('pl.person_id', 'p.id')->where('pl.current', 1))
                ->leftJoin('class_groups as c', 'c.id', 'pl.class_id')->leftJoin('catalog as s', 's.id', 'c.session')->where('e.unit_id', $school->id)->whereNull('p.archived_at');
            $open = self::open()->where(fn ($q) => $q->where('m.source', $school->id)->orWhere('m.destination', $school->id))->get();
            $data = ['incoming' => $open->where('destination', $school->id)->values(), 'outgoing' => $open->where('source', $school->id)->values(), 'arms' => ClassArms::of((int) $school->id), 'levels' => Standards::classLevels((int) $school->id),
                'classes' => $learners()->groupBy('c.id', 'c.name', 's.name')->orderByDesc('s.name')->orderBy('c.name')->select('c.id', 'c.name', 's.name as session')->selectRaw('count(*) as n')->get(),
                'rows' => $learners()->whereNotIn('p.id', $open->pluck('person_id'))->when($data['class'] !== '', fn ($q) => $data['class'] === 'none' ? $q->whereNull('c.id') : $q->where('c.id', (int) $data['class']))
                    ->when($data['q'] !== '', fn ($q) => $q->where(fn ($b) => $b->where('p.first_name', 'like', "%{$data['q']}%")->orWhere('p.surname', 'like', "%{$data['q']}%")->orWhere('p.identifier', trim($data['q']))))
                    ->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')->select('p.id', 'p.identifier', 'p.first_name', 'p.middle_name', 'p.surname', 'c.name as class', 's.name as session')->paginate(50)->withQueryString(),
                'others' => DB::table('units as u')->leftJoin('units as o', 'o.id', 'u.parent_id')->where(['u.kind' => 'school', 'u.active' => 1])->where('u.id', '!=', $school->id)->orderBy('o.name')->orderBy('u.name')->get(['u.id', 'u.name', 'o.name as lgea']),
                'reasons' => DB::table('catalog')->where(['type' => 'reason', 'active' => 1])->orderBy('position')->orderBy('id')->get(['id', 'name']), 'ask' => Ops::policy((int) $school->id, 'transfer_approval') === 1] + $data;
        }

        return view('transfers', $data);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['action' => 'required|in:send,accept,refuse,cancel,approve', 'school' => 'nullable|integer']);
        $school = (int) ($d['school'] ?? 0);
        if ($d['action'] === 'approve' || ($d['action'] === 'refuse' && $r->boolean('office'))) {
            Impersonation::guard('transfer.decide');
            abort_unless(Ops::root('learner.approve'), 403);

            return DB::transaction(fn () => back()->with('status', $this->office($r, $d['action'])));
        }
        $this->e->allow('learner.enrol', $school);

        return DB::transaction(function () use ($r, $d, $school) {
            if ($d['action'] === 'send') {
                [$message, $to] = $this->send($r, $school);
                // An office over both schools goes straight to the new school, to take the learners in.
                $both = $this->e->units('learner.enrol')->where('units.id', $to)->exists();

                return redirect('/transfers?school='.($both ? $to.'#incoming' : $school))->with('status', $message);
            }

            return redirect("/transfers?school=$school")->with('status', $d['action'] === 'accept' ? $this->accept($r, $school) : $this->stop($r, $school, $d['action']));
        });
    }

    private function send(Request $r, int $school): array
    {
        $d = $r->validate(['people' => 'required|array|min:1|max:200', 'people.*' => 'integer|distinct', 'to' => 'required|integer', 'reason' => 'required|integer'],
            ['people.required' => 'Tick at least one learner.', 'to.required' => 'Choose the new school.', 'reason.required' => 'Choose the reason.']);
        $to = DB::table('units')->where(['kind' => 'school', 'active' => 1])->where('id', '!=', $school)->find($d['to']);
        $this->e->check($to, 'Choose another school.');
        $reason = DB::table('catalog')->where(['type' => 'reason', 'active' => 1])->find($d['reason']);
        $this->e->check($reason, 'Choose the reason from the list.');
        $session = AcademicCalendar::current('session');
        $offered = Standards::classLevels((int) $to->id)->pluck('id');
        $ask = Ops::policy($school, 'transfer_approval') === 1 && ! Ops::root('learner.approve');
        foreach ($d['people'] as $id) {
            $p = DB::table('people')->where('kind', 'learner')->whereNull('archived_at')->lockForUpdate()->find($id);
            $enrolment = $p ? DB::table('enrolments')->where(['person_id' => $id, 'current' => 1])->first() : null;
            $this->e->check($enrolment && (int) $enrolment->unit_id === $school && ! $enrolment->closed_on, 'Some of these learners are no longer in this school. Reload the page.');
            $name = "$p->first_name $p->surname";
            $this->e->check(! DB::table('movements')->where(['person_id' => $id, 'pending' => 1])->exists(), "$name already has a transfer waiting.");
            $class = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->join('catalog as l', 'l.id', 'c.level')->where(['pl.person_id' => $id, 'pl.current' => 1])->select('c.*', 'l.name as level_name')->first();
            $this->e->check(! $class || (int) $class->session === (int) ($session->id ?? 0), self::other($name, $class, $session, "Decide under Promotion first, then transfer."));
            $this->e->check(! $class || $offered->contains($class->level), "$to->name does not have ".($class->level_name ?? '').'.');
            $this->e->check(! DB::table('promotions')->where(['person_id' => $id, 'live' => 1])->whereIn('state', ['waiting', 'pending'])->exists(), "$name has a promotion decision waiting. Take it back first.");
            $m = DB::table('movements')->insertGetId(['person_id' => $id, 'source' => $school, 'destination' => $to->id, 'effective' => today()->toDateString(), 'requested_by' => auth()->id(), 'reason' => $reason->id, 'stage' => $ask ? 'approve' : 'acknowledge', 'policy' => json_encode(null), 'created_at' => now()]);
            Library::send('transfer.request', $school, $m);
            $ask || Library::send('transfer.approved', (int) $to->id, $m);
        }
        Registry::audit('transfer.sent', ['from' => $school, 'to' => $to->id, 'people' => $d['people'], 'approval' => $ask]);
        $n = count($d['people']).' '.Str::plural('learner', count($d['people']));

        return [$ask ? "$n sent to headquarters for approval." : "$n sent to $to->name, which now takes them in.", (int) $to->id];
    }

    /** Why a learner whose class is not in the current session cannot move yet. */
    private static function other(string $name, ?object $class, ?object $session, string $then): string
    {
        $in = $class ? (string) DB::table('catalog')->where('id', $class->session)->value('name') : '';

        return $session && $in > $session->name ? "$name was already promoted into $in. Transfer the learner once $in is the current session, or take the promotion back first." : "$name is still in a class of an earlier session. $then";
    }

    /** Waiting transfers named in the request, locked. */
    private function chosen(Request $r)
    {
        $ids = $r->validate(['moves' => 'required|array|min:1|max:200', 'moves.*' => 'integer|distinct'], ['moves.required' => 'Tick at least one learner.'])['moves'];
        $rows = DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->where(['m.pending' => 1, 'p.kind' => 'learner'])->whereIn('m.id', $ids)->lockForUpdate()->select('m.*', 'p.first_name', 'p.surname', 'p.user_id')->get();
        $this->e->check($rows->count() === count($ids), 'Some of these transfers were already decided. Reload the page.');

        return $rows;
    }

    private function accept(Request $r, int $school): string
    {
        $moves = $this->chosen($r);
        $d = $r->validate(['level' => 'nullable|integer', 'arm' => 'nullable|integer']);
        $session = AcademicCalendar::current('session');
        $this->e->check($session && Promotion::begun($session), 'No session has begun.');
        AcademicCalendar::assertWritable($session, 'enrolment');
        $day = $session->ends ? min(today()->toDateString(), $session->ends) : today()->toDateString();
        $levels = Standards::classLevels($school);
        foreach ($moves as $m) {
            $name = "$m->first_name $m->surname";
            $this->e->check((int) $m->destination === $school && $m->stage === 'acknowledge', "$name is not ready to be taken in here.");
            $enrolment = DB::table('enrolments')->where(['person_id' => $m->person_id, 'current' => 1])->lockForUpdate()->first();
            $this->e->check($enrolment && (int) $enrolment->unit_id === (int) $m->source && ! $enrolment->closed_on, "$name has left the old school since. Refuse this transfer.");
            $old = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->where(['pl.person_id' => $m->person_id, 'pl.current' => 1])->select('pl.*', 'c.level', 'c.session')->first();
            $this->e->check(! $old || (int) $old->session === (int) $session->id, self::other($name, $old, $session, "The old school decides under Promotion first."));
            // The same class as in the old school. Only a learner without a class is given one here.
            $level = $levels->firstWhere('id', (int) ($old->level ?? $d['level'] ?? 0));
            $this->e->check($level, $old ? "This school does not have the class of $name." : "Choose the class of $name.");
            $arms = ClassArms::of($school)[$level->id] ?? collect();
            $arm = $arms->firstWhere('id', (int) ($d['arm'] ?? 0));
            $this->e->check($arm || $arms->isEmpty(), "Choose the arm of $level->name.");
            $class = ClassArms::group($school, $level, $arm, (int) $session->id, true);
            if ($old) {
                DB::table('placements')->where('id', $old->id)->update(['current' => null, 'ends' => max($day, $old->starts)]);
            }
            $why = 'Transfer: '.DB::table('catalog')->where('id', $m->reason)->value('name');
            $new = $this->e->history('enrolments', $m->person_id, $school, ['starts' => max($day, $enrolment->starts), 'enrolment' => $this->e->ref('enrolment', 'enrolment-enrolled')->id, 'admission' => null, 'reason' => $why]);
            $this->e->history('placements', $m->person_id, $school, ['starts' => max($day, $old->starts ?? $day), 'class_id' => $class->id, 'enrolment_id' => $new, 'reason' => $why, 'definition' => json_encode(['class' => $class->name, 'session' => $session->name, 'level' => $level->name, 'policy' => null])]);
            self::carry((int) $m->person_id, $school);
            DB::table('movements')->where('id', $m->id)->update(['stage' => 'completed', 'pending' => null, 'effective' => $day, 'updated_at' => now()]);
            foreach ([$m->source, $school] as $unit) {
                Library::send('transfer.completed', (int) $unit, $m->id);
            }
        }
        Registry::audit('transfer.accepted', ['to' => $school, 'moves' => $moves->pluck('id')]);

        return $moves->count().' '.Str::plural('learner', $moves->count()).' taken in. Their earlier records came along.';
    }

    /** What has to follow a learner to the new school: the sign-in, and the private images (passport, certificates). */
    public static function carry(int $person, int $school): void
    {
        DB::table('registry_files')->where('person_id', $person)->update(['unit_id' => $school]);
        if ($user = DB::table('people')->where('id', $person)->value('user_id')) {
            LearnerLogin::belong((int) $user, $school);
        }
    }

    /** The new school refuses, or the old school takes the request back. The learner stays where they are. */
    private function stop(Request $r, int $school, string $action): string
    {
        $moves = $this->chosen($r);
        foreach ($moves as $m) {
            $this->e->check((int) ($action === 'cancel' ? $m->source : $m->destination) === $school, 'This transfer is not yours to decide.');
            $this->close($m);
        }
        Registry::audit('transfer.'.($action === 'cancel' ? 'cancelled' : 'refused'), ['school' => $school, 'moves' => $moves->pluck('id')]);

        return $moves->count().' '.Str::plural('transfer', $moves->count()).($action === 'cancel' ? ' taken back.' : ' refused. The learners stay in their school.');
    }

    private function close(object $m): void
    {
        DB::table('movements')->where('id', $m->id)->update(['stage' => 'rejected', 'pending' => null, 'updated_at' => now()]);
        Library::send('transfer.rejected', (int) $m->source, $m->id);
    }

    /** Headquarters approves or refuses, when its policy asks for approval. */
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
        Registry::audit('transfer.office_'.$action, ['moves' => $moves->pluck('id')]);

        return $moves->count().' '.Str::plural('transfer', $moves->count()).($action === 'refuse' ? ' refused.' : ' approved. The new school now takes the learners in.');
    }

    // ---- The record -------------------------------------------------------------------------------------------

    /** Everything the portal holds about a learner's schooling, whichever school it was in. */
    public static function history(int $person): array
    {
        $cards = DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->join('catalog as t', 't.id', 's.term_id')->where('s.state', 'released')->whereIn('s.id', DB::table('scores')->where('person_id', $person)->select('sheet_id'))
            ->orderBy('t.starts')->orderBy('t.position')->get(['s.id', 's.class_id', 't.name as term', 't.starts', 't.ends']);
        $ways = DB::table('promotions as m')->leftJoin('catalog as r', 'r.id', 'm.reason_id')->where(['m.person_id' => $person, 'm.live' => 1, 'm.state' => 'done'])->get(['m.from_class', 'm.outcome', 'r.name as reason'])->keyBy('from_class');
        $attendance = DB::table('attendance_marks as a')->join('attendance_registers as g', 'g.id', 'a.register_id')->join('catalog as s', 's.id', 'a.status')->where(['a.person_id' => $person, 'g.kind' => 'learner'])->whereNotNull('g.class_id')
            ->groupBy('g.class_id')->selectRaw('g.class_id, count(*) as marked, sum(s.eligible) as present')->get()->keyBy('class_id');
        $classes = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->join('catalog as s', 's.id', 'c.session')->join('units as u', 'u.id', 'c.unit_id')->leftJoin('units as o', 'o.id', 'u.parent_id')->where('pl.person_id', $person)
            ->orderByDesc('pl.starts')->orderByDesc('pl.id')->get(['pl.starts', 'pl.ends', 'pl.reason', 'pl.current', 'c.id as class_id', 'c.name as class', 's.name as session', 'u.name as school', 'o.name as lgea'])
            ->map(function ($p) use ($cards, $ways, $attendance) {
                $p->cards = $cards->where('class_id', $p->class_id)->values();
                $p->end = $ways[$p->class_id] ?? null;
                $p->days = $attendance[$p->class_id] ?? null;

                return $p;
            });

        return ['papers' => Certificates::of($person), 'classes' => $classes, 'schools' => $classes->pluck('school')->unique()->count(), 'moves' => DB::table('movements as m')->join('units as s', 's.id', 'm.source')->join('units as d', 'd.id', 'm.destination')->leftJoin('catalog as r', 'r.id', 'm.reason')
            ->where(['m.person_id' => $person, 'm.stage' => 'completed'])->orderByDesc('m.effective')->orderByDesc('m.id')->get(['m.effective', 's.name as from', 'd.name as to', 'r.name as why'])];
    }

    /** For the learner's present school and the offices above it. */
    public function record(int $id)
    {
        $p = $this->e->people('learner')->where('p.id', $id)->first();
        abort_unless($p, 404);
        Registry::audit('learner.record_viewed', ['person' => $id]);

        return view('learner-record', ['p' => DB::table('people')->find($id), 'mine' => false] + self::history($id));
    }

    /** The learner's own record. */
    public function mine()
    {
        $me = Ops::me();
        abort_unless($me && $me->kind === 'learner', 403);

        return view('learner-record', ['p' => $me, 'mine' => true] + self::history((int) $me->id));
    }
}
