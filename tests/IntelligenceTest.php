<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

class IntelligenceTest extends OperationsTestCase
{
    /** Registers are refused at weekends, so on a Saturday or Sunday these tests run as on the Friday before. */
    protected function setUp(): void
    {
        parent::setUp();
        if (today()->isWeekend()) {
            $this->travelTo(now()->previousWeekday()->setTimeFrom(now()));
        }
    }

    public function test_indicators_reconcile_with_controlled_population_and_layout_inherits()
    {
        $area = $this->id('DEV-A');
        $school = DB::table('units')->insertGetId(['code' => 'QA-INT', 'name' => 'QA Intelligence School', 'kind' => 'school', 'parent_id' => $area, 'lga_id' => DB::table('lgas')->value('id'),
            'classification_id' => DB::table('classifications')->where('code', 'primary')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $ac = $this->academic($school, 'int');
        $learners = [$this->learner($school, 'IntOne', 'QAInt1', $ac['class']), $this->learner($school, 'IntTwo', 'QAInt2', $ac['class']), $this->learner($school, 'IntThree', 'QAInt3', $ac['class'])];
        DB::table('people')->where('id', $learners[0])->update(['gender' => $this->id('gender-female', 'catalog')]);
        $staff = [$this->staff($school, 'IntStaffA'), $this->staff($school, 'IntStaffB')];
        DB::table('qualifications')->insert(['person_id' => $staff[0], 'award' => $this->id('qualification-degree', 'catalog'), 'institution' => 'QA', 'course' => 'Education', 'year' => 2010]);
        $english = $this->id('subject-english', 'catalog');
        $cg = DB::table('class_groups')->find($ac['class']);
        DB::table('level_subjects')->insert(['unit_id' => $cg->unit_id, 'level' => $cg->level, 'subject' => $english]);

        $this->as('platform');
        $today = today()->toDateString();
        $this->post('/attendance', ['action' => 'mark', 'unit' => $school, 'kind' => 'learner', 'class' => $ac['class'], 'day' => $today,
            'status' => [$learners[0] => 'attendance_status-present', $learners[1] => 'attendance_status-late', $learners[2] => 'attendance_status-absent']])->assertSessionHasNoErrors();
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'code' => 'qa-int-scheme', 'title' => 'QA', 'effective' => today()->subYear()->toDateString(), 'pass_mark' => 40, 'behaviour_scale' => 0,
            'components' => "ca1, Test, 20\nca2, Test 2, 20\nexam, Exam, 60", 'bands' => "50, P, Pass\n0, F, Fail"])->assertSessionHasNoErrors();
        $scheme = DB::table('definitions')->where('code', 'qa-int-scheme')->value('id');
        // Phase 4A: a second HQ officer publishes (policy standards_second_officer).
        $this->as('hq');
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'id' => $scheme, 'action' => 'publish']);
        $this->as('platform');
        $this->post('/results', ['action' => 'scores', 'class' => $ac['class'], 'term' => $ac['term'], 'subject' => $english, 'score' => [
            $learners[0] => ['ca1' => '20', 'ca2' => '20', 'exam' => '60'], $learners[1] => ['ca1' => '0', 'ca2' => '0', 'exam' => '0'], $learners[2] => ['ca1' => '10', 'ca2' => '10', 'exam' => '20']]])->assertSessionHasNoErrors();
        DB::table('result_sheets')->where(['class_id' => $ac['class'], 'term_id' => $ac['term']])->update(['state' => 'released']);

        $this->as('area');
        $view = $this->get("/intelligence?unit=$school&term={$ac['term']}")->assertOk();
        $t = $view->viewData('total');
        $this->assertSame([1, 1], [$t['schools']['value'], $t['schools']['den']]);
        $this->assertSame(3, $t['enrolment']['value']);
        $this->assertStringContainsString('Female 1', $t['enrolment']['detail']);
        $this->assertStringContainsString('Male 2', $t['enrolment']['detail']);
        $this->assertSame(2, $t['staff']['value']);
        $this->assertEquals([50.0, 1, 2], [$t['qualified']['value'], $t['qualified']['num'], $t['qualified']['den']]);
        $this->assertEquals([1.5, 3, 2], [$t['ratio']['value'], $t['ratio']['num'], $t['ratio']['den']]);
        $this->assertEquals([66.7, 2, 3], [$t['learner_attendance']['value'], $t['learner_attendance']['num'], $t['learner_attendance']['den']]);
        // Averages 100.0, 0.0, 40.0: mean 46.7. Passes at 40%: 2 of 3 complete subjects.
        $this->assertEquals([46.7, 2, 3], [$t['performance']['value'], $t['performance']['num'], $t['performance']['den']]);
        $this->assertSame([0, 1], [$t['results_pending']['num'], $t['results_pending']['den']]);
        $this->assertSame(1, $t['registers']['den'] - $t['registers']['num']);

        // The LGEA breakdown shows the same figures in the school's row.
        $rows = collect($this->get("/intelligence?unit=$area&term={$ac['term']}")->assertOk()->viewData('rows'));
        $row = $rows->firstWhere('label', 'QA Intelligence School');
        $this->assertSame(3, $row['m']['enrolment']['value']);
        $this->assertEquals(46.7, $row['m']['performance']['value']);
        $bytes = $this->get("/intelligence?unit=$area&term={$ac['term']}&export=xlsx")->assertOk()->baseResponse->getFile()->getContent();
        file_put_contents($p = storage_path('app/private/qa-int.xlsx'), $bytes);
        $this->assertTrue(collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($p)->getActiveSheet()->toArray())->contains(fn ($r) => $r[0] === 'QA Intelligence School'));
        $pdf = $this->get("/intelligence?unit=$area&term={$ac['term']}&export=pdf")->assertOk()->getContent();
        $this->assertStringContainsString('QA Intelligence School', $this->pdfText($pdf, 'qa-int'));

        // Layout: managers only, inherited below, other units keep the default.
        $this->post('/intelligence', ['unit' => $area, 'title' => 'X', 'chart' => 'table', 'period' => 30, 'position' => ['enrolment' => 1]])->assertForbidden();
        $this->as('platform');
        $this->post('/intelligence', ['unit' => $area, 'title' => 'Authority A dashboard', 'chart' => 'table', 'period' => 14, 'position' => ['ratio' => 1, 'enrolment' => 2]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/intelligence', ['unit' => $area, 'title' => 'Empty', 'chart' => 'table', 'period' => 14, 'position' => ['ratio' => 0]])->assertSessionHasErrors();
        $layout = \App\Intelligence::layout($school);
        $this->assertSame(['ratio', 'enrolment'], $layout['indicators']);
        $this->assertSame('Authority A dashboard', $layout['title']);
        $this->assertCount(count(\App\Intelligence::INDICATORS), \App\Intelligence::layout($this->id('DEV-B1'))['indicators']);
        $this->as('area');
        $this->get("/intelligence?unit=$school")->assertOk()->assertSee('Authority A dashboard')->assertDontSee('Inspection activity');

        // Scope denial.
        $this->as('other');
        $this->get("/intelligence?unit=$area")->assertForbidden();
        $this->as('teacher');
        $this->get('/intelligence')->assertForbidden();
    }
}
