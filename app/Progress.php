<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A learner's own progress. A day of learning is a day, by the clock in Nigeria, with at least one finished test, lesson
 * or video. Everything is worked out from the records each time; no streak is stored, so it cannot be wrong.
 */
class Progress
{
    const ZONE = 'Africa/Lagos';

    const BADGES = [3, 7, 14, 30];

    public static function day($at = null): string
    {
        return Carbon::parse($at ?? now())->setTimezone(self::ZONE)->toDateString();
    }

    public static function log(int $person, string $kind, int $ref, ?int $subject, $at = null): void
    {
        DB::table('learning_activity')->insertOrIgnore(['person_id' => $person, 'day' => self::day($at), 'kind' => $kind, 'ref_id' => $ref, 'subject' => $subject, 'created_at' => $at ?? now()]);
    }

    /** ['current', 'longest', 'today' => done today, 'badges' => reached, 'next' => next badge]. Today not yet done does not break a streak. */
    public static function streak(int $person): array
    {
        $days = DB::table('learning_activity')->where('person_id', $person)->distinct()->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $longest = 0;
        $run = 0;
        $prev = null;
        foreach ($days as $d) {
            $run = $prev !== null && Carbon::parse($prev)->addDay()->toDateString() === $d ? $run + 1 : 1;
            $longest = max($longest, $run);
            $prev = $d;
        }
        $today = self::day();
        $live = $prev === $today || $prev === Carbon::parse($today)->subDay()->toDateString();

        return ['current' => $live ? $run : 0, 'longest' => $longest, 'today' => $prev === $today, 'badges' => array_values(array_filter(self::BADGES, fn ($b) => $longest >= $b)), 'next' => collect(self::BADGES)->first(fn ($b) => $longest < $b), 'days' => count($days)];
    }

    /** Twelve weeks, Monday first, as [[day, activities or null for a day to come]]. */
    public static function heatmap(int $person): array
    {
        $today = Carbon::parse(self::day());
        $from = $today->copy()->startOfWeek()->subWeeks(11);
        $n = DB::table('learning_activity')->where('person_id', $person)->where('day', '>=', $from->toDateString())->selectRaw('day, count(*) n')->groupBy('day')->pluck('n', 'day');
        $weeks = [];
        for ($w = 0; $w < 12; $w++) {
            for ($d = 0; $d < 7; $d++) {
                $day = $from->copy()->addDays($w * 7 + $d);
                $weeks[$w][$d] = [$day->toDateString(), $day->greaterThan($today) ? null : (int) ($n[$day->toDateString()] ?? 0)];
            }
        }

        return $weeks;
    }

    /** Topic mastery of the session from practice and from assessed tests whose score is out. Weakest first. */
    public static function topics(int $person, int $session, array $subjects): array
    {
        $rows = DB::table('cbt_answers as x')->join('cbt_attempts as a', 'a.id', 'x.attempt_id')->join('cbt_tests as t', 't.id', 'a.test_id')->join('questions as q', 'q.id', 'x.question_id')->join('catalog as s', 's.id', 't.subject')
            ->where(['a.person_id' => $person, 't.session' => $session])->whereIn('t.subject', $subjects ?: [0])->whereNotNull('a.submitted_at')->whereNotNull('q.topic')->where(fn ($w) => self::visible($w))
            ->selectRaw('t.subject, s.name as subject_name, q.topic, min(q.week) week, min(q.term) term, sum(x.marks) got, sum(x.maximum) best, count(*) n')->groupBy('t.subject', 's.name', 'q.topic')->get();
        $hq = Content::hq();
        [$strong, $mid] = [Ops::policy($hq, 'mastery_strong'), Ops::policy($hq, 'mastery_developing')];

        return $rows->map(function ($r) use ($strong, $mid) {
            $r->percent = $r->best > 0 ? round($r->got * 100 / $r->best) : 0;
            $r->state = $r->percent >= $strong ? 'strong' : ($r->percent >= $mid ? 'developing' : 'weak');

            return $r;
        })->sortBy([['percent', 'asc'], ['topic', 'asc']])->values()->all();
    }

    private static function visible($w): void
    {
        $w->where('t.kind', 'practice')->orWhere('t.show_score', 'now')->orWhereNotNull('t.released_at');
    }

    /** Finished attempts of the session whose score the learner may see, oldest first. */
    public static function attempts(int $person, int $session)
    {
        return DB::table('cbt_attempts as a')->join('cbt_tests as t', 't.id', 'a.test_id')->join('catalog as s', 's.id', 't.subject')->where(['a.person_id' => $person, 't.session' => $session])->whereNotNull('a.submitted_at')->where(fn ($w) => self::visible($w))
            ->orderBy('a.submitted_at')->get(['a.id', 'a.score', 'a.maximum', 'a.submitted_at', 't.title', 't.kind', 't.subject', 's.name as subject_name'])->each(fn ($a) => $a->percent = $a->maximum > 0 ? round($a->score * 100 / $a->maximum, 1) : 0.0);
    }
}
