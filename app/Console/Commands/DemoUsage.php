<?php

namespace App\Console\Commands;

use App\Attempts;
use App\Education;
use App\LearnerOptions;
use App\Learn;
use App\Models\User;
use App\Ops;
use App\Progress;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sample use of the learning centre by sample learners (owner request, 30 December 2026), so that the learning reports,
 * the platform use figures and the progress graphs can be shown: over the last weeks each learner opened and finished
 * some of the lessons and videos of their class and did some practice. Schools differ (some use it a lot, some hardly)
 * and so do subjects. Lessons and videos are recorded as the learner's pages record them; practice runs through
 * App\Attempts as the learner, on the day it was done. Only people tagged sample are used, and only those with no
 * learning yet, so a stopped run is continued by running it again. Development, or the online demonstration.
 */
class DemoUsage extends Command
{
    protected $signature = 'nsubeb:demo-usage {--days=35 : Days back from today over which the use is spread} {--max=0 : At most this many learners (0 = all)}';

    protected $description = 'Sample learning activity for sample learners (development or the online demonstration)';

    public function handle(): int
    {
        if (DemoSeed::guardEnvironment() && ! config('demo.site')) {
            $this->error(DemoSeed::guardEnvironment());

            return 1;
        }
        $session = \App\AcademicCalendar::current('session');
        if (! $session) {
            $this->error('No current session.');

            return 1;
        }
        $days = max(7, min(120, (int) $this->option('days')));
        $learners = DB::table('placements as pl')->join('class_groups as c', 'c.id', 'pl.class_id')->join('people as p', 'p.id', 'pl.person_id')->join('units as u', 'u.id', 'c.unit_id')
            ->where(['pl.current' => 1, 'c.session' => $session->id, 'p.kind' => 'learner'])->whereNull('pl.ends')->whereNull('p.archived_at')->whereNotNull('p.user_id')
            ->where('p.extra', 'like', '%"sample":true%')
            ->whereNotExists(fn ($q) => $q->from('learning_activity as a')->whereColumn('a.person_id', 'p.id'))
            ->whereNotExists(fn ($q) => $q->from('learning_progress as g')->whereColumn('g.person_id', 'p.id'))
            ->orderBy('p.id')->when((int) $this->option('max'), fn ($q, $n) => $q->limit($n))
            ->join('catalog as lv', 'lv.id', 'c.level')->get(['p.id', 'p.user_id', 'u.code as school', 'c.unit_id as unit', 'c.level', 'lv.code as level_code']);
        $hq = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        $levels = [];
        $this->line($learners->count().' learner(s).');
        $items = new \ReflectionMethod(Learn::class, 'items');
        $practices = new \ReflectionMethod(Learn::class, 'practices');
        $now = now();
        [$done, $used] = [0, 0];
        try {
            foreach ($learners as $l) {
                $user = User::find($l->user_id);
                if (! $user) {
                    continue;
                }
                // A school level with no subjects yet takes the core subjects of the published curriculum, as a school
                // officer does on the page of class subjects.
                if (! isset($levels["$l->unit/$l->level"])) {
                    $levels["$l->unit/$l->level"] = true;
                    if (! DB::table('level_subjects')->where(['unit_id' => $l->unit, 'level' => $l->level])->exists()) {
                        auth()->setUser($hq);
                        \App\ClassSubjects::apply([[(int) $l->unit, (int) $l->level]], \App\ClassSubjects::curriculum((string) $l->level_code));
                    }
                }
                auth()->setUser($user);
                app(Education::class)->beginChunk();
                $mine = LearnerOptions::mine();
                if (! $mine) {
                    continue;
                }
                // How much the school uses the portal, and how much this learner does.
                mt_srand(crc32($l->school));
                $school = mt_rand(15, 90);
                mt_srand(crc32($l->school.'/'.$l->id));
                $done++;
                if (mt_rand(1, 100) > $school) {
                    continue;
                }
                $used++;
                $keen = min(100, max(10, $school + mt_rand(-25, 20)));
                $active = collect(range(0, $days - 1))->shuffle()->take(max(1, (int) round($days * $keen / 250)))->sort()->values()
                    ->map(fn ($ago) => $now->copy()->subDays($days - 1 - $ago)->setTime(mt_rand(7, 20), mt_rand(0, 59)));
                $list = $items->invoke(null, $mine)->whereIn('x.kind', ['lesson', 'video'])->orderBy('x.term')->orderBy('x.week')->orderBy('x.day')->orderBy('x.id')
                    ->get(['x.id', 'x.root_id', 'x.kind', 'x.subject', 'x.seconds']);
                $likes = [];
                foreach ($list->pluck('subject')->unique() as $s) {
                    $likes[$s] = mt_rand(30, 100);
                }
                // In order through the weeks: a keen learner gets further.
                $take = (int) round($list->count() * $keen / 100);
                $chosen = $list->take($take)->filter(fn ($x) => mt_rand(1, 100) <= $likes[$x->subject])->values();
                $watched = (int) Ops::policy((int) $mine->class->unit_id, 'video_watched');
                foreach ($chosen as $i => $x) {
                    $at = $active[min($active->count() - 1, intdiv($i * $active->count(), max(1, $chosen->count())))]->copy()->addMinutes($i % 7 * 6);
                    if ($x->kind === 'lesson') {
                        $finished = mt_rand(1, 100) <= 80;
                        DB::table('learning_progress')->insertOrIgnore(['person_id' => $l->id, 'root_id' => $x->root_id, 'opened_at' => $at, 'seen_at' => $at->copy()->addMinutes(4),
                            'completed_at' => $finished ? $at->copy()->addMinutes(4) : null, 'percent' => $finished ? 100 : 0]);
                        $finished && Progress::log($l->id, 'lesson', (int) $x->root_id, (int) $x->subject, $at->copy()->addMinutes(4));
                    } else {
                        $percent = mt_rand(1, 100) <= 70 ? mt_rand(85, 100) : mt_rand(10, 70);
                        $end = $at->copy()->addSeconds((int) round(($x->seconds ?: 240) * $percent / 100));
                        $finished = $percent >= $watched;
                        DB::table('learning_progress')->insertOrIgnore(['person_id' => $l->id, 'root_id' => $x->root_id, 'opened_at' => $at, 'seen_at' => $end,
                            'completed_at' => $finished ? $end : null, 'percent' => $percent, 'watched' => str_repeat('1', $percent).str_repeat('0', 100 - $percent)]);
                        $finished && Progress::log($l->id, 'video', (int) $x->root_id, (int) $x->subject, $end);
                    }
                }
                // Practice: some of the tests of the class, on days of use, through the learner's own test pages.
                $tests = $practices->invoke(null, $mine)->get(['t.id', 't.subject'])->filter(fn ($t) => mt_rand(1, 100) <= min(90, $keen))->take(4);
                foreach ($tests->values() as $i => $t) {
                    Carbon::setTestNow($active[min($active->count() - 1, $i * 2 % $active->count())]->copy()->addMinutes(30));
                    $this->sit((int) $t->id, $l->id, min(95, max(15, $keen + mt_rand(-30, 15))));
                    Carbon::setTestNow();
                }
                $done % 200 === 0 && $this->line("$done looked at, $used used it");
            }
        } finally {
            Carbon::setTestNow();
            auth()->forgetUser();
        }
        $this->info("$done learner(s) looked at; $used of them used the learning centre.");

        return 0;
    }

    /** One practice through the learner's own pages; about $level in 100 answers are right. */
    private function sit(int $test, int $person, int $level): void
    {
        $service = app(Attempts::class);
        try {
            $this->request([]);
            $service->start($test);
        } catch (\Throwable) {
            return;
        }
        $a = DB::table('cbt_attempts')->where(['test_id' => $test, 'person_id' => $person])->whereNull('submitted_at')->orderByDesc('id')->first();
        if (! $a) {
            return;
        }
        $questions = json_decode(DB::table('cbt_tests')->where('id', $test)->value('questions'), true);
        $answers = [];
        foreach (DB::table('cbt_answers')->where('attempt_id', $a->id)->orderBy('position')->get() as $x) {
            $q = $questions[$x->item];
            $right = mt_rand(1, 100) <= $level;
            $wrong = array_values(array_diff(array_keys($q['options'] ?? []), (array) ($q['answers'] ?? [])));
            $answers[$x->position] = match ($q['type']) {
                'short' => $right ? $q['answers'][0] : 'not sure',
                'numeric' => (string) ($right ? $q['answers']['value'] : $q['answers']['value'] + 3),
                'multiple' => $right ? $q['answers'] : [$wrong[0] ?? null],
                default => $right ? $q['answers'][0] : ($wrong[0] ?? null),
            };
        }
        Carbon::setTestNow(now()->addMinutes(mt_rand(4, 15)));
        $service->submit($this->request(['answer' => $answers]), $a->id);
    }

    private function request(array $data): Request
    {
        $r = Request::create('/', 'POST', $data);
        $r->setUserResolver(fn () => auth()->user());
        app()->instance('request', $r);

        return $r;
    }
}
