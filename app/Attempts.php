<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The one engine that runs every test. Questions, the order and the clock are fixed on the server when an attempt
 * starts. Each answer is saved by itself. The correct answers stay on the server: a page or reply before the attempt is
 * handed in never holds them. An attempt whose time is over is handed in by the server with what was saved.
 */
class Attempts
{
    // Seconds after the deadline in which a saved answer still counts, so a slow line does not lose the last one.
    const GRACE = 10;

    public function __construct(private Education $e) {}

    /** The learner and a test they may take, checked again on every request. */
    private static function test(int $id): array
    {
        $mine = LearnerOptions::mine();
        abort_unless($mine, 404);
        Ops::allow('cbt.take', (int) $mine->class->unit_id);
        $t = Cbt::visible($mine)->where('t.id', $id)->select('t.*')->first();
        abort_unless($t, 404);

        return [$mine, $t];
    }

    private static function attempt(int $id, bool $lock = false): object
    {
        $me = Ops::me();
        $a = DB::table('cbt_attempts')->when($lock, fn ($q) => $q->lockForUpdate())->find($id);
        abort_unless($a && $me && $me->kind === 'learner' && (int) $a->person_id === (int) $me->id, 404);

        return $a;
    }

    /** Why a learner cannot start now, or null. */
    public static function blocked(object $t, int $person, ?int $used = null): ?string
    {
        if ($t->state !== 'published') {
            return 'This test is closed.';
        }
        if ($t->kind === 'assessed') {
            if (now()->lessThan($t->opens_at)) {
                return 'This test opens on '.date('j M Y, H:i', strtotime($t->opens_at)).'.';
            }
            if (now()->greaterThanOrEqualTo($t->closes_at)) {
                return 'This test closed on '.date('j M Y, H:i', strtotime($t->closes_at)).'.';
            }
        } elseif (DB::table('catalog')->where('id', $t->term_id)->value('status') === 'planned') {
            return 'This practice opens when the term starts.';
        }
        $used ??= DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $person])->count();

        return $t->attempts && $used >= $t->attempts ? 'You have used all your attempts.' : null;
    }

    public function start(int $id)
    {
        Impersonation::guard('cbt.start');
        [$mine, $t] = self::test($id);
        self::expire($id, (int) $mine->person->id);
        AcademicCalendar::assertWritable($t->term_id, $t->kind === 'assessed' ? 'formal_cbt' : 'cbt_practice');
        try {
            $attempt = DB::transaction(function () use ($mine, $t) {
                DB::table('people')->lockForUpdate()->find($mine->person->id);
                $open = DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $mine->person->id])->whereNull('submitted_at')->value('id');
                if ($open) {
                    return $open;
                }
                $used = DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $mine->person->id])->count();
                $why = self::blocked($t, (int) $mine->person->id, $used);
                $this->e->check(! $why, (string) $why);
                $questions = json_decode($t->questions, true);
                $order = array_keys($questions);
                if ($t->pick === 'random' || $t->shuffle_questions) {
                    $order = self::shuffled($order);
                }
                if ($t->pick === 'random') {
                    $order = array_slice($order, 0, (int) $t->draw);
                    $t->shuffle_questions || sort($order);
                }
                $extra = (int) DB::table('cbt_extra_time')->where(['test_id' => $t->id, 'person_id' => $mine->person->id])->value('minutes');
                $ends = array_filter([$t->minutes ? now()->addMinutes($t->minutes) : null, $t->closes_at ? Carbon::parse($t->closes_at) : null]);
                $attempt = DB::table('cbt_attempts')->insertGetId(['test_id' => $t->id, 'person_id' => $mine->person->id, 'attempt' => $used + 1, 'started_at' => now(), 'deadline' => $ends ? min($ends)->addMinutes($extra) : null, 'open_key' => "$t->id-{$mine->person->id}",
                    'maximum' => array_sum(array_map(fn ($i) => $questions[$i]['marks'], $order))]);
                foreach ($order as $n => $i) {
                    $options = array_keys($questions[$i]['options']);
                    self::lay($attempt, $n + 1, $i, $questions[$i], $t->shuffle_options && in_array($questions[$i]['type'], ['single', 'multiple'], true) ? self::shuffled($options) : $options);
                }
                Registry::audit('cbt.started', ['test' => $t->id, 'attempt' => $attempt]);

                return $attempt;
            });
        } catch (UniqueConstraintViolationException) {
            // Two taps at once: the first one made the attempt, so both continue in it.
            $attempt = DB::table('cbt_attempts')->where('open_key', "$t->id-{$mine->person->id}")->value('id');
        }

        return redirect("/learn/attempt/$attempt");
    }

    /** One question of an attempt, in its place and with its order of options. */
    private static function lay(int $attempt, int $n, int $i, array $q, array $options): void
    {
        DB::table('cbt_answers')->insert(['attempt_id' => $attempt, 'position' => $n, 'item' => $i, 'question_id' => $q['id'], 'maximum' => $q['marks'], 'options' => json_encode($options)]);
    }

    private static function shuffled(array $a): array
    {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }

        return $a;
    }

    /** Hands in attempts whose time is over. Called before anything is shown or counted. */
    public static function expire(?int $test = null, ?int $person = null): void
    {
        DB::table('cbt_attempts')->whereNull('submitted_at')->whereNotNull('deadline')->where('deadline', '<', now()->subSeconds(self::GRACE))->when($test, fn ($q) => $q->where('test_id', $test))->when($person, fn ($q) => $q->where('person_id', $person))
            ->get()->each(fn ($a) => DB::transaction(fn () => self::close($a, true)));
    }

    /** Marks and closes an attempt, once. */
    public static function close(object $a, bool $automatic = false, ?Carbon $at = null): void
    {
        $a = DB::table('cbt_attempts')->lockForUpdate()->find($a->id);
        if ($a->submitted_at) {
            return;
        }
        $t = DB::table('cbt_tests')->find($a->test_id);
        $questions = json_decode($t->questions, true);
        $tenths = 0;
        $answered = 0;
        foreach (DB::table('cbt_answers')->where('attempt_id', $a->id)->get() as $x) {
            $answer = $x->answer === null ? null : json_decode($x->answer, true);
            $right = Questions::mark($questions[$x->item], $answer);
            $answered += $answer === null ? 0 : 1;
            $tenths += $right ? (int) round($x->maximum * 10) : 0;
            DB::table('cbt_answers')->where('id', $x->id)->update(['marks' => $right ? $x->maximum : 0]);
        }
        $end = $automatic && $a->deadline ? min(now(), Carbon::parse($a->deadline)) : ($at ?? now());
        DB::table('cbt_attempts')->where('id', $a->id)->update(['submitted_at' => $end, 'open_key' => null, 'automatic' => $automatic, 'score' => $tenths / 10, 'seconds' => max(0, (int) Carbon::parse($a->started_at)->diffInSeconds($end))]);
        $answered && Progress::log((int) $a->person_id, $t->kind, (int) $a->id, (int) $t->subject, $end);
        Registry::audit('cbt.submitted', ['test' => $t->id, 'attempt' => $a->id, 'automatic' => $automatic, 'answered' => $answered]);
    }

    /** A question as the learner may see it: no answer, no explanation, options in this attempt's order. */
    private static function face(array $q, object $x): array
    {
        return ['n' => (int) $x->position, 'type' => $q['type'], 'body' => $q['body'], 'image' => $q['image'] ?? null, 'marks' => $q['marks'], 'flagged' => (bool) $x->flagged, 'answer' => $x->answer === null ? null : json_decode($x->answer, true),
            'options' => array_map(fn ($i) => ['key' => $i] + $q['options'][$i], json_decode($x->options, true) ?: [])];
    }

    /** The questions of a practice test for a device without internet, with the marks but never the answers. */
    public static function faces(object $t): array
    {
        return array_map(fn ($q) => ['type' => $q['type'], 'body' => $q['body'], 'image' => $q['image'] ?? null, 'marks' => $q['marks'] + 0,
            'options' => array_map(fn ($i) => ['key' => $i, 'text' => $q['options'][$i]['text'] ?? '', 'image' => $q['options'][$i]['image'] ?? null], array_keys($q['options']))], json_decode($t->questions, true));
    }

    /**
     * Practice that was done without internet. The device sends which questions it showed and what was answered; they are
     * checked against the test and marked here, like any practice. An assessed test is never taken this way.
     */
    public function offline(Request $r, int $id)
    {
        Impersonation::guard('cbt.submit');
        $d = $r->validate(['v' => 'required|string|size:32', 'started' => 'required|date', 'ended' => 'required|date', 'questions' => 'required|array|min:1|max:200', 'questions.*.i' => 'required|integer|min:0|distinct', 'questions.*.options' => 'nullable|array|max:20',
            'questions.*.options.*' => 'integer', 'questions.*.answer' => 'nullable', 'questions.*.flagged' => 'nullable|boolean']);
        [$mine, $t] = self::test($id);
        abort_unless($t->kind === 'practice', 403, 'An assessed test needs internet.');
        AcademicCalendar::assertWritable($t->term_id, 'cbt_practice');
        $questions = json_decode($t->questions, true);
        $shown = array_map(fn ($q) => (int) $q['i'], $d['questions']);
        $this->e->check($d['v'] === md5($t->questions), 'This practice was changed after you saved it on your device. Update your device and try it again.');
        $this->e->check(! array_diff($shown, array_keys($questions)) && count($shown) === ($t->pick === 'random' ? (int) $t->draw : count($questions)), 'The questions do not belong to this practice.');
        // The device's clock may be wrong, so its times only count inside the days a device may keep things.
        $end = min(now(), max(Carbon::parse($d['ended']), now()->subDays(Ops::policy(Content::hq(), 'offline_days'))));
        $start = min($end, max(Carbon::parse($d['started']), $end->copy()->subHours(12)));
        $a = DB::transaction(function () use ($d, $mine, $t, $questions, $shown, $start, $end) {
            DB::table('people')->lockForUpdate()->find($mine->person->id);
            $used = DB::table('cbt_attempts')->where(['test_id' => $t->id, 'person_id' => $mine->person->id])->count();
            $this->e->check(! $t->attempts || $used < $t->attempts, 'You have used all your attempts.');
            $id = DB::table('cbt_attempts')->insertGetId(['test_id' => $t->id, 'person_id' => $mine->person->id, 'attempt' => $used + 1, 'started_at' => $start, 'offline' => true, 'maximum' => array_sum(array_map(fn ($i) => $questions[$i]['marks'], $shown))]);
            $a = DB::table('cbt_attempts')->find($id);
            foreach ($d['questions'] as $n => $x) {
                $q = $questions[$x['i']];
                $options = array_map('intval', $x['options'] ?? []);
                $all = array_keys($q['options']);
                self::lay($id, $n + 1, (int) $x['i'], $q, count($options) === count($all) && ! array_diff($all, $options) ? $options : $all);
                $this->keep($a, $t, $n + 1, $x['answer'] ?? null, (bool) ($x['flagged'] ?? false));
            }
            self::close($a, false, $end);

            return DB::table('cbt_attempts')->find($id);
        });

        return redirect("/learn/attempt/$a->id/result")->with('status', 'You scored '.Marks::num($a->score).' of '.Marks::num($a->maximum).'.');
    }

    public function page(int $id)
    {
        $a = self::attempt($id);
        self::expire((int) $a->test_id, (int) $a->person_id);
        $a = self::attempt($id);
        if ($a->submitted_at) {
            return redirect("/learn/attempt/$id/result");
        }
        [, $t] = self::test((int) $a->test_id);
        $questions = json_decode($t->questions, true);
        $faces = DB::table('cbt_answers')->where('attempt_id', $id)->orderBy('position')->get()->map(fn ($x) => self::face($questions[$x->item], $x))->all();

        return response()->view('cbt.take', ['t' => $t, 'a' => $a, 'questions' => $faces, 'alts' => Questions::alts($faces), 'left' => $a->deadline ? max(0, (int) now()->diffInSeconds($a->deadline, false)) : null, 'subject' => DB::table('catalog')->where('id', $t->subject)->value('name')])
            ->header('Cache-Control', 'no-store');
    }

    private function keep(object $a, object $t, int $n, $answer, ?bool $flag): void
    {
        $x = DB::table('cbt_answers')->where(['attempt_id' => $a->id, 'position' => $n])->first();
        abort_unless($x, 404);
        $set = ['updated_at' => now()] + ($flag === null ? [] : ['flagged' => $flag]);
        if ($answer !== false) {
            $clean = Questions::answer(json_decode($t->questions, true)[$x->item], $answer);
            $set['answer'] = $clean === null ? null : json_encode($clean);
        }
        DB::table('cbt_answers')->where('id', $x->id)->update($set);
    }

    /** Saves one answer or flag. The reply says only that it was kept, and the time left. */
    public function answer(Request $r, int $id)
    {
        Impersonation::guard('cbt.answer');
        $r->validate(['n' => 'required|integer|min:1', 'flagged' => 'nullable|boolean']);
        $out = DB::transaction(function () use ($r, $id) {
            $a = self::attempt($id, true);
            if ($a->submitted_at) {
                return ['closed' => true];
            }
            [, $t] = self::test((int) $a->test_id);
            if ($a->deadline && now()->greaterThan(Carbon::parse($a->deadline)->addSeconds(self::GRACE))) {
                self::close($a, true);

                return ['closed' => true];
            }
            $this->keep($a, $t, $r->integer('n'), $r->has('answer') ? $r->input('answer') : false, $r->has('flagged') ? $r->boolean('flagged') : null);

            return ['saved' => true, 'left' => $a->deadline ? max(0, (int) now()->diffInSeconds($a->deadline, false)) : null];
        });

        return response()->json($out, isset($out['closed']) ? 409 : 200);
    }

    /** The learner left the page or full screen in an assessed test. Recorded for the teacher; nothing is stopped. */
    public function left(Request $r, int $id)
    {
        $event = $r->validate(['event' => 'required|in:hidden,blur,fullscreen'])['event'];
        $a = self::attempt($id);
        if (! $a->submitted_at && DB::table('cbt_events')->where('attempt_id', $id)->count() < 200) {
            DB::table('cbt_events')->insert(['attempt_id' => $id, 'event' => $event, 'created_at' => now()]);
            DB::table('cbt_attempts')->where('id', $id)->increment('left_page');
        }

        return response()->json(['ok' => true]);
    }

    public function submit(Request $r, int $id)
    {
        Impersonation::guard('cbt.submit');
        $r->validate(['answer' => 'array|max:200']);
        DB::transaction(function () use ($r, $id) {
            $a = self::attempt($id, true);
            if ($a->submitted_at) {
                return;
            }
            [, $t] = self::test((int) $a->test_id);
            $late = $a->deadline && now()->greaterThan(Carbon::parse($a->deadline)->addSeconds(self::GRACE));
            // Without scripts the whole form comes at once. After the time it adds nothing to what was saved.
            foreach ($late ? [] : $r->input('answer', []) as $n => $answer) {
                $this->keep($a, $t, (int) $n, $answer, null);
            }
            self::close($a, $late);
        });

        return redirect("/learn/attempt/$id/result");
    }

    /** May the learner see the score of an attempt? Practice always; an assessed test by its own setting. */
    public static function shows(object $t): bool
    {
        return $t->kind === 'practice' || $t->show_score === 'now' || $t->released_at !== null;
    }

    /** Grade and remark of a share, from HQ's grading system for the class level. */
    public static function grade(object $t, float $percent): ?array
    {
        $level = DB::table('catalog as l')->join('catalog as e', 'e.id', 'l.parent_id')->where('l.id', $t->level)->first(['l.code', 'e.code as education']);
        $system = $level ? Standards::gradingFor($level->education, $level->code) : null;
        $bands = $system ? Grading::body($system)['bands'] : [];

        return collect($bands)->sortByDesc('min')->first(fn ($b) => round($percent, 1) >= (float) $b['min']);
    }

    public function result(int $id)
    {
        $a = self::attempt($id);
        self::expire((int) $a->test_id, (int) $a->person_id);
        $a = self::attempt($id);
        if (! $a->submitted_at) {
            return redirect("/learn/attempt/$id");
        }
        $t = DB::table('cbt_tests')->find($a->test_id);
        $shows = self::shows($t);
        $data = ['t' => $t, 'a' => $a, 'shows' => $shows, 'subject' => DB::table('catalog')->where('id', $t->subject)->value('name'), 'percent' => null, 'grade' => null, 'topics' => [], 'review' => [], 'alts' => [], 'again' => false, 'streak' => Progress::streak((int) $a->person_id)];
        if ($shows) {
            $questions = json_decode($t->questions, true);
            $percent = (float) $a->maximum > 0 ? (float) $a->score * 100 / (float) $a->maximum : 0;
            $topics = [];
            $review = [];
            foreach (DB::table('cbt_answers')->where('attempt_id', $id)->orderBy('position')->get() as $x) {
                $q = $questions[$x->item];
                $name = $q['topic'] ?: 'Other questions';
                $topics[$name] ??= ['got' => 0.0, 'of' => 0.0, 'n' => 0];
                $topics[$name]['got'] += (float) $x->marks;
                $topics[$name]['of'] += (float) $x->maximum;
                $topics[$name]['n']++;
                // Only practice shows the answers: others may still be sitting an assessed test.
                $t->kind === 'practice' && $review[] = self::face($q, $x) + ['answers' => $q['answers'], 'key' => Questions::key($q), 'explanation' => $q['explanation'], 'right' => (float) $x->marks > 0];
            }
            $data = ['percent' => $percent, 'grade' => self::grade($t, $percent), 'topics' => $topics, 'review' => $review, 'alts' => Questions::alts($review)] + $data;
        }
        if ($t->kind === 'practice' && ($mine = LearnerOptions::mine()) && Cbt::visible($mine)->where('t.id', $t->id)->exists()) {
            $data['again'] = self::blocked($t, (int) $a->person_id) === null;
        }

        return response()->view('cbt.result', $data)->header('Cache-Control', 'no-store');
    }
}
