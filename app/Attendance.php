<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7: daily staff and learner attendance (R14, R15).
 * Statuses, leave types and the counts-as-attended flag are Configuration Centre values. Working weekdays and
 * the edit window are scoped module policies. Closures are scoped records inherited by every unit below.
 */
class Attendance
{
    public function __construct(private Education $e) {}

    public static function statuses()
    {
        return DB::table('catalog')->where(['type' => 'attendance_status', 'active' => 1])->orderBy('position')->orderBy('id')->get();
    }

    /** Working-day test for a unit: inside a dated active term, on a configured weekday and not in a closure on the unit path. */
    public static function working(int $unit, string $day): array
    {
        $date = Carbon::parse($day);
        if ($day > today()->toDateString()) {
            return [false, 'Registers cannot be recorded for future dates.'];
        }
        if (! DB::table('catalog')->where(['type' => 'term', 'active' => 1])->where('starts', '<=', $day)->where('ends', '>=', $day)->exists()) {
            return [false, 'The date is outside every active term in the academic calendar.'];
        }
        if (! (Ops::policy($unit, 'attendance_weekdays', $day) & (1 << ($date->dayOfWeekIso - 1)))) {
            return [false, 'The date is not a configured working weekday.'];
        }
        $closure = DB::table('calendar_closures')->where('active', 1)->whereIn('unit_id', Scope::path($unit))->where('starts', '<=', $day)->where('ends', '>=', $day)->value('name');

        return $closure ? [false, "Closed: $closure."] : [true, null];
    }

    /** $whole: count the whole span as planned (future days included, no saved term needed); used for term planning. */
    public static function workingDays(int $unit, string $from, string $to, bool $whole = false): array
    {
        $days = [];
        $terms = DB::table('catalog')->where(['type' => 'term', 'active' => 1])->whereNotNull('starts')->where('starts', '<=', $to)->where('ends', '>=', $from)->get();
        $closures = DB::table('calendar_closures')->where('active', 1)->whereIn('unit_id', Scope::path($unit))->where('starts', '<=', $to)->where('ends', '>=', $from)->get();
        $last = $whole ? $to : min($to, today()->toDateString());
        // The weekday rule of each day, read once for the span (Ops::policy per day asked the database four times a day).
        $weekdays = Scope::resolver($unit, 'attendance_weekdays', $last, Ops::POLICIES['attendance_weekdays'][0]);
        for ($d = Carbon::parse($from); $d->toDateString() <= $last; $d->addDay()) {
            $s = $d->toDateString();
            if (! $whole && ! $terms->contains(fn ($t) => $t->starts <= $s && $t->ends >= $s)) {
                continue;
            }
            if ($closures->contains(fn ($c) => $c->starts <= $s && $c->ends >= $s)) {
                continue;
            }
            if ((int) $weekdays($s)->amount & (1 << ($d->dayOfWeekIso - 1))) {
                $days[] = $s;
            }
        }

        return $days;
    }

    /** Staff expected at a unit on a day: primary or secondary posting covering the day, not archived. */
    public static function staffRoster(int $unit, string $day)
    {
        $primary = DB::table('postings')->where('unit_id', $unit)->where('starts', '<=', $day)->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', $day))->select('person_id');
        $secondary = DB::table('secondary_postings')->where('unit_id', $unit)->where('starts', '<=', $day)->where('ends', '>', $day)->select('person_id');

        return DB::table('people as p')->where('p.kind', 'staff')->where(fn ($q) => $q->whereIn('p.id', $primary)->orWhereIn('p.id', $secondary))
            ->where(fn ($q) => $q->whereNull('p.archived_at')->orWhereDate('p.archived_at', '>', $day))
            ->orderBy('p.surname')->orderBy('p.first_name')->select('p.id', 'p.identifier', 'p.first_name', 'p.surname', 'p.official', 'p.gender')->get();
    }

    public static function onLeave(array $people, string $day)
    {
        return DB::table('staff_leave as l')->join('catalog as c', 'c.id', 'l.leave_type')->whereIn('l.person_id', $people)->where('l.state', 'approved')
            ->where('l.starts', '<=', $day)->where('l.ends', '>=', $day)->pluck('c.name', 'l.person_id');
    }

    private function context(Request $r): array
    {
        $d = $r->validate(['unit' => 'nullable|integer', 'kind' => 'nullable|in:staff,learner', 'class' => 'nullable|integer', 'day' => 'nullable|date_format:Y-m-d']);
        $units = Ops::units('attendance.view')->union(Ops::units('attendance.mark'));
        abort_if($units->isEmpty(), 403);
        $unit = $d['unit'] ?? $units->first(fn ($u) => $u->kind === 'school')?->id ?? $units->keys()->first();
        abort_unless($units->has($unit), 403);
        $kind = $d['kind'] ?? 'learner';
        $day = $d['day'] ?? today()->toDateString();

        return [$units, (int) $unit, $kind, $d['class'] ?? null, $day];
    }

    public function index(Request $r)
    {
        [$units, $unit, $kind, $class, $day] = $this->context($r);
        $isSchool = $units[$unit]->kind === 'school';
        $canMark = Ops::can('attendance.mark', $unit);
        $classes = $isSchool ? Ops::classes(Ops::can('attendance.mark', $unit) ? 'attendance.mark' : 'attendance.view', $unit) : collect();
        [$working, $why] = $isSchool ? self::working($unit, $day) : [false, 'Choose a school to record registers.'];
        // The copy a device keeps is filled in on a later day, so it has the form today too. The day is checked when it is sent.
        $working = $working || ($isSchool && $canMark && Offline::saving());
        $weekdays = $isSchool ? Ops::policy($unit, 'attendance_weekdays', $day) : 0;
        $register = $roster = $marks = $leave = null;
        if ($isSchool && ($kind === 'staff' || $class)) {
            if ($kind === 'learner') {
                Ops::classAllowed($canMark ? 'attendance.mark' : 'attendance.view', $class);
                $roster = Ops::roster($class, $day);
            } else {
                $roster = self::staffRoster($unit, $day);
                $leave = self::onLeave($roster->pluck('id')->all(), $day);
            }
            $register = DB::table('attendance_registers')->where(['kind' => $kind, 'unit_id' => $unit, 'class_key' => $kind === 'staff' ? 0 : $class, 'day' => $day])->first();
            $marks = $register ? DB::table('attendance_marks')->where('register_id', $register->id)->get()->keyBy('person_id') : collect();
        }
        $statuses = self::statuses();
        $editable = $register ? $register->day >= today()->subDays(Ops::policy($unit, 'attendance_edit_days'))->toDateString() : true;
        $corrections = DB::table('attendance_corrections as c')->join('attendance_registers as r', 'r.id', 'c.register_id')->join('people as p', 'p.id', 'c.person_id')
            ->whereIn('r.unit_id', Ops::below($unit))->where('c.state', 'pending')->select('c.*', 'r.day', 'r.kind', 'p.surname', 'p.first_name')->orderBy('c.id')->limit(100)->get();
        $leaves = DB::table('staff_leave as l')->join('people as p', 'p.id', 'l.person_id')->join('catalog as c', 'c.id', 'l.leave_type')->whereIn('l.unit_id', Ops::below($unit))
            ->orderByDesc('l.id')->limit(50)->select('l.*', 'p.surname', 'p.first_name', 'c.name as type')->get();
        $closures = DB::table('calendar_closures')->whereIn('unit_id', array_merge(Scope::path($unit), Ops::below($unit)))->orderByDesc('starts')->limit(50)->get();
        $leaveTypes = DB::table('catalog')->where(['type' => 'leave_type', 'active' => 1])->orderBy('position')->get();
        $staff = $isSchool && $canMark ? self::staffRoster($unit, today()->toDateString()) : collect();

        return view('operations.attendance', compact('units', 'unit', 'kind', 'class', 'day', 'classes', 'working', 'why', 'register', 'roster', 'marks', 'leave', 'statuses', 'editable', 'corrections', 'leaves', 'closures', 'leaveTypes', 'staff', 'canMark', 'isSchool', 'weekdays'));
    }

    public function save(Request $r)
    {
        $action = $r->validate(['action' => 'required|in:mark,correct,decide,leave,leave_decision,closure,closure_off'])['action'];

        return DB::transaction(fn () => $this->$action($r));
    }

    private function mark(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'kind' => 'required|in:staff,learner', 'class' => 'nullable|integer', 'day' => 'required|date_format:Y-m-d',
            'status' => 'array', 'status.*' => 'string|max:64', 'note' => 'array', 'note.*' => 'nullable|string|max:160', 'scan' => 'nullable|string|max:20000', 'default' => 'nullable|string|max:64']);
        $unit = (int) $d['unit']; // A form sends text.
        Ops::allow('attendance.mark', $unit);
        AcademicCalendar::assertDayWritable($d['day'], 'attendance', ($d['class'] ?? null) ? (int) DB::table('class_groups')->where('id', $d['class'])->value('session') : null);
        $this->e->check(DB::table('units')->where(['id' => $unit, 'kind' => 'school'])->exists(), 'Registers are recorded by schools.');
        if ($d['kind'] === 'learner') {
            $c = Ops::classAllowed('attendance.mark', (int) ($d['class'] ?? 0));
            $this->e->check((int) $c->unit_id === $unit, 'Class belongs to another school.');
            $roster = Ops::roster($c->id, $d['day']);
        } else {
            abort_unless(Ops::can('classes.all', $unit), 403);
            $roster = self::staffRoster($unit, $d['day']);
        }
        [$ok, $why] = self::working($unit, $d['day']);
        $this->e->check($ok, (string) $why);
        $this->e->check($roster->isNotEmpty(), 'Nobody is expected on this register for the date.');
        $key = ['kind' => $d['kind'], 'unit_id' => $unit, 'class_key' => $d['kind'] === 'staff' ? 0 : (int) $d['class'], 'day' => $d['day']];
        DB::table('attendance_registers')->insertOrIgnore($key + ['class_id' => $d['kind'] === 'staff' ? null : (int) $d['class'], 'submitted_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        $register = DB::table('attendance_registers')->where($key)->lockForUpdate()->first();
        $existing = DB::table('attendance_marks')->where('register_id', $register->id)->get()->keyBy('person_id');
        if ($existing->isNotEmpty()) {
            $this->e->check($d['day'] >= today()->subDays(Ops::policy($unit, 'attendance_edit_days'))->toDateString(), 'This register is closed for editing. Request an approved correction instead.');
        }
        $statuses = self::statuses()->keyBy('code');
        $input = $d['status'] ?? [];
        // QR or barcode scanner input: card verification URLs, handles or registry IDs, one per line, mark present.
        if (filled($d['scan'] ?? null)) {
            $present = $statuses->get($d['default'] ?? '') ?? $statuses->firstWhere('eligible', 1);
            $this->e->check((bool) $present, 'Configure an attendance status that counts as attended.');
            $byPerson = $roster->keyBy('id');
            $unknown = 0;
            foreach (preg_split('/\R/', trim($d['scan'])) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $person = null;
                if (preg_match('/([0-9a-f]{32})\s*$/', $line, $m)) {
                    $card = DB::table('id_cards')->where('handle_hash', hash('sha256', $m[1]))->first();
                    $person = $card && Cards::status($card) === 'valid' ? $card->person_id : null;
                } else {
                    $person = $roster->firstWhere('identifier', $line)?->id;
                }
                if ($person && $byPerson->has($person)) {
                    $input[$person] = $present->code;
                } else {
                    $unknown++;
                }
            }
            $this->e->check($unknown === 0, "$unknown scanned code(s) were not valid cards or registry IDs on this register.");
        }
        $leave = $d['kind'] === 'staff' ? self::onLeave($roster->pluck('id')->all(), $d['day']) : collect();
        $this->e->check(collect(array_keys($input))->every(fn ($id) => $roster->contains('id', (int) $id)), 'The register contains people who are not expected on this date.');
        $rows = [];
        foreach ($roster as $p) {
            if ($leave->has($p->id) && ! isset($input[$p->id])) {
                continue;
            }
            $code = $input[$p->id] ?? null;
            $this->e->check($code !== null && $statuses->has($code), 'Record a status for everyone on the register. Missing: '.$p->surname.', '.$p->first_name);
            $rows[] = ['register_id' => $register->id, 'person_id' => $p->id, 'status' => $statuses[$code]->id, 'note' => $d['note'][$p->id] ?? null, 'source' => filled($d['scan'] ?? null) ? 'scan' : 'manual'];
        }
        if ($existing->isNotEmpty()) {
            Ops::step('attendance', $register->id, 'submitted', 'edited', null, $existing->values());
        }
        DB::table('attendance_marks')->where('register_id', $register->id)->delete();
        DB::table('attendance_marks')->insert($rows);
        DB::table('attendance_registers')->where('id', $register->id)->update(['submitted_by' => auth()->id(), 'updated_at' => now()]);
        Registry::audit('attendance.saved', ['register' => $register->id, 'count' => count($rows)]);

        return redirect('/attendance?'.http_build_query(['unit' => $unit, 'kind' => $d['kind'], 'class' => $d['class'] ?? null, 'day' => $d['day']]))->with('status', count($rows).' attendance record(s) saved.');
    }

    private function correct(Request $r)
    {
        $d = $r->validate(['register' => 'required|integer', 'person' => 'required|integer', 'status' => 'required|string', 'reason' => 'required|string|min:5|max:240']);
        $reg = DB::table('attendance_registers')->lockForUpdate()->find($d['register']);
        abort_unless($reg, 404);
        AcademicCalendar::assertDayWritable($reg->day, 'attendance', $reg->class_id ? (int) DB::table('class_groups')->where('id', $reg->class_id)->value('session') : null);
        $reg->kind === 'learner' ? Ops::classAllowed('attendance.mark', $reg->class_id) : Ops::allow('attendance.mark', $reg->unit_id);
        $mark = DB::table('attendance_marks')->where(['register_id' => $reg->id, 'person_id' => $d['person']])->first();
        $roster = $reg->kind === 'learner' ? Ops::roster($reg->class_id, $reg->day) : self::staffRoster($reg->unit_id, $reg->day);
        $this->e->check($mark || $roster->contains('id', $d['person']), 'Person is not on this register.');
        $status = $this->e->ref('attendance_status', $d['status']);
        $this->e->check(! $mark || $mark->status !== $status->id, 'The status is unchanged.');
        $this->e->check(! DB::table('attendance_corrections')->where(['register_id' => $reg->id, 'person_id' => $d['person'], 'pending' => 1])->exists(), 'A correction is already pending for this person.');
        $id = DB::table('attendance_corrections')->insertGetId(['register_id' => $reg->id, 'person_id' => $d['person'], 'old_status' => $mark?->status, 'new_status' => $status->id,
            'reason' => $d['reason'], 'requested_by' => auth()->id(), 'state' => 'pending', 'pending' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('attendance-correction', $id, null, 'pending', $d['reason']);

        return back()->with('status', 'Correction submitted for approval.');
    }

    private function decide(Request $r)
    {
        \App\Impersonation::guard('attendance.correction.decide');
        $d = $r->validate(['correction' => 'required|integer', 'decision' => 'required|in:approve,reject', 'comment' => 'nullable|string|max:240']);
        $c = DB::table('attendance_corrections')->where('pending', 1)->lockForUpdate()->find($d['correction']);
        abort_unless($c, 404);
        $reg = DB::table('attendance_registers')->lockForUpdate()->find($c->register_id);
        if ($d['decision'] === 'approve') {
            AcademicCalendar::assertDayWritable($reg->day, 'attendance', $reg->class_id ? (int) DB::table('class_groups')->where('id', $reg->class_id)->value('session') : null);
        }
        Ops::allow('attendance.correct', $reg->unit_id);
        abort_if($c->requested_by === auth()->id(), 403, 'A different officer must decide the correction.');
        if ($d['decision'] === 'approve') {
            DB::table('attendance_marks')->updateOrInsert(['register_id' => $reg->id, 'person_id' => $c->person_id], ['status' => $c->new_status, 'source' => 'correct']);
        }
        DB::table('attendance_corrections')->where('id', $c->id)->update(['state' => $d['decision'] === 'approve' ? 'approved' : 'rejected', 'pending' => null, 'decided_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('attendance-correction', $c->id, 'pending', $d['decision'] === 'approve' ? 'approved' : 'rejected', $d['comment'] ?? null, ['old' => $c->old_status, 'new' => $c->new_status]);

        return back()->with('status', 'Correction '.($d['decision'] === 'approve' ? 'approved and applied.' : 'rejected.'));
    }

    private function leave(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'person' => 'required|integer', 'leave_type' => 'required|string', 'starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after_or_equal:starts', 'reason' => 'required|string|max:240']);
        Ops::allow('attendance.mark', $d['unit']);
        $this->e->check(self::staffRoster($d['unit'], $d['starts'])->contains('id', $d['person']), 'Staff member is not posted here on the start date.');
        $type = $this->e->ref('leave_type', $d['leave_type']);
        DB::table('people')->lockForUpdate()->find($d['person']);
        $this->e->check(! DB::table('staff_leave')->where('person_id', $d['person'])->whereIn('state', ['requested', 'approved'])->where('starts', '<=', $d['ends'])->where('ends', '>=', $d['starts'])->exists(), 'Leave overlaps an existing request.');
        $id = DB::table('staff_leave')->insertGetId(['person_id' => $d['person'], 'unit_id' => $d['unit'], 'leave_type' => $type->id, 'starts' => $d['starts'], 'ends' => $d['ends'], 'reason' => $d['reason'],
            'state' => 'requested', 'requested_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Ops::step('leave', $id, null, 'requested', $d['reason']);

        return back()->with('status', 'Leave request recorded.');
    }

    private function leave_decision(Request $r)
    {
        \App\Impersonation::guard('leave.decide');
        $d = $r->validate(['leave' => 'required|integer', 'decision' => 'required|in:approved,rejected,cancelled', 'comment' => 'nullable|string|max:240']);
        $l = DB::table('staff_leave')->lockForUpdate()->find($d['leave']);
        abort_unless($l && in_array($l->state, ['requested', 'approved']), 404);
        Ops::allow('attendance.leave', $l->unit_id);
        abort_if($d['decision'] !== 'cancelled' && $l->requested_by === auth()->id(), 403, 'A different officer must decide the leave.');
        $this->e->check($d['decision'] === 'cancelled' || $l->state === 'requested', 'Leave has already been decided.');
        DB::table('staff_leave')->where('id', $l->id)->update(['state' => $d['decision'], 'decided_by' => auth()->id(), 'updated_at' => now()]);
        Ops::step('leave', $l->id, $l->state, $d['decision'], $d['comment'] ?? null);

        return back()->with('status', 'Leave '.$d['decision'].'.');
    }

    private function closure(Request $r)
    {
        $d = $r->validate(['unit' => 'required|integer', 'name' => 'required|string|max:120', 'starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after_or_equal:starts']);
        Ops::allow('attendance.manage', $d['unit']);
        $id = DB::table('calendar_closures')->insertGetId(['unit_id' => $d['unit'], 'name' => $d['name'], 'starts' => $d['starts'], 'ends' => $d['ends'], 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        Registry::audit('attendance.closure', ['id' => $id] + $d);

        return back()->with('status', 'Closure saved. It applies to this unit and every unit below it.');
    }

    private function closure_off(Request $r)
    {
        $c = DB::table('calendar_closures')->lockForUpdate()->find($r->integer('closure'));
        abort_unless($c, 404);
        Ops::allow('attendance.manage', $c->unit_id);
        DB::table('calendar_closures')->where('id', $c->id)->update(['active' => 0, 'updated_at' => now()]);
        Registry::audit('attendance.closure_off', ['id' => $c->id, 'before' => $c]);

        return back()->with('status', 'Closure withdrawn. Its history is retained.');
    }

    /** Period boundaries from a period type and anchor day. Term and session periods come from the dated calendar. */
    public static function period(string $type, string $anchor, ?string $from = null, ?string $to = null): array
    {
        $a = Carbon::parse($anchor);

        return match ($type) {
            'week' => [$a->copy()->startOfWeek()->toDateString(), $a->copy()->endOfWeek()->toDateString()],
            'month' => [$a->copy()->startOfMonth()->toDateString(), $a->copy()->endOfMonth()->toDateString()],
            'term', 'session' => (function () use ($type, $anchor) {
                $p = DB::table('catalog')->where(['type' => $type, 'active' => 1])->where('starts', '<=', $anchor)->where('ends', '>=', $anchor)->orderByDesc('starts')->first();
                app(Education::class)->check((bool) $p, "No active $type contains the selected date.");

                return [$p->starts, $p->ends];
            })(),
            default => [$from ?? $anchor, $to ?? $anchor],
        };
    }

    /**
     * Aggregates per class (inside a school) or per child unit (above schools). Unreported registers are counted
     * separately from absences: a missing register adds to "missing", never to "absent".
     */
    public static function summary(int $unit, string $kind, string $from, string $to): array
    {
        $u = DB::table('units')->find($unit);
        $statuses = DB::table('catalog')->where('type', 'attendance_status')->get()->keyBy('id');
        $groups = [];
        if ($u->kind === 'school') {
            $schools = [$unit => $unit];
        } else {
            $schools = [];
            foreach (DB::table('units')->where(['parent_id' => $unit, 'active' => 1])->orderBy('name')->get() as $child) {
                foreach (DB::table('units')->whereIn('id', Ops::below($child->id))->where(['kind' => 'school', 'active' => 1])->pluck('id') as $s) {
                    $schools[$s] = $child->id;
                }
            }
        }
        $row = fn ($label) => ['label' => $label, 'expected' => 0, 'submitted' => 0, 'missing' => 0, 'present' => 0, 'absent' => 0, 'marked' => 0, 'statuses' => []];
        $missingList = [];
        $sessions = [];
        $sessionOf = [];
        foreach ($schools as $school => $groupId) {
            // Read once per school: a school with no registers yet would otherwise ask for its name on every missing day.
            $schoolName = null;
            $registers = DB::table('attendance_registers')->where(['unit_id' => $school, 'kind' => $kind])->whereBetween('day', [$from, $to])->get()->groupBy(fn ($r) => $r->class_key.'|'.$r->day);
            if ($kind === 'staff') {
                $lines = [0 => 'Staff register'];
            } else {
                $classes = DB::table('class_groups as c')->join('catalog as s', 's.id', 'c.session')->where('c.unit_id', $school)->where('s.starts', '<=', $to)->where('s.ends', '>=', $from)->get(['c.id', 'c.name', 'c.session']);
                $lines = $classes->pluck('name', 'id')->all();
                $sessionOf = $classes->pluck('session', 'id')->all();
            }
            // A school with no class and no register in the span expects nothing: its working days are not needed.
            if (! $lines && $registers->isEmpty()) {
                continue;
            }
            $days = $lines ? self::workingDays($school, $from, $to) : [];
            foreach ($lines as $line => $name) {
                $key = $u->kind === 'school' ? $line : $groupId;
                $groups[$key] ??= $row($u->kind === 'school' ? $name : DB::table('units')->where('id', $groupId)->value('name'));
                // Sessions are read once per summary, not once per class.
                $session = $kind === 'learner' ? ($sessions[$sessionOf[$line] ?? 0] ??= DB::table('catalog')->find($sessionOf[$line] ?? 0)) : null;
                foreach ($days as $day) {
                    if ($session && ($session->starts > $day || $session->ends < $day)) {
                        continue;
                    }
                    $groups[$key]['expected']++;
                    if (isset($registers["$line|$day"])) {
                        $groups[$key]['submitted']++;
                    } else {
                        $groups[$key]['missing']++;
                        if (count($missingList) < 300) {
                            $missingList[] = ['day' => $day, 'school' => $schoolName ??= DB::table('units')->where('id', $school)->value('name'), 'register' => $name];
                        }
                    }
                }
            }
            $marks = DB::table('attendance_marks as m')->join('attendance_registers as r', 'r.id', 'm.register_id')->where(['r.unit_id' => $school, 'r.kind' => $kind])
                ->whereBetween('r.day', [$from, $to])->groupBy('r.class_key', 'm.status')->selectRaw('r.class_key, m.status, count(*) as n')->get();
            foreach ($marks as $m) {
                $key = $u->kind === 'school' ? $m->class_key : $groupId;
                $groups[$key] ??= $row('Class '.$m->class_key);
                $s = $statuses[$m->status];
                $groups[$key]['marked'] += $m->n;
                $groups[$key][$s->eligible ? 'present' : 'absent'] += $m->n;
                $groups[$key]['statuses'][$s->name] = ($groups[$key]['statuses'][$s->name] ?? 0) + $m->n;
            }
        }
        foreach ($groups as &$g) {
            $g['rate'] = $g['marked'] ? round($g['present'] * 100 / $g['marked'], 1) : null;
        }

        return [array_values($groups), $missingList];
    }

    public function reports(Request $r)
    {
        $units = Ops::units('attendance.view');
        abort_if($units->isEmpty(), 403);
        $d = $r->validate(['unit' => 'nullable|integer', 'kind' => 'nullable|in:staff,learner', 'period' => 'nullable|in:week,month,term,session,custom', 'day' => 'nullable|date_format:Y-m-d',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'export' => 'nullable|in:xlsx,pdf', 'person' => 'nullable|integer']);
        $unit = (int) ($d['unit'] ?? $units->keys()->first());
        abort_unless($units->has($unit), 403);
        $kind = $d['kind'] ?? 'learner';
        $type = $d['period'] ?? 'month';
        [$from, $to] = self::period($type, $d['day'] ?? today()->toDateString(), $d['from'] ?? null, $d['to'] ?? null);
        $this->e->check(Carbon::parse($from)->diffInDays(Carbon::parse($to)) <= 400, 'Choose a period of at most 400 days.');
        [$rows, $missing] = self::summary($unit, $kind, $from, $to);
        $statusNames = self::statuses()->pluck('name')->all();
        if ($d['export'] ?? null) {
            $headers = array_merge(['Group', 'Expected registers', 'Submitted', 'Missing', 'Records', 'Attended', 'Not attended', 'Attendance %'], $statusNames);
            $data = array_map(fn ($g) => array_merge([$g['label'], $g['expected'], $g['submitted'], $g['missing'], $g['marked'], $g['present'], $g['absent'], $g['rate'] ?? ''], array_map(fn ($n) => $g['statuses'][$n] ?? 0, $statusNames)), $rows);

            return Ops::export($d['export'], ucfirst($kind).' attendance summary', $headers, $data, "attendance-$kind-$from-$to", ['Unit' => $units[$unit]->name, 'Period' => "$from to $to", 'Working weekdays policy' => Ops::policy($unit, 'attendance_weekdays')]);
        }
        $person = null;
        if ($d['person'] ?? null) {
            $person = DB::table('attendance_marks as m')->join('attendance_registers as r', 'r.id', 'm.register_id')->join('catalog as c', 'c.id', 'm.status')
                ->whereIn('r.unit_id', Ops::below($unit))->where('m.person_id', $d['person'])->whereBetween('r.day', [$from, $to])->orderBy('r.day')->select('r.day', 'c.name', 'm.note')->get();
        }

        return view('operations.attendance-reports', compact('units', 'unit', 'kind', 'type', 'from', 'to', 'rows', 'missing', 'statusNames', 'person'));
    }
}
