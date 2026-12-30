<?php

namespace App\Console\Commands;

use App\ClassArms;
use App\Education;
use App\Http\EducationAdmin;
use App\LearnerNumber;
use App\Models\User;
use App\Promotion;
use App\Registry;
use App\Standards;
use App\Zones;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fuller demo data for looking at the statistics (owner request, 19 December 2026): five wards in every local
 * government, a sample primary and junior secondary school in each, with staff, and learners who were in class last
 * session and were promoted, repeated or dropped out. It uses the same code as the pages. Kept apart from
 * nsubeb:demo-seed, whose small data set the tests count. Every name is made up; people carry extra.sample = true, so
 * nsubeb:sample-purge retires them, and the schools have codes that begin with SMP-. Each school is one transaction:
 * a stopped run is continued by running the command again, and a finished school is never touched twice.
 */
class DemoFill extends Command
{
    protected $signature = 'nsubeb:demo-fill {--lgea= : Only this local government, for example LGEA-LAFIA} {--zones=5 : Wards in each local government that get schools} {--real : Fill the real schools of the NSUBEB list instead} {--per-lgea= : With --real, fill at most this many more schools in each local government} {--one-session : With --real, only the classes of the current session, no promotion} {--type= : With --real, only schools of this type, for example primary-eccde}';

    protected $description = 'Add sample schools, staff and learners for the statistics (development only)';

    private Education $e;

    public function handle(): int
    {
        // The online demonstration (config/demo.php) may fill its real schools with sample people; nothing else here.
        if (($why = DemoSeed::guardEnvironment()) && ! ($this->option('real') && config('demo.site'))) {
            $this->error($why);

            return 1;
        }
        $hq = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        // One session only (owner, 30 December 2026, for the online demonstration): the learners are placed in the
        // classes of the current session, with no promotion into a next one.
        if ($this->option('one-session')) {
            $cur = \App\AcademicCalendar::current('session');
            if (! $hq || ! $cur || $cur->status === 'closed' || ! $this->option('real')) {
                $this->error('--one-session needs --real, the sample headquarters officer and an open current session.');

                return 1;
            }
            auth()->setUser($hq->fresh());
            $this->e = app(Education::class);

            return $this->real($cur, null);
        }
        $last = DB::table('catalog')->where(['type' => 'session', 'code' => '2025-2026'])->first();
        $now = DB::table('catalog')->where(['type' => 'session', 'code' => '2026-2027'])->first();
        if (! $hq || ! $last || ! $now || ! Promotion::begun($now) || $now->status === 'closed') {
            $this->error('Run nsubeb:demo-seed first. Session 2026/2027 must be open.');

            return 1;
        }
        auth()->setUser($hq->fresh());
        $this->e = app(Education::class);
        if ($this->option('real')) {
            return $this->real($last, $now);
        }
        if (DemoSeed::realSchools()) {
            $this->error('The real schools are loaded: no more sample schools. Use --real for sample learners in them.');

            return 1;
        }
        $made = 0;
        $lgeas = DB::table('units as u')->join('lgas as l', 'l.id', 'u.lga_id')->where(['u.kind' => 'lgea', 'u.active' => 1])->where('u.code', 'like', 'LGEA-%')->when($this->option('lgea'), fn ($q, $c) => $q->where('u.code', $c))->orderBy('u.code')->get(['u.id', 'u.code', 'u.lga_id', 'l.name']);
        foreach ($lgeas as $lgea) {
            foreach ($this->zones($lgea) as $i => $zone) {
                foreach (['primary-eccde' => ['P', 'Primary School'], 'junior-secondary' => ['J', 'Junior Secondary School']] as $type => [$letter, $words]) {
                    $code = 'SMP-'.strtoupper(substr(str_replace('LGEA-', '', $lgea->code), 0, 12)).'-'.($i + 1).$letter;
                    if (! DB::table('units')->where('code', $code)->exists()) {
                        $name = Zones::sampleName($lgea->name, $zone->name, $words);
                        DB::transaction(fn () => $this->school($lgea, $zone, $code, $name, $type, $last, $now));
                        $made++;
                    }
                }
            }
            $this->line("$lgea->name: ".DB::table('zones')->where('unit_id', $lgea->id)->count().' wards');
        }
        auth()->forgetUser();
        $this->info("$made school(s) added.");

        return 0;
    }

    /** The first wards of a local government. One without wards gets its official ones. */
    private function zones(object $lgea): array
    {
        DB::table('zones')->where('unit_id', $lgea->id)->exists() || Zones::fill((int) $lgea->id, $lgea->code);

        return DB::table('zones')->where('unit_id', $lgea->id)->orderBy('id')->limit(max(1, min(15, (int) $this->option('zones'))))->get()->all();
    }

    private function school(object $lgea, object $zone, string $code, string $name, string $type, object $last, object $now): void
    {
        mt_srand(crc32($code)); // the same school always gets the same people
        $kind = DB::table('classifications')->where('code', $type)->first();
        app(Registry::class)->create(auth()->user(), ['code' => $code, 'name' => $name, 'kind' => 'school', 'parent_id' => $lgea->id, 'lga_id' => $lgea->lga_id, 'classification_id' => $kind->id]);
        $unit = (int) DB::table('units')->where('code', $code)->value('id');
        DB::table('units')->where('id', $unit)->update(['zone_id' => $zone->id]);
        app(EducationAdmin::class)->save(Request::create('/', 'POST', ['action' => 'profile', 'classification_id' => $kind->id, 'levels' => DB::table('classification_levels')->where('classification_id', $kind->id)->pluck('education')->sort()->values()->all(),
            'operation' => 'operation-open', 'ownership' => 'ownership-public', 'address' => 'Sample address']), 'school', $unit);
        LearnerNumber::code($unit);
        $this->e->beginChunk();
        $this->staff($unit, $code);
        // The earlier session is closed, so it is opened for these learners inside this transaction only.
        DB::table('catalog')->where('id', $last->id)->update(['status' => 'open']);
        $levels = Standards::classLevels($unit)->values();
        $girls = mt_rand(38, 60);
        $size = mt_rand(5, 11);
        $classes = [];
        foreach ($levels as $n => $level) {
            $class = ClassArms::group($unit, $level, null, (int) $last->id, true);
            $classes[(int) $class->id] = $this->learners($unit, (int) $class->id, max(3, $size + mt_rand(-2, 3)), $girls, $this->born($type, $n) - 1, '2025-09-15');
        }
        DB::table('catalog')->where('id', $last->id)->update(['status' => $last->status]);
        $this->e->beginChunk();
        $this->decisions($unit, $classes, array_key_last($classes));
        // Those who came new this session.
        $first = ClassArms::group($unit, $levels[0], null, (int) $now->id, true);
        $this->learners($unit, (int) $first->id, $size + mt_rand(0, 4), $girls, $this->born($type, 0), '2026-09-14');
    }

    /**
     * Sample staff and learners in the real schools of the NSUBEB list (owner, 21 December 2026), so the pages and
     * figures can be tried before the schools enter their own. Every person is tagged sample; staff get no Board
     * address. A school that already has people is left alone, so a stopped run is continued by running it again.
     */
    private function real(object $last, ?object $now): int
    {
        $schools = DB::table('units as u')->join('school_profiles as p', 'p.unit_id', 'u.id')->join('units as l', 'l.id', 'u.parent_id')->join('classifications as c', 'c.id', 'u.classification_id')
            ->where(['u.kind' => 'school', 'u.active' => 1])->where('p.extra', 'like', '%"list":%')->when($this->option('lgea'), fn ($q, $c) => $q->where('l.code', $c))->when($this->option('type'), fn ($q, $t) => $q->where('c.code', $t))
            ->whereNotExists(fn ($q) => $q->from('enrolments as e')->whereColumn('e.unit_id', 'u.id'))->orderBy('u.id')->get(['u.id', 'u.code', 'c.code as type', 'l.code as lgea']);
        // A few schools in every local government first, taken in turn, so that a stopped run still shows each of them.
        if ($each = (int) $this->option('per-lgea')) {
            $groups = $schools->groupBy('lgea')->map(fn ($g) => $g->take($each)->values());
            $schools = collect();
            for ($i = 0; $i < $each; $i++) {
                $groups->each(function ($g) use ($i, $schools) {
                    isset($g[$i]) && $schools->push($g[$i]);
                });
            }
        }
        $this->line($schools->count().' school(s) to fill.');
        $done = 0;
        foreach ($schools as $s) {
            DB::transaction(fn () => $this->fillReal((int) $s->id, $s->code, $s->type, $last, $now));
            ++$done % 25 === 0 && $this->line("$done done");
        }
        auth()->forgetUser();
        $this->info("$done school(s) filled.");

        return 0;
    }

    private function fillReal(int $unit, string $code, string $type, object $last, ?object $now): void
    {
        mt_srand(crc32($code));
        $this->e->beginChunk();
        $this->staff($unit, $code);
        DB::table('staff_emails')->where('kind', 'board')->whereIn('person_id', DB::table('postings')->where(['unit_id' => $unit, 'current' => 1])->select('person_id'))->delete();
        DB::table('catalog')->where('id', $last->id)->update(['status' => 'open']);
        $levels = Standards::classLevels($unit)->values();
        $girls = mt_rand(40, 58);
        // One session (the online demonstration): fuller classes, placed from the first day of the session, and no
        // promotion. Otherwise last session's classes, then promotion into this one.
        $size = $now ? mt_rand(4, 9) : mt_rand(12, 24);
        $starts = $now ? '2025-09-15' : substr((string) ($last->starts ?: '2025-09-15'), 0, 10);
        $classes = [];
        foreach ($levels as $n => $level) {
            $class = ClassArms::group($unit, $level, null, (int) $last->id, true);
            $classes[(int) $class->id] = $this->learners($unit, (int) $class->id, max(3, $size + mt_rand(-2, 3)), $girls, $this->born('primary', $n) - 1, $starts);
        }
        DB::table('catalog')->where('id', $last->id)->update(['status' => $last->status]);
        if (! $now) {
            return;
        }
        $this->e->beginChunk();
        $this->decisions($unit, $classes, array_key_last($classes));
        $first = ClassArms::group($unit, $levels[0], null, (int) $now->id, true);
        $this->learners($unit, (int) $first->id, $size + mt_rand(0, 3), $girls, $this->born('primary', 0), '2026-09-14');
    }

    /** The usual year of birth in a class this session. Learners vary around it; no age is a limit. */
    private function born(string $type, int $place): int
    {
        return ($type === 'junior-secondary' ? 2014 : 2023) - $place;
    }

    private function learners(int $unit, int $class, int $count, int $girls, int $born, string $starts): array
    {
        $orphans = DB::table('catalog')->where('type', 'orphan')->pluck('id', 'code');
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $female = mt_rand(1, 100) <= $girls;
            $names = $female ? DemoSeed::FEMALE : DemoSeed::MALE;
            $year = $born + [0, 0, 0, 0, 1, -1, -1, -2, 0, 0][mt_rand(0, 9)];
            $id = $this->e->register('learner', $unit, ['first_name' => $names[array_rand($names)], 'surname' => DemoSeed::SURNAMES[mt_rand(0, count(DemoSeed::SURNAMES) - 1)], 'gender' => $female ? 'gender-female' : 'gender-male', 'starts' => $starts, 'enrolment' => 'enrolment-enrolled', 'class_id' => $class]
                + (mt_rand(1, 100) > 3 ? ['birth' => sprintf('%d-%02d-%02d', $year, mt_rand(1, 8), mt_rand(1, 28))] : []), true);
            $chance = mt_rand(1, 100);
            $parents = $chance <= 4 ? 'orphan-father-died' : ($chance <= 6 ? 'orphan-mother-died' : ($chance === 7 ? 'orphan-both-parents-died' : ($chance <= 95 ? 'orphan-both-parents-alive' : null)));
            DB::table('people')->where('id', $id)->update(['extra' => json_encode(['sample' => true]), 'orphan' => $parents ? $orphans[$parents] : null]);
            $ids[] = (int) $id;
        }

        return $ids;
    }

    private function staff(int $unit, string $code): void
    {
        $teachers = mt_rand(2, 7);
        $others = mt_rand(0, 2);
        for ($i = 1; $i <= $teachers + $others; $i++) {
            $clerk = $i > $teachers;
            $female = mt_rand(1, 100) <= 52;
            $names = $female ? DemoSeed::FEMALE : DemoSeed::MALE;
            $id = $this->e->register('staff', $unit, ['first_name' => $names[array_rand($names)], 'surname' => DemoSeed::SURNAMES[mt_rand(0, count(DemoSeed::SURNAMES) - 1)], 'gender' => $female ? 'gender-female' : 'gender-male', 'birth' => sprintf('19%02d-%02d-%02d', mt_rand(68, 98), mt_rand(1, 12), mt_rand(1, 28)),
                'starts' => '2025-09-01', 'appointed' => '2025-08-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching', 'employment' => 'employment-active', 'work' => $clerk ? 'work-non-teaching' : 'work-teaching',
                'designation' => $clerk ? 'designation-school-clerk' : 'designation-class-teacher', 'official' => "$code-S$i"]);
            DB::table('people')->where('id', $id)->update(['extra' => json_encode(['sample' => true])]);
        }
    }

    /** Most are promoted; some repeat or drop out. The last class finishes the school. */
    private function decisions(int $unit, array $classes, int $lastClass): void
    {
        $promotion = app(Promotion::class);
        $reasons = DB::table('catalog')->where(['type' => 'dropout_reason', 'active' => 1])->where('code', '!=', 'dropout_reason-learner-died')->pluck('id')->all();
        $again = \App\PromotionReasons::of('repeated')->pluck('id')->all();
        foreach ($classes as $class => $people) {
            $groups = ['repeated' => [], 'dropout' => [], 'rest' => []];
            foreach ($people as $p) {
                $chance = mt_rand(1, 100);
                $groups[$chance <= 6 ? 'repeated' : ($chance <= 10 ? 'dropout' : 'rest')][] = $p;
            }
            foreach ($groups['repeated'] as $p) {
                $promotion->decide($unit, 'repeated', ['class' => $class, 'people' => [$p], 'reason' => $again[mt_rand(0, count($again) - 1)]]);
            }
            foreach ($groups['dropout'] as $p) {
                $promotion->decide($unit, 'dropout', ['class' => $class, 'people' => [$p], 'reason' => $reasons[mt_rand(0, count($reasons) - 1)]]);
            }
            $groups['rest'] && $promotion->decide($unit, $class === $lastClass ? 'completed' : 'promoted', ['class' => $class, 'people' => $groups['rest']]);
        }
    }
}
