<?php

namespace App\Console\Commands;

use App\ClassSubjects;
use App\Education;
use App\Marks;
use App\Models\User;
use App\Results;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sample results for the classes of sample learners (owner request, 30 December 2026), so that marks, report sheets,
 * the broadsheet and the results figures can be shown: every learner gets marks in every subject of the class for the
 * term, through App\Marks::write, and the sheet is submitted, approved by another officer and released through the
 * same actions as the results page. A learner has a steady ability with some spread between subjects; schools differ.
 * A school whose sheets for the term already have scores is left alone, so a stopped run is continued by running it
 * again. Development, or the online demonstration (config/demo.php).
 */
class DemoResults extends Command
{
    protected $signature = 'nsubeb:demo-results {--per-lgea=0 : At most this many schools in each local government (0 = all)} {--term= : Term id (default: the current term)}';

    protected $description = 'Sample marks and released results for the classes of sample learners (development or the online demonstration)';

    public function handle(): int
    {
        if (DemoSeed::guardEnvironment() && ! config('demo.site')) {
            $this->error(DemoSeed::guardEnvironment());

            return 1;
        }
        $term = $this->option('term') ? DB::table('catalog')->where(['type' => 'term', 'id' => (int) $this->option('term')])->first() : \App\AcademicCalendar::current('term');
        $enter = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        $approve = User::where('email', 'hq.officer2'.DemoSeed::DOMAIN)->first();
        if (! $term || ! $enter || ! $approve) {
            $this->error('A term and the sample officers hq.admin and hq.officer2 are needed.');

            return 1;
        }
        $schools = DB::table('class_groups as c')->join('units as u', 'u.id', 'c.unit_id')->join('units as l', 'l.id', 'u.parent_id')
            ->where(['c.session' => $term->parent_id, 'u.active' => 1])
            ->whereExists(fn ($q) => $q->from('placements as pl')->join('people as p', 'p.id', 'pl.person_id')->whereColumn('pl.class_id', 'c.id')->where('pl.current', 1)->where('p.extra', 'like', '%"sample":true%'))
            ->whereNotExists(fn ($q) => $q->from('result_sheets as s')->join('scores as x', 'x.sheet_id', 's.id')->join('class_groups as k', 'k.id', 's.class_id')->whereColumn('k.unit_id', 'u.id')->where('s.term_id', $term->id))
            ->groupBy('u.id', 'u.code', 'l.code')->orderBy('u.id')->get(['u.id', 'u.code', 'l.code as lgea']);
        if ($each = (int) $this->option('per-lgea')) {
            $groups = $schools->groupBy('lgea')->map(fn ($g) => $g->take($each)->values());
            $schools = collect();
            for ($i = 0; $i < $each; $i++) {
                $groups->each(function ($g) use ($i, $schools) {
                    isset($g[$i]) && $schools->push($g[$i]);
                });
            }
        }
        $this->line($schools->count()." school(s), $term->name.");
        [$done, $sheets, $failed] = [0, 0, 0];
        foreach ($schools as $s) {
            mt_srand(crc32($s->code.'/results'));
            $school = mt_rand(-12, 12);
            foreach (DB::table('class_groups')->where(['unit_id' => $s->id, 'session' => $term->parent_id])->orderBy('level')->get() as $class) {
                try {
                    DB::transaction(function () use ($class, $term, $enter, $approve, $school) {
                        $this->as($enter);
                        if (! DB::table('level_subjects')->where(['unit_id' => $class->unit_id, 'level' => $class->level])->exists()) {
                            ClassSubjects::apply([[(int) $class->unit_id, (int) $class->level]], ClassSubjects::curriculum((string) DB::table('catalog')->where('id', $class->level)->value('code')));
                        }
                        $people = Marks::roster($class, $term)->values();
                        if ($people->isEmpty()) {
                            return;
                        }
                        $sheet = app(Results::class)->sheet((int) $class->id, (int) $term->id, true);
                        $parts = collect(Results::scheme($sheet)['components'] ?? [])->filter(fn ($c) => ($c['max'] ?? 0) > 0);
                        $offered = \App\LearnerOptions::offered($class, $people);
                        $subjects = Results::subjects((int) $class->id)->pluck('id');
                        foreach ($subjects as $subject) {
                            $input = [];
                            foreach ($people as $p) {
                                if (! in_array((int) $subject, $offered[$p->id] ?? [], true)) {
                                    continue;
                                }
                                mt_srand(crc32("ability/$p->id"));
                                $ability = mt_rand(35, 88) + $school;
                                mt_srand(crc32("$p->id/$subject/$term->id"));
                                $input[$p->id] = $parts->mapWithKeys(fn ($c) => [$c['code'] => (string) max(0, min($c['max'], round($c['max'] * min(98, max(8, $ability + mt_rand(-15, 12))) / 100)))])->all();
                            }
                            $input && Marks::write($class, $sheet, (int) $subject, $input, 'manual');
                        }
                        $go = fn (string $action, User $who) => [$this->as($who), app(Results::class)->save($this->request(['action' => $action, 'class' => $class->id, 'term' => $term->id]))];
                        $go('submit', $enter);
                        $go('approve', $approve);
                        $go('release', $approve);
                    });
                    $sheets++;
                } catch (\Throwable $e) {
                    $failed++;
                    $failed <= 5 && $this->warn("Class $class->id: ".get_class($e).": ".$e->getMessage()." at ".basename($e->getFile()).":".$e->getLine()." ".collect($e->getTrace())->take(4)->map(fn ($t) => basename($t["file"] ?? "")." ".($t["line"] ?? ""))->implode(" < "));
                }
            }
            ++$done % 25 === 0 && $this->line("$done school(s), $sheets sheet(s)");
        }
        auth()->forgetUser();
        $this->info("$done school(s); $sheets result sheet(s) released; $failed failed.");

        return 0;
    }

    private function as(User $u): void
    {
        auth()->setUser($u->fresh());
        app(Education::class)->beginChunk();
    }

    private function request(array $data): Request
    {
        $r = Request::create('/', 'POST', $data);
        $r->setUserResolver(fn () => auth()->user());
        app()->instance('request', $r);

        return $r;
    }
}
