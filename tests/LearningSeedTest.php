<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Seeding\LearningSeed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class LearningSeedTest extends OperationsTestCase
{
    public function test_the_learning_samples_are_made_once_and_never_twice()
    {
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed', ['--learning' => true]), Artisan::output());
        $first = [DemoSeed::counts(), LearningSeed::counts()];
        fwrite(STDERR, json_encode($first[1])."\n");
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed', ['--learning' => true]));
        $this->assertSame(10, \App\Seeding\LibrarySeed::count());
        $this->assertSame([1, 2, 1, 1], [DB::table('courses')->where('state', 'approved')->where('title', 'Reading club')->count(), DB::table('course_lessons')->count(), DB::table('course_classes')->count(), DB::table('course_assignments')->count()]);
        $this->assertSame($first, [DemoSeed::counts(), LearningSeed::counts()], 'A second run must not create or change any record.');

        $this->assertSame(2, $first[1]['developer_accounts']);
        $this->assertSame(10, $first[1]['jss1_learners']);
        $this->assertSame(1, $first[1]['excel_batches']);
        $this->assertSame(24, $first[1]['scores_excel']);
        $this->assertSame(20, $first[1]['scores_typed']);
        foreach (['p4 mathematics', 'p4 english', 'jss1 mathematics', 'jss1 english'] as $k) {
            $this->assertGreaterThanOrEqual(40, $first[1]["questions $k"], $k);
            $this->assertGreaterThanOrEqual(10, $first[1]["questions $k with maths"], $k);
            $this->assertGreaterThanOrEqual(5, $first[1]["questions $k with a picture"], $k);
            $this->assertSame(5, $first[1]["questions $k types"], $k);
        }
        $want = ['developer_assignments' => 6, 'scheme_days' => 120, 'lessons_published' => 60, 'videos_awaiting' => 30, 'practice_tests' => 12, 'assessed_tests' => 2, 'practice_attempts' => 5, 'assessed_attempts' => 10, 'transfers' => 1, 'scores_from_tests' => 8, 'supplements' => 1, 'taught_with_evidence' => 1, 'activity_days_learner1' => 6];
        $this->assertSame($want, array_intersect_key($first[1], $want));
        $this->assertSame(0, DB::table('learning_items')->where('kind', 'video')->where('state', 'published')->count(), 'No video is shown as ready without a file.');
        $this->assertSame(0, DB::table('questions')->where('scope', 'central')->where('state', 'published')->whereColumn('author', 'publisher')->count());
        $this->assertSame(0, DB::table('mark_batches')->where('method', 'ai-scan')->count(), 'No scan is shown as read when no AI service is set up.');
    }

    public function test_one_learner_can_try_practice_an_examination_and_the_report_sheet()
    {
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed', ['--learning' => true]), Artisan::output());
        $teacher = fn () => DB::table('postings as o')->join('units as u', 'u.id', 'o.unit_id')->where(['u.code' => 'NS-AKW-001', 'o.current' => 1])->orderBy('o.person_id')->value('o.person_id');
        $this->assertNotNull($teacher());
        // A learner of the pilot school, placed in Primary 1A.
        $level = DB::table('catalog')->where('code', 'level-primary-1')->first();
        $e = DB::table('enrolments as e')->join('units as u', 'u.id', 'e.unit_id')->join('people as p', 'p.id', 'e.person_id')->where(['u.code' => 'NS-AKW-001', 'e.current' => 1, 'p.kind' => 'learner'])->whereNull('e.closed_on')->orderBy('p.id')->first(['e.id', 'e.person_id', 'e.unit_id', 'p.identifier', 'p.user_id']);
        $session = \App\AcademicCalendar::current('session');
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $e->unit_id, 'session' => $session->id, 'level' => $level->id, 'name' => 'Primary 1A']);
        DB::table('placements')->where('person_id', $e->person_id)->delete();
        DB::table('placements')->insert(['person_id' => $e->person_id, 'unit_id' => $e->unit_id, 'enrolment_id' => $e->id, 'class_id' => $class, 'starts' => $session->starts, 'current' => 1, 'officer' => $e->user_id]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-learner', ['id' => $e->identifier]), Artisan::output());
        $sheet = DB::table('result_sheets')->where('class_id', $class)->first();
        // Nine subjects with two CAs and an examination, less the two examinations still to be taken.
        $this->assertSame(25, DB::table('scores')->where('sheet_id', $sheet->id)->count());
        $this->assertSame(0, Artisan::call('nsubeb:demo-learner', ['id' => $e->identifier]));
        $this->assertSame(25, DB::table('scores')->where('sheet_id', $sheet->id)->count());
        $tests = DB::table('cbt_tests as t')->join('cbt_targets as g', 'g.test_id', 't.id')->where(['g.class_id' => $class, 't.state' => 'published', 't.component' => 'exam'])->pluck('t.id');
        $this->assertCount(2, $tests);

        // The learner sits the examinations; the teacher moves the marks; the head approves and releases.
        $as = fn (int $user) => $this->flushSession()->actingAs(\App\Models\User::find($user));
        $as($e->user_id);
        $this->get('/learn')->assertOk();
        $this->get('/learn/practice')->assertOk()->assertSee('weeks 1 and 2')->assertSee('quick practice');
        foreach ($tests as $t) {
            $go = $this->post('/learn/test/'.$t.'/start')->assertRedirect()->headers->get('Location');
            $this->post(parse_url($go, PHP_URL_PATH).'/submit')->assertRedirect();
        }
        $people = DB::table('teaching as t')->join('people as p', 'p.id', 't.person_id')->where('t.class_id', $class)->value('p.user_id');
        $head = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->where(['a.unit_id' => $e->unit_id, 'r.code' => 'head-teacher'])->whereNull('a.revoked_at')->value('a.user_id');
        $as($people);
        foreach ($tests as $t) {
            $this->post("/cbt/tests/$t", ['action' => 'close'])->assertSessionHasNoErrors();
            $this->get("/cbt/tests/$t/transfer/$class")->assertOk();
            $this->post("/cbt/tests/$t/transfer/$class")->assertSessionHasNoErrors();
        }
        $this->assertSame(27, DB::table('scores')->where('sheet_id', $sheet->id)->count());
        $step = fn (string $a) => $this->post('/results', ['action' => $a, 'class' => $class, 'term' => $sheet->term_id])->assertSessionHasNoErrors();
        $step('submit');
        $as($head);
        $step('approve');
        $step('release');
        $as($e->user_id);
        $this->get('/results/mine')->assertOk();
        $this->get("/results/card?sheet=$sheet->id&person=$e->person_id&format=html")->assertOk()->assertSee('Keep reading at home');
    }
}
