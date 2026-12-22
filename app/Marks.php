<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one way a mark is written, whatever it came from: typed, Excel, a scanned sheet or a CBT test. It checks the
 * teacher's assignment, the learner's class and subjects, the term, the range and the decimals, and keeps four
 * different states apart: missing (nothing stored), zero, absent and exempt. Totals, grades and positions are never
 * worked out here or in the browser; they come from Results::compute.
 */
class Marks
{
    const SOURCES = ['manual' => 'Typed', 'excel' => 'Excel', 'ai-scan' => 'Scanned sheet', 'cbt' => 'CBT', 'revision' => 'Correction', 'upload' => 'Excel'];

    /** The day whose class list counts: today, or the nearest day of a session or term that is over or not yet here. */
    public static function day(object $period): string
    {
        $day = today()->toDateString();
        $day = $period->ends ? min($day, $period->ends) : $day;

        return $period->starts ? max($day, $period->starts) : $day;
    }

    /** Learners placed in the class now (at the end of the term, when it is over). */
    public static function roster(object $class, object $term)
    {
        return Ops::roster($class->id, self::day($term));
    }

    public static function decimals(int $unit): int
    {
        return Ops::policy($unit, 'marks_decimals');
    }

    /**
     * Reads what was typed. Returns [state, tenths, problem]; state is missing, score, absent, exempt or invalid.
     * ABS and EX are accepted too, as older sheets use them.
     */
    public static function parse($raw, float $max, int $decimals = 1): array
    {
        $v = strtoupper(trim((string) $raw));
        if ($v === '') {
            return ['missing', null, null];
        }
        if (in_array($v, ['A', 'ABS'], true)) {
            return ['absent', null, null];
        }
        if (in_array($v, ['X', 'EX'], true)) {
            return ['exempt', null, null];
        }
        $t = Results::tenths($v);
        if ($t === null) {
            return ['invalid', null, is_numeric($v) && $v >= 0 ? 'has more than one decimal place' : 'is not a mark. Type a number, A for absent or X for exempt'];
        }
        if (! $decimals && $t % 10) {
            return ['invalid', null, 'must be a whole number'];
        }

        return $t > (int) round($max * 10) ? ['invalid', null, 'is more than '.self::num($max)] : ['score', $t, null];
    }

    public static function num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    }

    /** A stored score as it is typed: "", "A", "X" or the number. */
    public static function show(?object $row): string
    {
        return match (true) {
            ! $row => '',
            (bool) $row->absent => 'A',
            (bool) $row->exempt => 'X',
            $row->score === null => '',
            default => self::num($row->score),
        };
    }

    /** The subject teacher may write a comment for each learner (a choice in the level's result format). */
    public static function hasNote(array $scheme): bool
    {
        return ! Results::isComments($scheme) && in_array('subject_comment', $scheme['options'] ?? [], true);
    }

    /** The class teacher's part (comment and behaviour): the class teacher, an officer of the school, or any teacher of a class that has no class teacher. */
    public static function mayRemark(object $class): bool
    {
        return LearnerOptions::canSet($class) || ! DB::table('teaching')->where('class_id', $class->id)->whereNull('subject')->whereNull('ended')->exists();
    }

    /** Stops unless this user may change marks of the subject on this sheet now. */
    public static function guard(object $class, object $sheet, int $subject, string $activity = 'score_entry'): void
    {
        $e = app(Education::class);
        AcademicCalendar::assertWritable($sheet->term_id, $activity);
        $e->check($sheet->state === 'draft', 'Marks can only be entered while the sheet is a draft. After it is submitted, a change is a correction with a reason.');
        $e->check(Results::mySubjects($class)->contains('id', $subject), 'You are not assigned to enter this subject in this class.');
    }

    /**
     * Writes marks of one subject: $input[person][component] = what was typed. Blank clears a mark. With $strict the
     * first problem stops everything; otherwise good marks are saved and the problems come back, cell by cell.
     * Returns ['saved' => marks now stored from $input, 'changed' => n, 'errors' => [person => [component => words]]].
     */
    public static function write(object $class, object $sheet, int $subject, array $input, string $source, ?int $batch = null, bool $strict = true): array
    {
        self::guard($class, $sheet, $subject, $source === 'cbt' ? 'cbt_transfer' : 'score_entry');
        $scheme = Results::scheme($sheet);
        $components = collect($scheme['components'])->keyBy('code');
        $term = DB::table('catalog')->find($sheet->term_id);
        $roster = self::roster($class, $term)->keyBy('id');
        $offered = LearnerOptions::offered($class, $roster);
        $name = DB::table('catalog')->where('id', $subject)->value('name');
        $decimals = self::decimals($class->unit_id);
        $out = ['saved' => 0, 'changed' => 0, 'errors' => []];
        $log = [];
        $fail = function (int $p, string $code, string $words) use (&$out, $strict, $roster) {
            if ($strict) {
                $who = $roster[$p] ?? null;
                throw ValidationException::withMessages(['marks' => ($who ? "$who->surname, $who->first_name: " : '').$words]);
            }
            $out['errors'][$p][$code] = $words;
        };
        foreach ($input as $p => $values) {
            $p = (int) $p;
            $values = (array) $values;
            if (! $roster->has($p)) {
                $fail($p, '*', 'A learner on the list is not in this class now.');

                continue;
            }
            if (! in_array($subject, $offered[$p], true)) {
                $fail($p, '*', "does not offer $name.");

                continue;
            }
            if (Results::isComments($scheme) || isset($values['note'])) {
                $problem = self::note($scheme, $sheet, $p, $subject, $values, $source, $log, $out);
                $problem && $fail($p, 'comment', $problem);
                unset($values['comment'], $values['note']);
            }
            foreach ($values as $code => $raw) {
                if (! $components->has($code)) {
                    $fail($p, (string) $code, "Unknown column $code.");

                    continue;
                }
                [$state, $t, $problem] = self::parse($raw, (float) $components[$code]['max'], $decimals);
                if ($problem) {
                    $fail($p, $code, $components[$code]['name'].' '.(trim((string) $raw) === '' ? '' : '"'.mb_substr(trim((string) $raw), 0, 12).'" ').$problem.'.');

                    continue;
                }
                $change = self::put($sheet->id, $p, $subject, $code, $state, $t, $source, $batch);
                $out['saved'] += $state === 'missing' ? 0 : 1;
                if ($change) {
                    $out['changed']++;
                    $log[] = [$p, $code, ...$change];
                }
            }
        }
        if ($out['changed']) {
            Registry::audit('results.scores', ['sheet' => $sheet->id, 'subject' => $subject, 'count' => $out['changed'], 'source' => $source, 'batch' => $batch, 'changes' => array_slice($log, 0, 500)]);
        }

        return $out;
    }

    /** Stores one mark if it differs. Returns [before, after], or null when nothing changed, so the first writer stays recorded. */
    public static function put(int $sheet, int $person, int $subject, string $code, string $state, ?int $t, string $source, ?int $batch = null): ?array
    {
        $key = ['sheet_id' => $sheet, 'person_id' => $person, 'subject' => $subject, 'component' => $code];
        $old = DB::table('scores')->where($key)->lockForUpdate()->first();
        $before = self::show($old);
        $after = ['missing' => '', 'absent' => 'A', 'exempt' => 'X'][$state] ?? self::num($t / 10);
        if ($before === $after) {
            return null;
        }
        $state === 'missing' ? DB::table('scores')->where($key)->delete() : DB::table('scores')->updateOrInsert($key, ['score' => $t === null ? null : $t / 10, 'absent' => $state === 'absent', 'exempt' => $state === 'exempt',
            'source' => $source, 'batch_id' => $batch, 'entered_by' => auth()->id(), 'updated_at' => now()] + ($old ? [] : ['created_at' => now()]));

        return [$before, $after];
    }

    /**
     * Marks typed on a page that was opened a while ago, perhaps without internet. $was holds what the box showed then.
     * Where somebody else has stored another mark since, the new one is held back and the teacher decides.
     * Returns [the marks that may be written, [person => [component => words]], [person => [component => mark now]]].
     */
    public static function clashes(int $sheet, int $subject, array $cells, array $was): array
    {
        $stored = DB::table('scores')->where(['sheet_id' => $sheet, 'subject' => $subject])->whereIn('person_id', array_keys($was))->get()->groupBy('person_id')->map->keyBy('component');
        $norm = fn ($v) => is_numeric($v = strtoupper(trim((string) $v))) ? self::num($v) : (['ABS' => 'A', 'EX' => 'X'][$v] ?? $v);
        [$clash, $now] = [[], []];
        foreach ($was as $p => $values) {
            foreach ($values as $code => $before) {
                if (! array_key_exists($code, $cells[$p] ?? [])) {
                    continue;
                }
                $row = $stored[$p][$code === 'note' ? (isset($stored[$p]['comment']) ? 'comment' : 'note') : $code] ?? null;
                $is = $code === 'note' ? (string) $row?->note : ($code === 'comment' ? ($row?->score === null ? '' : (string) (int) $row->score) : self::show($row));
                if ($norm($is) !== $norm($before) && $norm($is) !== $norm($cells[$p][$code])) {
                    $clash[$p][$code] = ($code === 'note' ? 'Someone changed this comment' : 'Someone changed this mark to '.($is === '' ? 'blank' : $is)).' after you opened the list. Type yours again if it is the right one.';
                    $now[$p][$code] = $is;
                    unset($cells[$p][$code]);
                }
            }
        }

        return [array_filter($cells, fn ($v) => $v !== []), $clash, $now];
    }

    /**
     * Words of the subject teacher. With comment results they and the grade are the result (component "comment", the grade
     * kept as its number). With marks they are an extra, when the format asks for them (component "note"). A part that was
     * not sent stays as it is; with nothing left the entry is removed.
     */
    private static function note(array $scheme, object $sheet, int $p, int $subject, array $values, string $source, array &$log, array &$out): ?string
    {
        $comments = Results::isComments($scheme);
        if (! $comments && ! self::hasNote($scheme)) {
            return 'This class is graded with marks, so comments for each subject do not apply.';
        }
        $key = ['sheet_id' => $sheet->id, 'person_id' => $p, 'subject' => $subject, 'component' => $comments ? 'comment' : 'note'];
        $old = DB::table('scores')->where($key)->first();
        $grade = $comments ? (array_key_exists('comment', $values) ? trim((string) $values['comment']) : ($old?->score === null ? '' : (string) (int) $old->score)) : '';
        $note = trim((string) (array_key_exists('note', $values) ? $values['note'] : $old?->note));
        if (mb_strlen($note) > 300) {
            return 'A comment can have at most 300 characters.';
        }
        if ($grade !== '' && ! collect($scheme['bands'])->contains(fn ($g) => (string) $g['key'] === $grade)) {
            return 'Choose one of the grades in the list.';
        }
        $before = [$old?->score === null ? '' : (string) (int) $old->score, (string) $old?->note];
        $out['saved'] += $grade === '' && $note === '' ? 0 : 1;
        if ($before === [$grade, $note]) {
            return null;
        }
        $grade === '' && $note === '' ? DB::table('scores')->where($key)->delete() : DB::table('scores')->updateOrInsert($key, ['score' => $grade === '' ? null : (int) $grade, 'note' => $note === '' ? null : $note,
            'absent' => false, 'exempt' => false, 'source' => $source, 'batch_id' => null, 'entered_by' => auth()->id(), 'updated_at' => now()]);
        $out['changed']++;
        $log[] = [$p, $key['component'], $before, [$grade, $note]];

        return null;
    }

    /** What the grid shows beside each learner, from the one calculator: [person => total, grade, remark, state]. */
    public static function lines(object $sheet, int $subject, ?array $people = null): array
    {
        $res = Results::compute($sheet);
        $out = [];
        foreach ($res['learners'] as $p => $row) {
            if ($people !== null && ! in_array($p, $people, true)) {
                continue;
            }
            $x = $row['subjects'][$subject] ?? null;
            $out[$p] = ['total' => $x ? Results::fmt($x['total']) : '-', 'grade' => $x['grade'] ?? '', 'remark' => $x['remark'] ?? '', 'state' => self::done($res['scheme'], $x) ? 'complete' : 'incomplete'];
        }

        return $out;
    }

    /** Every component is there (a mark, absent or exempt), or for comment results the comment or grade. */
    private static function done(array $scheme, ?array $x): bool
    {
        if (! $x) {
            return false;
        }

        return Results::isComments($scheme) ? (bool) ($x['grade'] || $x['remark']) : ! in_array(null, $x['cells'], true);
    }

    // ---- Progress of many classes -----------------------------------------------------------------------------

    /**
     * Mark lists (class by subject) of a term: [class => [subject => learners, done, state]]. A list is complete when
     * every learner who offers the subject has every component; partial when there is any mark. Read in a few queries,
     * so it serves one teacher and the whole state.
     */
    public static function progress($classes, object $term): array
    {
        $classes = collect($classes)->keyBy('id');
        $ids = $classes->keys()->all();
        if (! $ids) {
            return [];
        }
        $takers = self::takers($classes, $term);
        $sheets = DB::table('result_sheets as s')->join('definitions as d', 'd.id', 's.scheme_id')->where('s.term_id', $term->id)->whereIn('s.class_id', $ids)->get(['s.id', 's.class_id', 's.scheme_id', 'd.body'])->keyBy('class_id');
        $need = $sheets->unique('scheme_id')->mapWithKeys(function ($s) {
            $b = json_decode($s->body, true);

            return [$s->scheme_id => ($b['type'] ?? 'marks') === 'comments' ? 1 : count($b['components'])];
        });
        $filled = [];
        $back = $sheets->pluck('class_id', 'id');
        foreach (DB::table('scores')->whereIn('sheet_id', $back->keys())->where('component', '!=', 'note')->groupBy('sheet_id', 'subject', 'person_id')->selectRaw('sheet_id, subject, person_id, count(*) as n')->get() as $x) {
            $filled[$back[$x->sheet_id]][$x->subject][$x->person_id] = (int) $x->n;
        }
        $out = [];
        foreach ($classes as $id => $class) {
            $parts = isset($sheets[$id]) ? $need[$sheets[$id]->scheme_id] : 0;
            foreach ($takers[$id] ?? [] as $s => $list) {
                $marks = $filled[$id][$s] ?? [];
                $done = count(array_filter($list, fn ($p) => ($marks[$p] ?? 0) >= $parts && $parts));
                $out[$id][$s] = ['learners' => count($list), 'done' => $done, 'state' => ! $marks ? 'none' : ($list && $done === count($list) ? 'complete' : 'partial')];
            }
        }

        return $out;
    }

    /** Learners who take each subject of many classes in a term: [class => [subject => person ids]]. */
    public static function takers($classes, object $term): array
    {
        $classes = collect($classes)->keyBy('id');
        $ids = $classes->keys()->all();
        $subjects = self::subjectsOf($classes);
        $day = self::day($term);
        $roster = DB::table('placements as pl')->join('people as p', 'p.id', 'pl.person_id')->join('enrolments as en', 'en.id', 'pl.enrolment_id')->whereIn('pl.class_id', $ids)
            ->where('pl.starts', '<=', $day)->where(fn ($q) => $q->whereNull('pl.ends')->orWhere('pl.ends', '>', $day))->where(fn ($q) => $q->whereNull('en.closed_on')->orWhere('en.closed_on', '>', $day))
            ->whereNull('p.archived_at')->get(['pl.class_id', 'p.id'])->groupBy('class_id')->map(fn ($g) => $g->pluck('id')->map(fn ($i) => (int) $i)->unique()->all());
        $out = [];
        foreach ($classes as $id => $class) {
            $mine = $subjects[$id] ?? [];
            $people = $roster[$id] ?? [];
            $offers = $mine && $people && LearnerOptions::choices($mine) ? LearnerOptions::offered($class, $people, $mine) : null;
            foreach ($mine as $s) {
                $out[$id][$s] = $offers === null ? $people : array_keys(array_filter($offers, fn ($o) => in_array($s, $o, true)));
            }
        }

        return $out;
    }

    /** Results::subjects for many classes at once: [class => subject ids]. */
    public static function subjectsOf($classes): array
    {
        $levels = DB::table('level_subjects')->whereIn('unit_id', $classes->pluck('unit_id')->unique())->get(['unit_id', 'level', 'subject', 'active'])->groupBy(fn ($x) => "$x->unit_id-$x->level");
        $taught = DB::table('teaching')->whereIn('class_id', $classes->pluck('id'))->whereNull('ended')->whereNotNull('subject')->get(['class_id', 'subject'])->groupBy('class_id');

        return $classes->mapWithKeys(function ($c) use ($levels, $taught) {
            $here = $levels["$c->unit_id-$c->level"] ?? collect();
            $ids = $here->where('active', 1)->pluck('subject')->merge(($taught[$c->id] ?? collect())->pluck('subject'))->unique()->diff($here->where('active', 0)->pluck('subject'));

            return [$c->id => $ids->map(fn ($i) => (int) $i)->values()->all()];
        })->all();
    }

    /** People with the subject in the class: the subject teachers, or the class teacher where the subject has none. */
    public static function teachers(array $classes): array
    {
        $out = [];
        foreach (DB::table('teaching as t')->join('people as p', 'p.id', 't.person_id')->whereIn('t.class_id', $classes)->whereNull('t.ended')->orderBy('p.surname')->get(['t.class_id', 't.subject', 'p.id', 'p.surname', 'p.first_name']) as $t) {
            $out[$t->class_id][$t->subject ?? 0][$t->id] = "$t->surname, $t->first_name";
        }

        return $out;
    }
}
