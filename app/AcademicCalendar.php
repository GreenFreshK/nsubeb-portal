<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 4A academic calendar under HQ control. Sessions and terms are catalog rows (type session / term,
 * term.parent_id = session). Lifecycle: planned -> open -> closed (status column; null means open for rows
 * created before Phase 4A). Current = the catalog eligible flag, exactly one session and one term.
 *
 * assertWritable() is the single guard every write path calls. What a closed session or term blocks is a
 * versioned policy matrix (definitions family calendar_policy, code matrix, at an HQ unit); DEFAULTS apply
 * until HQ publishes one.
 */
class AcademicCalendar
{
    const STATUSES = ['planned', 'open', 'closed'];

    // activity => [label, blocked when the session is closed, blocked when the term is closed]
    const DEFAULTS = [
        'enrolment' => ['Admission, enrolment and class placement', 1, 0],
        'class_subjects' => ['Class subjects and subject teachers', 1, 0],
        'score_entry' => ['Score entry, score upload and revisions', 1, 1],
        'cbt_transfer' => ['Transfer of CBT scores into results', 1, 1],
        'formal_cbt' => ['Formal CBT: create, publish and attempt', 1, 1],
        'cbt_practice' => ['Practice CBT and revision', 0, 0],
        'attendance' => ['Attendance marking and corrections', 1, 1],
        'lesson_notes' => ['Lesson notes and diary entries', 1, 1],
        'result_approval' => ['Result approval and return', 0, 0],
        'result_publication' => ['Result publication (release)', 0, 0],
        'report_printing' => ['Report printing and viewing', 0, 0],
    ];

    /** The live matrix: activity => ['label', 'session' => bool, 'term' => bool]. */
    public static function matrix(): array
    {
        $hq = (int) DB::table('units')->where(['kind' => 'hq', 'active' => 1])->orderBy('id')->value('id');
        $row = $hq ? Ops::definitions('calendar_policy', $hq)->firstWhere('code', 'matrix') : null;
        $saved = $row ? json_decode($row->body, true) : [];
        $out = [];
        foreach (self::DEFAULTS as $key => [$label, $session, $term]) {
            $out[$key] = ['label' => $label, 'session' => (bool) ($saved[$key]['session'] ?? $session), 'term' => (bool) ($saved[$key]['term'] ?? $term)];
        }

        return $out;
    }

    public static function status($row): string
    {
        return $row?->status ?: 'open';
    }

    public static function period($id)
    {
        return is_object($id) ? $id : DB::table('catalog')->whereIn('type', ['session', 'term'])->find($id);
    }

    public static function sessionForDay(string $day)
    {
        return DB::table('catalog')->where(['type' => 'session', 'active' => 1])->where('starts', '<=', $day)->where('ends', '>=', $day)->orderByDesc('starts')->first();
    }

    /**
     * Dated terms for a choice of term, newest first, each with the name of its session (a term name alone, such as
     * "First Term", is the same in every session). Only sessions of the calendar (code 2025-2026), never rows that
     * tests left behind.
     */
    public static function datedTerms()
    {
        return DB::table('catalog as t')->join('catalog as s', 's.id', '=', 't.parent_id')
            ->where(['t.type' => 'term', 't.active' => 1, 's.type' => 'session', 's.active' => 1])->whereNotNull('t.starts')->where('s.code', 'regexp', '^[0-9]{4}-[0-9]{4}$')
            ->orderByDesc('t.starts')->get(['t.*', 's.name as session_name']);
    }

    public static function termForDay(string $day, ?int $session = null)
    {
        return DB::table('catalog')->where(['type' => 'term', 'active' => 1])->when($session, fn ($q) => $q->where('parent_id', $session))
            ->where('starts', '<=', $day)->where('ends', '>=', $day)->orderByDesc('starts')->first();
    }

    /**
     * Refuses the activity when the matrix blocks it for a closed term or a closed session. $period is a term or
     * a session (id or row); for a term, its session is checked too. Null (no calendar row) means no restriction.
     */
    public static function assertWritable($period, string $activity): void
    {
        abort_unless(isset(self::DEFAULTS[$activity]), 500, 'Unknown calendar activity.');
        $row = $period ? self::period($period) : null;
        if (! $row) {
            return;
        }
        $rules = self::matrix()[$activity];
        $session = $row->type === 'session' ? $row : DB::table('catalog')->find($row->parent_id);
        if ($row->type === 'term' && $rules['term'] && self::status($row) === 'closed') {
            self::refuse("{$row->name} is closed. ".self::DEFAULTS[$activity][0].' is not allowed in a closed term.', $activity, $row);
        }
        if ($session && $rules['session'] && self::status($session) === 'closed') {
            self::refuse("Session {$session->name} is closed. ".self::DEFAULTS[$activity][0].' is not allowed in a closed session.', $activity, $session);
        }
    }

    /** For write paths that only know a date: checks the term (and session) containing it. */
    public static function assertDayWritable(string $day, string $activity, ?int $session = null): void
    {
        $term = self::termForDay($day, $session);
        if ($term) {
            self::assertWritable($term, $activity);
        } elseif ($s = ($session ? self::period($session) : self::sessionForDay($day))) {
            self::assertWritable($s, $activity);
        }
    }

    private static function refuse(string $message, string $activity, $row): void
    {
        throw ValidationException::withMessages(['calendar' => $message]);
    }

    /** Planned working days in the whole term: weekdays (per policy) less closures and holidays. */
    public static function workingDays($term, int $unit): int
    {
        $term = self::period($term);
        if (! $term?->starts || ! $term->ends) {
            return 0;
        }
        $days = Attendance::workingDays($unit, $term->starts, $term->ends, true);

        return count($days);
    }

    /** Times school opened in a term: the figure HQ entered (catalog.days), otherwise the computed working days. */
    public static function timesOpened($term, int $unit): int
    {
        $term = self::period($term);

        return $term && $term->days !== null ? (int) $term->days : self::workingDays($term, $unit);
    }

    /** A session has no dates of its own: its span is kept equal to its first term start and last term end. */
    public static function spanFromTerms(int $session): void
    {
        $span = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $session, 'active' => 1])->selectRaw('min(starts) s, max(ends) e')->first();
        DB::table('catalog')->where('id', $session)->update(['starts' => $span->s, 'ends' => $span->e]);
    }

    /** Term names by position. HQ records only the term (by its number), its vacation, resumption and times school opened. */
    const TERM_NAMES = [1 => 'First Term', 2 => 'Second Term', 3 => 'Third Term'];

    /**
     * Terms recorded by HQ (those with a vacation date) in calendar order. Their internal start and end are derived:
     * a term ends on its vacation date and begins on the previous term's resumption date. The earliest term has no
     * previous term, so its start stays as recorded (it may be unknown). Session spans follow (spanFromTerms).
     */
    public static function recordedTerms(?int $except = null)
    {
        return DB::table('catalog as t')->join('catalog as s', 's.id', '=', 't.parent_id')
            ->where(['t.type' => 'term', 't.active' => 1, 's.active' => 1])->whereNotNull('t.vacation')->where('t.id', '!=', $except ?? 0)
            ->orderBy('s.code')->orderBy('t.position')->get(['t.*', 's.code as session_code']);
    }

    public static function deriveTermDates(): void
    {
        $prev = null;
        $sessions = [];
        foreach (self::recordedTerms() as $t) {
            $starts = $prev ? ($prev->resumption ?? \Carbon\Carbon::parse($prev->vacation)->addDay()->toDateString()) : $t->starts;
            if ($starts !== $t->starts || $t->vacation !== $t->ends) {
                DB::table('catalog')->where('id', $t->id)->update(['starts' => $starts, 'ends' => $t->vacation]);
            }
            $sessions[$t->parent_id] = true;
            $prev = $t;
        }
        foreach (array_keys($sessions) as $id) {
            self::spanFromTerms($id);
        }
    }

    // ---- HQ lifecycle --------------------------------------------------------------------------------------

    private static function hq(string $right): void
    {
        abort_unless(app(Registry::class)->root(auth()->user(), $right), 403);
    }

    public static function setStatus(int $id, string $to, ?string $reason = null): void
    {
        Impersonation::guard($to === 'closed' ? 'calendar.close' : 'calendar.reopen');
        $row = DB::table('catalog')->whereIn('type', ['session', 'term'])->lockForUpdate()->find($id);
        abort_unless($row && in_array($to, self::STATUSES, true), 404);
        $from = self::status($row);
        $reopen = $from === 'closed' && $to !== 'closed';
        self::hq($reopen ? 'calendar.reopen' : 'calendar.manage');
        $e = app(Education::class);
        $e->check($from !== $to, 'The period already has this status.');
        if ($to === 'closed' || $reopen) {
            $e->check(strlen(trim((string) $reason)) >= 5, 'Give a reason of at least 5 characters.');
        }
        if ($row->type === 'term' && $to === 'open') {
            $e->check(self::status(DB::table('catalog')->find($row->parent_id)) !== 'closed', 'Reopen the session before opening one of its terms.');
        }
        $ids = [$id];
        if ($row->type === 'session' && $to === 'closed') {
            $ids = array_merge($ids, DB::table('catalog')->where(['type' => 'term', 'parent_id' => $id])->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'closed'))->pluck('id')->all());
        }
        DB::table('catalog')->whereIn('id', $ids)->update(['status' => $to]);
        Results::lockOld();
        Registry::audit($reopen ? 'calendar.reopened' : 'calendar.'.$to, ['period' => $id, 'type' => $row->type, 'from' => $from, 'to' => $to, 'reason' => $reason, 'cascade' => array_values(array_diff($ids, [$id]))]);
    }

    /**
     * Why a session cannot be deleted. Only records block it, whatever its status: it has classes (and learners placed
     * in them), another table refers to it or to one of its terms, or a standard (the curriculum) names it.
     */
    public static function deleteBlockers($session): array
    {
        $s = self::period($session);
        if (! $s || $s->type !== 'session') {
            return ['Unknown session.'];
        }
        // Only records block a delete (owner rule, 18 December 2026): status, being current or being closed do not.
        $why = [];
        $terms = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $s->id])->pluck('id');
        $classes = DB::table('class_groups')->where('session', $s->id)->pluck('id');
        if ($classes->isNotEmpty()) {
            $learners = DB::table('placements')->whereIn('class_id', $classes)->distinct()->count('person_id');
            $why[] = $classes->count().' class(es) are set up in it'.($learners ? " with $learners learner(s) placed" : '').'.';
        }
        // Every other table that points at the session or one of its terms (results, CBT, lesson notes, schemes, ...).
        $ids = $terms->push($s->id)->all();
        $labels = ['result_sheets' => 'result sheet(s)', 'cbt_tests' => 'CBT test(s)', 'lesson_notes' => 'lesson note(s)', 'schemes' => 'scheme(s) of work'] + Standards::USED_BY;
        $fks = DB::table('information_schema.key_column_usage')->where('table_schema', DB::getDatabaseName())->where('referenced_table_name', 'catalog')->selectRaw('table_name as t, column_name as c')->get();
        foreach ($fks as $fk) {
            if (($fk->t === 'catalog' && $fk->c === 'parent_id') || $fk->t === 'class_groups') {
                continue;
            }
            ($n = DB::table($fk->t)->whereIn($fk->c, $ids)->count()) && $why[] = "It has $n ".($labels[$fk->t] ?? str_replace('_', ' ', $fk->t).' record(s)').'.';
        }
        $standards = DB::table('definitions')->whereIn('family', ['curriculum', 'grading_system', 'assessment_scheme'])
            ->where(fn ($q) => $q->where('code', 'like', $s->code.'.%')->orWhere('body', 'like', '%"'.$s->code.'"%'))->distinct()->pluck('title');
        $standards->isNotEmpty() && $why[] = 'Standards refer to it: '.$standards->implode(', ').'.';

        return $why;
    }

    /** Deletes a session that has no records, with its terms. No reason is asked; the audit keeps the deleted rows. */
    public static function deleteSession(int $id): string
    {
        Impersonation::guard('calendar.delete');
        self::hq('calendar.manage');
        $s = DB::table('catalog')->where('type', 'session')->lockForUpdate()->find($id);
        abort_unless($s, 404);
        $e = app(Education::class);
        $why = self::deleteBlockers($s);
        $e->check(! $why, 'This session cannot be deleted. '.implode(' ', $why));
        $terms = DB::table('catalog')->where(['type' => 'term', 'parent_id' => $s->id])->lockForUpdate()->get();
        DB::table('catalog')->whereIn('id', $terms->pluck('id'))->delete();
        DB::table('catalog')->where('id', $s->id)->delete();
        self::deriveTermDates();
        Registry::audit('calendar.session.deleted', ['session' => $s, 'terms' => $terms]);

        return $s->name;
    }

    /** Marks one session or one term current. Exactly one of each; the current term must belong to the current session. */
    public static function makeCurrent(int $id): void
    {
        Impersonation::guard('calendar.current');
        self::hq('calendar.manage');
        $row = DB::table('catalog')->whereIn('type', ['session', 'term'])->lockForUpdate()->find($id);
        abort_unless($row, 404);
        $e = app(Education::class);
        $e->check(self::status($row) !== 'closed', 'A closed period cannot be current.');
        if ($row->type === 'term') {
            $e->check((bool) DB::table('catalog')->where(['id' => $row->parent_id, 'eligible' => 1])->exists(), 'Make the session current first.');
        }
        DB::table('catalog')->where('type', $row->type)->where('eligible', 1)->update(['eligible' => 0]);
        DB::table('catalog')->where('id', $id)->update(['eligible' => 1]);
        if ($row->type === 'session') {
            DB::table('catalog')->where(['type' => 'term', 'eligible' => 1])->where('parent_id', '!=', $id)->update(['eligible' => 0]);
            Results::lockOld();
            Promotion::due();
        }
        Registry::audit('calendar.current', ['period' => $id, 'type' => $row->type]);
    }

    public static function current(string $type)
    {
        return DB::table('catalog')->where(['type' => $type, 'eligible' => 1, 'active' => 1])->first();
    }

    /** Pre-close checklist: schools with open result sheets, schools with no learner register, pending transfers. */
    public static function checklist(int $id): array
    {
        $row = self::period($id);
        $terms = $row->type === 'session' ? DB::table('catalog')->where(['type' => 'term', 'parent_id' => $row->id])->get() : collect([$row]);
        $termIds = $terms->pluck('id');
        $schools = app(Registry::class)->units(auth()->user(), 'calendar.manage')->where('kind', 'school')->pluck('name', 'id');
        $open = DB::table('result_sheets as s')->join('class_groups as c', 'c.id', 's.class_id')->whereIn('s.term_id', $termIds)->whereIn('s.state', ['draft', 'submitted'])
            ->whereIn('c.unit_id', $schools->keys())->groupBy('c.unit_id')->selectRaw('c.unit_id, count(*) n')->pluck('n', 'unit_id');
        $from = $terms->min('starts');
        $to = $terms->max('ends');
        $withRegisters = $from ? DB::table('attendance_registers')->where('kind', 'learner')->whereBetween('day', [$from, min($to, today()->toDateString())])->distinct()->pluck('unit_id') : collect();
        $withLearners = DB::table('enrolments')->where('current', 1)->whereNull('closed_on')->whereIn('unit_id', $schools->keys())->distinct()->pluck('unit_id');
        $pending = DB::table('movements')->where('pending', 1)->count();

        return [
            'results' => $open->map(fn ($n, $unit) => ['school' => $schools[$unit] ?? $unit, 'sheets' => $n])->values()->all(),
            'registers' => $withLearners->diff($withRegisters)->map(fn ($unit) => $schools[$unit] ?? $unit)->values()->all(),
            'transfers' => $pending,
        ];
    }
}
