<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moving learners to the next session, /promotions (owner request, 19 December 2026), after the KEMIS mass promotion.
 *
 * Nobody is promoted automatically: the school picks the learners. The next class comes from "Progresses to" of the
 * class level (Primary 1 goes to Primary 2). Every learner of a class needs a decision:
 *  - promoted: to the next class;
 *  - double: to a higher class than the next one, after headquarters approves it;
 *  - repeated: the same class again, with a reason if the school gives one;
 *  - dropout: left school, with a reason;
 *  - completed: graduated from the last class (Primary 6, JSS 3). Another school takes a Primary 6 graduate in with the
 *    same user ID. Where the school has the next class itself, a promotion out of Primary 6 is a graduation too. Both get
 *    a certificate (App\Certificates).
 * A decision taken before the next session begins waits, so class lists and results of the running session stay right,
 * and is carried out by due() once it has begun. The old placement is ended and kept: old results never change.
 */
class Promotion
{
    const OUTCOMES = ['promoted' => 'Promoted', 'double' => 'Double promotion', 'repeated' => 'Repeating', 'dropout' => 'Dropped out', 'completed' => 'Graduated'];

    public function __construct(private Education $e) {}

    // ---- Sessions and classes -----------------------------------------------------------------------------------

    /** The session after one: the earliest later one that is not closed. */
    public static function nextSession(object $session): ?object
    {
        return DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where('name', '>', $session->name)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'closed'))->orderBy('name')->first();
    }

    public static function begun(?object $session): bool
    {
        return $session && ($session->starts ? $session->starts <= today()->toDateString() : (bool) $session->eligible);
    }

    /** Today, or the last day of a session that is over but not closed. */
    private static function day(object $session): string
    {
        $today = today()->toDateString();

        return $session->ends && $session->ends < $today ? $session->ends : $today;
    }

    /** What a class level goes to at a school: the next level, or null when learners finish here. */
    private static function nextLevel(int $level, $offered): ?object
    {
        $target = DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $level, 'active' => 1])->whereNotNull('target_id')->orderBy('position')->value('target_id');

        return $target ? $offered->firstWhere('id', $target) : null;
    }

    private static function pupils(int $class)
    {
        return DB::table('placements as pl')->join('people as p', 'p.id', 'pl.person_id')->join('enrolments as e', 'e.id', 'pl.enrolment_id')->leftJoin('catalog as g', 'g.id', 'p.gender')
            ->where(['pl.class_id' => $class, 'pl.current' => 1])->whereNull('e.closed_on')->whereNull('p.archived_at')->orderBy('p.surname')->orderBy('p.first_name')->orderBy('p.id')
            ->select('p.id', 'p.identifier', 'p.first_name', 'p.middle_name', 'p.surname', 'p.birth', 'p.user_id', 'g.name as gender', 'g.code as gender_code', 'pl.id as placement', 'pl.starts', 'pl.enrolment_id');
    }

    // ---- Page -------------------------------------------------------------------------------------------------

    private function schools()
    {
        return $this->e->units('learner.enrol')->where('units.kind', 'school')->leftJoin('units as l', 'l.id', 'units.parent_id')->orderBy('l.name')->orderBy('units.name')->get(['units.id', 'units.name', 'l.name as lgea']);
    }

    public function index(Request $r)
    {
        $schools = $this->schools();
        abort_if($schools->isEmpty(), 403);
        abort_if($r->filled('school') && ! $schools->contains('id', $r->integer('school')), 403);
        $school = $schools->firstWhere('id', $r->integer('school')) ?? ($schools->count() === 1 ? $schools->first() : null);
        $approve = Ops::root('promotion.approve');
        $data = ['schools' => $schools, 'school' => $school, 'pending' => $approve ? $this->pending() : collect(), 'class' => null, 'classes' => collect(), 'incoming' => collect()];
        if (! $school) {
            return view('promotions', $data);
        }
        if (Impersonation::current()?->mode !== 'view') {
            self::due((int) $school->id);
        }
        // Classes that still have learners in them, and those already dealt with.
        $classes = DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->join('catalog as l', 'l.id', 'c.level')->where('c.unit_id', $school->id)
            ->select('c.id', 'c.name', 'c.level', 'c.arm', 'c.session', 's.name as session_name')->orderByDesc('s.name')->orderBy('l.position')->orderBy('c.name')->get();
        $there = DB::table('placements as p')->join('enrolments as e', 'e.id', 'p.enrolment_id')->join('class_groups as c', 'c.id', 'p.class_id')->join('people as h', 'h.id', 'p.person_id')->whereNull('h.archived_at')
            ->where(['c.unit_id' => $school->id, 'p.current' => 1])->whereNull('e.closed_on')->groupBy('p.class_id')->selectRaw('p.class_id, count(*) n')->pluck('n', 'class_id');
        $made = DB::table('promotions')->where(['unit_id' => $school->id, 'live' => 1])->groupBy('from_class')->selectRaw("from_class, count(*) n, sum(state = 'done') done")->get()->keyBy('from_class');
        $sessions = DB::table('catalog')->whereIn('id', $classes->pluck('session')->unique())->get()->mapWithKeys(fn ($s) => [$s->id => ['next' => self::nextSession($s), 'row' => $s]]);
        $data['classes'] = $classes->map(function ($c) use ($there, $made, $sessions) {
            $c->next = $sessions[$c->session]['next'];
            $c->running = self::begun($sessions[$c->session]['row']) && AcademicCalendar::status($sessions[$c->session]['row']) !== 'closed';
            $c->decided = (int) ($made[$c->id]->n ?? 0);
            $c->total = (int) ($there[$c->id] ?? 0) + (int) ($made[$c->id]->done ?? 0);
            $c->open = $c->total - $c->decided;

            return $c;
        })->filter(fn ($c) => $c->total > 0)->values();
        $data['incoming'] = DB::table('promotions as m')->join('people as p', 'p.id', 'm.person_id')->join('units as u', 'u.id', 'm.unit_id')->join('catalog as l', 'l.id', 'm.from_level')
            ->where(['m.next_school' => $school->id, 'm.outcome' => 'completed', 'm.state' => 'done', 'm.live' => 1])->whereNull('m.accepted_at')->orderBy('u.name')->orderBy('p.surname')
            ->get(['p.id', 'p.identifier', 'p.first_name', 'p.surname', 'u.name as school', 'l.name as level']);
        $data['levels'] = $levels = Standards::classLevels((int) $school->id);
        $data['arms'] = ClassArms::of((int) $school->id);
        if ($r->filled('class')) {
            $class = $data['classes']->firstWhere('id', $r->integer('class'));
            abort_unless($class, 404);
            $data = ['class' => $class] + $this->sheet($class, $levels) + $data;
        }

        return view('promotions', $data);
    }

    /** One class: who still needs a decision, and what was decided. */
    private function sheet(object $class, $levels): array
    {
        $here = self::pupils((int) $class->id)->get();
        $made = DB::table('promotions as m')->join('people as p', 'p.id', 'm.person_id')->leftJoin('catalog as l', 'l.id', 'm.to_level')->leftJoin('school_arms as a', 'a.id', 'm.to_arm')->leftJoin('catalog as r', 'r.id', 'm.reason_id')
            ->leftJoin('units as n', 'n.id', 'm.next_school')->where(['m.from_class' => $class->id, 'm.live' => 1])->orderBy('p.surname')->orderBy('p.first_name')
            ->get(['m.*', 'p.identifier', 'p.first_name', 'p.surname', 'l.name as level', 'a.arm', 'r.name as reason', 'n.name as school']);
        $next = self::nextLevel((int) $class->level, $levels);
        $ends = Certificates::ending((int) $class->level);
        // A graduate may go to another school even when this one has the next class.
        $after = $next && ! $ends ? null : DB::table('catalog as g')->join('catalog as l', 'l.id', 'g.target_id')->where(['g.type' => 'progression', 'g.active' => 1, 'g.parent_id' => $class->level])->select('l.id', 'l.name', 'l.parent_id')->first();

        return ['open' => $here->whereNotIn('id', $made->pluck('person_id'))->values(), 'made' => $made, 'next' => $next, 'ends' => $ends, 'paper' => $ends && Certificates::settings($ends)['on'],
            'refused' => DB::table('promotions')->where(['from_class' => $class->id, 'state' => 'refused'])->pluck('id', 'person_id'),
            'level' => $levels->firstWhere('id', $class->level), 'higher' => $next ? $levels->slice($levels->search(fn ($l) => $l->id === $next->id) + 1)->values() : collect(), 'begun' => self::begun($class->next), 'after' => $after,
            'nextSchools' => $after ? DB::table('units as u')->leftJoin('units as o', 'o.id', 'u.parent_id')->where(['u.kind' => 'school', 'u.active' => 1])->whereIn('u.classification_id', DB::table('classification_levels')->where('education', $after->parent_id)->select('classification_id'))
                ->orderBy('o.name')->orderBy('u.name')->get(['u.id', 'u.name', 'o.name as lgea']) : collect(),
            'reasons' => collect(PromotionReasons::LISTS)->map(fn ($type, $outcome) => PromotionReasons::of($outcome))];
    }

    /** Double promotions headquarters has to decide. */
    private function pending()
    {
        return DB::table('promotions as m')->join('people as p', 'p.id', 'm.person_id')->join('units as u', 'u.id', 'm.unit_id')->join('catalog as f', 'f.id', 'm.from_level')->join('catalog as t', 't.id', 'm.to_level')->join('users as o', 'o.id', 'm.officer')
            ->where(['m.state' => 'pending', 'm.live' => 1])->orderBy('m.id')->limit(200)->get(['m.id', 'm.note', 'p.identifier', 'p.first_name', 'p.surname', 'u.name as school', 'f.name as from', 't.name as to', 'o.name as officer']);
    }

    // ---- Saving -----------------------------------------------------------------------------------------------

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:promoted,double,repeated,dropout,completed,arm,undo,approve,refuse,accept'])['action'];
        if (in_array($action, ['approve', 'refuse'], true)) {
            return $this->decideDouble($r, $action);
        }
        $unit = (int) $r->validate(['school' => 'required|integer', 'class' => 'nullable|integer'])['school'];
        $this->e->allow('learner.enrol', $unit);
        $message = DB::transaction(function () use ($r, $action, $unit) {
            // The lock an admission takes too: one change of classes at a time in a school.
            DB::table('units')->where('id', $unit)->lockForUpdate()->first();

            return match ($action) {
                'undo' => $this->undo($r, $unit),
                'accept' => $this->accept($r, $unit),
                'arm' => $this->moveArm($r, $unit),
                default => $this->decide($unit, $action, $r->validate(self::rules(), ['people.required' => 'Tick at least one learner.'])),
            };
        });

        return redirect('/promotions?school='.$unit.($r->filled('class') ? '&class='.$r->integer('class') : ''))->with('status', $message);
    }

    private static function rules(): array
    {
        return ['class' => 'required|integer', 'people' => 'required|array|min:1|max:500', 'people.*' => 'integer|distinct', 'arm' => 'nullable|array', 'arm.*' => 'nullable|integer', 'level' => 'nullable|integer',
            'reason' => 'nullable|integer', 'reasons' => 'nullable|array', 'reasons.*' => 'nullable|array', 'reasons.*.*' => 'nullable|integer', 'note' => 'nullable|array', 'note.*' => 'nullable|string|max:300', 'next_school' => 'nullable|integer'];
    }

    /** Records one decision for the chosen learners of a class. Also used by the sample data. */
    public function decide(int $unit, string $outcome, array $d): string
    {
        $class = DB::table('class_groups')->where('unit_id', $unit)->find((int) $d['class']);
        $this->e->check($class, 'Choose a class of this school.');
        $from = DB::table('catalog')->find($class->session);
        $to = self::nextSession($from);
        $this->e->check($to || $outcome === 'dropout', "The session after $from->name is not set up yet. Headquarters adds it under Sessions & terms.");
        $ids = array_map('intval', $d['people']);
        $people = self::pupils((int) $class->id)->whereIn('p.id', $ids)->lockForUpdate()->get();
        $this->e->check($people->count() === count($ids), 'Some of these learners are no longer in this class. Reload the page.');
        $this->e->check(! DB::table('promotions')->where(['from_session' => $from->id, 'live' => 1])->whereIn('person_id', $ids)->exists(), 'Some of these learners already have a decision. Reload the page.');
        $moving = DB::table('movements as m')->join('people as p', 'p.id', 'm.person_id')->where('m.pending', 1)->whereIn('m.person_id', $ids)->value('p.first_name');
        $this->e->check(! $moving, "$moving has a transfer waiting. Finish the transfer first.");
        $levels = Standards::classLevels($unit);
        $next = self::nextLevel((int) $class->level, $levels);
        // Reasons for leaving and repeating come from a list and are never typed, so the figures can be compared (owner).
        $note = $outcome === 'double' ? (trim((string) ($d['note']['double'] ?? '')) ?: null) : null;
        $row = ['unit_id' => $unit, 'from_class' => $class->id, 'from_session' => $from->id, 'from_level' => $class->level, 'outcome' => $outcome, 'to_session' => $to->id ?? null, 'note' => $note];
        $state = 'waiting';
        $where = '';
        $why = [];
        if (isset(PromotionReasons::LISTS[$outcome])) {
            // Every learner has a reason of their own. One "reason" for all is only used by the sample data.
            $known = PromotionReasons::of($outcome)->keyBy('id');
            $why = $people->mapWithKeys(fn ($p) => [$p->id => (int) ($d['reasons'][$outcome][$p->id] ?? $d['reason'] ?? 0) ?: null]);
            $this->e->check($why->filter()->every(fn ($id) => isset($known[$id])), 'Choose the reasons from the list. Reload the page if it was changed.');
        }
        if ($outcome === 'dropout') {
            $none = $people->reject(fn ($p) => $why[$p->id])->values();
            $this->e->check($none->isEmpty(), $none->isEmpty() ? '' : 'Choose why '.$none[0]->first_name.' '.$none[0]->surname.($none->count() > 1 ? ' and '.($none->count() - 1).' more' : '').' dropped out.');
            // Someone who leaves while the session still runs is counted in that session.
            $row['to_session'] = self::begun($to) && ! $from->eligible ? $to->id : null;
        } elseif ($outcome === 'completed') {
            $this->e->check(! $next || Certificates::ending((int) $class->level), 'Learners of this class still have a next class in this school.');
            $school = (int) ($d['next_school'] ?? 0);
            $this->e->check(! $school || DB::table('units')->where(['id' => $school, 'kind' => 'school', 'active' => 1])->where('id', '!=', $unit)->exists(), 'Choose the next school from the list.');
            $row['next_school'] = $school ?: null;
        } else {
            $level = match ($outcome) {
                'promoted' => $next,
                'repeated' => $levels->firstWhere('id', $class->level),
                'double' => $next ? $levels->slice($levels->search(fn ($l) => $l->id === $next->id) + 1)->firstWhere('id', (int) ($d['level'] ?? 0)) : null,
            };
            $this->e->check($level, $outcome === 'double' ? 'Choose a class above the next one.' : 'This school has no next class for these learners. Mark them as graduated.');
            $arms = ClassArms::of($unit)[$level->id] ?? collect();
            $arm = $arms->firstWhere('id', (int) ($d['arm'][$outcome] ?? 0));
            $this->e->check($arm || $arms->isEmpty(), "Choose the arm of $level->name.");
            $row += ['to_level' => $level->id, 'to_arm' => $arm->id ?? null];
            $where = ClassArms::name($level->name, $arm->arm ?? null)." in $to->name";
            if ($outcome === 'double') {
                $this->e->check($note, 'Write why this learner should skip a class.');
                $state = Ops::root('promotion.approve') ? 'waiting' : 'pending';
            }
        }
        foreach ($people as $p) {
            $id = DB::table('promotions')->insertGetId($row + ['person_id' => $p->id, 'reason_id' => $why[$p->id] ?? null, 'state' => $state, 'officer' => auth()->id(), 'approver' => $outcome === 'double' && $state === 'waiting' ? auth()->id() : null, 'created_at' => now(), 'updated_at' => now()]);
            if ($state === 'waiting' && ($outcome === 'dropout' || self::begun($to))) {
                $this->carryOut((int) $id);
            }
        }
        $papers = in_array($outcome, ['completed', 'promoted'], true) ? DB::table('certificates as c')->join('promotions as m', 'm.id', 'c.promotion_id')->where(['m.from_class' => $class->id, 'c.live' => 1])->whereIn('m.person_id', $ids)->count() : 0;
        Registry::audit('promotion.'.$outcome, ['unit' => $unit, 'class' => $class->id, 'people' => $ids, 'state' => $state]);
        $n = count($ids).' '.Str::plural('learner', count($ids));
        if ($state === 'pending') {
            return "$n sent to headquarters for double promotion to $where.";
        }
        $later = $outcome !== 'dropout' && ! self::begun($to) ? " This takes effect when $to->name begins".($to->starts ? ' on '.date('j F Y', strtotime($to->starts)) : '').'.' : '';

        return match ($outcome) {
            'promoted' => "$n promoted to $where.",
            'double' => "$n moved up to $where.",
            'repeated' => "$n repeating $where.",
            'dropout' => "$n recorded as dropped out.",
            'completed' => "$n graduated.",
        }.$later.($papers ? ' '.($papers === 1 ? 'The certificate is' : "$papers certificates are").' ready under Graduates.' : '');
    }

    /** Carries out a decision: the new class, or the end of the enrolment. */
    private function carryOut(int $id): void
    {
        $m = DB::table('promotions')->lockForUpdate()->find($id);
        $old = DB::table('placements')->where(['person_id' => $m->person_id, 'current' => 1])->lockForUpdate()->first();
        $enrolment = DB::table('enrolments')->where(['person_id' => $m->person_id, 'current' => 1])->lockForUpdate()->first();
        $this->e->check($old && (int) $old->class_id === (int) $m->from_class && ! $enrolment->closed_on, 'The learner is no longer in that class.');
        $done = ['state' => 'done', 'done_at' => now(), 'updated_at' => now(), 'old_placement' => $old->id];
        if (in_array($m->outcome, ['dropout', 'completed'], true)) {
            $day = max(today()->toDateString(), $old->starts);
            DB::table('placements')->where('id', $old->id)->update(['ends' => $day, 'current' => null]);
            DB::table('enrolments')->where('id', $enrolment->id)->update(['enrolment' => $this->e->ref('enrolment', $m->outcome === 'dropout' ? 'enrolment-dropped-out' : 'enrolment-completed')->id, 'closed_on' => $day]);
            // A graduate can still sign in for report cards and the certificate.
            if ($m->outcome === 'dropout') {
                LearnerLogin::allow(DB::table('people')->where('id', $m->person_id)->value('user_id'), false);
            }
        } else {
            $session = DB::table('catalog')->find($m->to_session);
            AcademicCalendar::assertWritable($session, 'enrolment');
            $level = DB::table('catalog')->find($m->to_level);
            $arm = $m->to_arm ? DB::table('school_arms')->find($m->to_arm) : null;
            $this->e->check($arm || (ClassArms::of((int) $m->unit_id)[$level->id] ?? collect())->isEmpty(), "The arms of $level->name changed. Take the decision back and choose the arm again.");
            $class = ClassArms::group((int) $m->unit_id, $level, $arm, (int) $session->id, true);
            $policy = $m->outcome === 'promoted' ? DB::table('catalog')->where(['type' => 'progression', 'parent_id' => $m->from_level, 'target_id' => $level->id])->first() : null;
            $done['new_placement'] = $this->e->history('placements', $m->person_id, (int) $m->unit_id, ['starts' => self::day($session), 'class_id' => $class->id, 'enrolment_id' => $enrolment->id, 'progression' => $policy->id ?? null,
                'reason' => self::OUTCOMES[$m->outcome], 'definition' => self::definition($class, $session, $level, $policy)]);
        }
        DB::table('promotions')->where('id', $id)->update($done);
        Certificates::issue($id);
    }

    private static function definition(object $class, object $session, object $level, ?object $policy = null): string
    {
        return json_encode(['class' => $class->name, 'session' => $session->name, 'level' => $level->name, 'policy' => $policy]);
    }

    /** Carries out the decisions whose session has begun. Returns how many. One that cannot be carried out is left. */
    public static function due(?int $unit = null): int
    {
        $today = today()->toDateString();
        $ids = DB::table('promotions as m')->join('catalog as s', 's.id', 'm.to_session')->where(['m.state' => 'waiting', 'm.live' => 1])->when($unit, fn ($q) => $q->where('m.unit_id', $unit))
            ->where(fn ($q) => $q->where('s.starts', '<=', $today)->orWhere(fn ($b) => $b->whereNull('s.starts')->where('s.eligible', 1)))->orderBy('m.id')->pluck('m.id');
        $me = app(self::class);
        $done = 0;
        foreach ($ids as $id) {
            try {
                DB::transaction(fn () => $me->carryOut((int) $id));
                $done++;
            } catch (\Illuminate\Validation\ValidationException) {
                // The school still sees this one as waiting, and can take it back.
            }
        }
        $done && Registry::audit('promotion.carried_out', ['unit' => $unit, 'count' => $done]);

        return $done;
    }

    /** Takes a decision back, as long as nothing was recorded for the learner in the new class. */
    private function undo(Request $r, int $unit): string
    {
        $m = DB::table('promotions')->where(['unit_id' => $unit, 'live' => 1])->lockForUpdate()->find($r->validate(['id' => 'required|integer'])['id']);
        $this->e->check($m, 'This decision was already taken back.');
        $p = DB::table('people')->find($m->person_id);
        $name = "$p->first_name $p->surname";
        if ($m->state === 'done') {
            $now = DB::table('placements')->where(['person_id' => $p->id, 'current' => 1])->first();
            $enrolment = DB::table('enrolments')->where(['person_id' => $p->id, 'current' => 1])->first();
            $this->e->check((int) $enrolment->unit_id === $unit && ! $m->accepted_at, "$name was already taken in again, so this cannot be undone.");
            if ($m->new_placement) {
                $this->e->check($now && (int) $now->id === (int) $m->new_placement, "$name has moved on since, so this cannot be undone.");
                $this->e->check(! self::recorded((int) $p->id, (int) $now->class_id), "$name already has scores or attendance in the new class, so this cannot be undone.");
                DB::table('promotions')->where('id', $m->id)->update(['new_placement' => null]);
                DB::table('placements')->where('id', $now->id)->delete();
            } else {
                $this->e->check(! $now && $enrolment->closed_on, "$name is already back in a class, so this cannot be undone.");
                DB::table('enrolments')->where('id', $enrolment->id)->update(['enrolment' => $this->e->ref('enrolment', 'enrolment-enrolled')->id, 'closed_on' => null]);
                LearnerLogin::allow($p->user_id, true);
            }
            DB::table('placements')->where('id', $m->old_placement)->update(['current' => 1, 'ends' => null]);
        }
        Certificates::withdraw((int) $m->id);
        DB::table('promotions')->where('id', $m->id)->delete();
        Registry::audit('promotion.undone', ['unit' => $unit, 'person' => $p->id, 'outcome' => $m->outcome, 'state' => $m->state]);

        return "The decision for $name was taken back.";
    }

    private static function recorded(int $person, int $class): bool
    {
        return DB::table('scores as s')->join('result_sheets as t', 't.id', 's.sheet_id')->where(['s.person_id' => $person, 't.class_id' => $class])->exists()
            || DB::table('attendance_marks as a')->join('attendance_registers as g', 'g.id', 'a.register_id')->where(['a.person_id' => $person, 'g.class_id' => $class])->exists();
    }

    /** Another arm of the same class in the same session. This is not a promotion. */
    private function moveArm(Request $r, int $unit): string
    {
        $d = $r->validate(self::rules(), ['people.required' => 'Tick at least one learner.']);
        $class = DB::table('class_groups')->where('unit_id', $unit)->find((int) $d['class']);
        $this->e->check($class, 'Choose a class of this school.');
        $session = DB::table('catalog')->find($class->session);
        AcademicCalendar::assertWritable($session, 'enrolment');
        $this->e->check(self::begun($session), 'This session has not begun.');
        $arm = (ClassArms::of($unit)[$class->level] ?? collect())->firstWhere('id', (int) ($d['arm']['arm'] ?? 0));
        $this->e->check($arm && (int) $arm->id !== (int) $class->arm, 'Choose another arm.');
        $people = self::pupils((int) $class->id)->whereIn('p.id', $d['people'])->get();
        $this->e->check($people->count() === count($d['people']), 'Some of these learners are no longer in this class. Reload the page.');
        $this->e->check(! DB::table('promotions')->where(['from_class' => $class->id, 'live' => 1])->whereIn('person_id', $d['people'])->exists(), 'Take back the promotion decision first.');
        $scored = DB::table('scores as s')->join('result_sheets as t', 't.id', 's.sheet_id')->join('people as p', 'p.id', 's.person_id')->where('t.class_id', $class->id)->whereIn('s.person_id', $d['people'])->value('p.first_name');
        $this->e->check(! $scored, "$scored already has scores in $class->name this session, so the arm can only change next session.");
        $level = DB::table('catalog')->find($class->level);
        $to = ClassArms::group($unit, $level, $arm, (int) $session->id, true);
        foreach ($people as $p) {
            $this->e->history('placements', $p->id, $unit, ['starts' => self::day($session), 'class_id' => $to->id, 'enrolment_id' => $p->enrolment_id, 'reason' => 'Moved to another arm', 'definition' => self::definition($to, $session, $level)]);
        }
        Registry::audit('promotion.arm', ['unit' => $unit, 'from' => $class->id, 'to' => $to->id, 'people' => $d['people']]);

        return $people->count().' '.Str::plural('learner', $people->count())." moved to $to->name.";
    }

    private function decideDouble(Request $r, string $action)
    {
        abort_unless(Ops::root('promotion.approve'), 403);
        $id = $r->validate(['id' => 'required|integer'])['id'];
        $message = DB::transaction(function () use ($id, $action) {
            $m = DB::table('promotions')->where(['state' => 'pending', 'live' => 1])->lockForUpdate()->find($id);
            $this->e->check($m, 'This request was already decided.');
            $name = DB::table('people')->where('id', $m->person_id)->value('first_name');
            if ($action === 'refuse') {
                DB::table('promotions')->where('id', $id)->update(['state' => 'refused', 'live' => null, 'approver' => auth()->id(), 'updated_at' => now()]);
            } else {
                DB::table('promotions')->where('id', $id)->update(['state' => 'waiting', 'approver' => auth()->id(), 'updated_at' => now()]);
                if (self::begun(DB::table('catalog')->find($m->to_session))) {
                    $this->carryOut((int) $id);
                }
            }
            Registry::audit('promotion.double_'.($action === 'refuse' ? 'refused' : 'approved'), ['promotion' => $id, 'person' => $m->person_id, 'unit' => $m->unit_id]);

            return $action === 'refuse' ? "Double promotion of $name refused. The school decides again: the next class, or repeating." : "Double promotion of $name approved.";
        });

        return back()->with('status', $message);
    }

    /** Takes in learners who finished another school, or who left and come back. The user ID and password stay the same. */
    private function accept(Request $r, int $unit): string
    {
        $d = $r->validate(['people' => 'nullable|array|max:500', 'people.*' => 'integer|distinct', 'identifier' => 'nullable|string|max:40', 'to_level' => 'required|integer', 'to_arm' => 'nullable|integer'], ['to_level.required' => 'Choose the class.']);
        $level = Standards::classLevels($unit)->firstWhere('id', (int) $d['to_level']);
        $this->e->check($level, 'Choose a class of this school.');
        $arms = ClassArms::of($unit)[$level->id] ?? collect();
        $arm = $arms->firstWhere('id', (int) ($d['to_arm'] ?? 0));
        $this->e->check($arm || $arms->isEmpty(), "Choose the arm of $level->name.");
        $ids = $d['people'] ?? [];
        if ($ids) {
            $ok = DB::table('promotions')->where(['next_school' => $unit, 'outcome' => 'completed', 'state' => 'done', 'live' => 1])->whereNull('accepted_at')->whereIn('person_id', $ids)->distinct()->count('person_id');
            $this->e->check($ok === count($ids), 'Some of these learners were already taken in. Reload the page.');
        } else {
            $this->e->check(filled($d['identifier'] ?? null), 'Tick learners, or write a user ID.');
            $person = DB::table('people')->where(['kind' => 'learner', 'identifier' => strtoupper(preg_replace('/\s+/', '', $d['identifier']))])->whereNull('archived_at')->value('id');
            $this->e->check($person, 'No learner has this user ID.');
            $ids = [$person];
        }
        $session = self::intake($ids);
        $this->e->check($session && self::begun($session), 'No session has begun.');
        AcademicCalendar::assertWritable($session, 'enrolment');
        $class = ClassArms::group($unit, $level, $arm, (int) $session->id, true);
        $enrolled = $this->e->ref('enrolment', 'enrolment-enrolled')->id;
        $day = self::day($session);
        foreach ($ids as $id) {
            $p = DB::table('people')->find($id);
            $old = DB::table('enrolments')->where(['person_id' => $id, 'current' => 1])->lockForUpdate()->first();
            $this->e->check($old?->closed_on, "$p->first_name is still enrolled in a school. Use a transfer.");
            if ((int) $old->unit_id === $unit) {
                DB::table('enrolments')->where('id', $old->id)->update(['enrolment' => $enrolled, 'closed_on' => null]);
                $enrolment = $old->id;
            } else {
                $enrolment = $this->e->history('enrolments', $id, $unit, ['starts' => $day, 'enrolment' => $enrolled, 'admission' => null, 'reason' => 'Taken in from another school']);
            }
            $this->e->history('placements', $id, $unit, ['starts' => $day, 'class_id' => $class->id, 'enrolment_id' => $enrolment, 'reason' => 'Taken in', 'definition' => self::definition($class, $session, $level)]);
            DB::table('promotions')->where(['person_id' => $id, 'live' => 1])->whereIn('outcome', ['completed', 'dropout'])->whereNull('accepted_at')->update(['accepted_at' => now()]);
            if ($p->user_id) {
                LearnerLogin::allow((int) $p->user_id, true);
            }
            Transfers::carry((int) $id, $unit);
        }
        Registry::audit('promotion.accepted', ['unit' => $unit, 'class' => $class->id, 'people' => $ids]);

        return count($ids).' '.Str::plural('learner', count($ids))." taken into $class->name.";
    }

    /** The session learners are taken into: the one they finished their old school for, when that is later than the current one. */
    private static function intake(array $people): ?object
    {
        $now = AcademicCalendar::current('session');
        $for = DB::table('promotions as m')->join('catalog as s', 's.id', 'm.to_session')->whereIn('m.person_id', $people)->where(['m.outcome' => 'completed', 'm.state' => 'done', 'm.live' => 1])->whereNull('m.accepted_at')->orderByDesc('s.name')->first('s.*');

        return $for && (! $now || $for->name > $now->name) ? $for : $now;
    }

    /** A promotion made on the learner's own profile is recorded here too. */
    public static function note(int $person, int $unit, object $old, int $new): void
    {
        $from = DB::table('class_groups')->find($old->class_id);
        $to = DB::table('class_groups as c')->join('placements as p', 'p.class_id', 'c.id')->where('p.id', $new)->select('c.*')->first();
        if ((int) $from->session !== (int) $to->session) {
            $old_one = DB::table('promotions')->where(['person_id' => $person, 'from_session' => $from->session, 'live' => 1])->value('id');
            $old_one && Certificates::withdraw((int) $old_one);
            DB::table('promotions')->where('id', $old_one)->delete();
            $id = DB::table('promotions')->insertGetId(['person_id' => $person, 'unit_id' => $unit, 'from_class' => $from->id, 'from_session' => $from->session, 'from_level' => $from->level, 'outcome' => 'promoted', 'state' => 'done', 'to_session' => $to->session,
                'to_level' => $to->level, 'to_arm' => $to->arm, 'old_placement' => $old->id, 'new_placement' => $new, 'officer' => auth()->id(), 'done_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            Certificates::issue((int) $id);
        }
    }
}
