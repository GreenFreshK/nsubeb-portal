<?php

namespace Tests;

use App\Results;
use Illuminate\Support\Facades\DB;

class ResultsTest extends OperationsTestCase
{
    private function scheme($unit, $code = 'qa-scheme', $components = "ca1, First test, 20\nca2, Second test, 20\nexam, Examination, 60")
    {
        $this->as('platform');
        $this->post('/results/schemes', ['unit' => $unit, 'code' => $code, 'title' => 'QA scheme', 'effective' => today()->subYear()->toDateString(), 'pass_mark' => 40, 'behaviour_scale' => 5,
            'components' => $components, 'bands' => "70, A, Excellent\n60, B, Very good\n50, C, Good\n40, D, Pass\n0, F, Fail"])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('definitions')->where(['family' => 'assessment_scheme', 'code' => $code, 'unit_id' => $unit])->orderByDesc('version')->value('id');
        // Phase 4A: a second HQ officer publishes (policy standards_second_officer).
        $this->as('hq');
        $this->post('/results/schemes', ['unit' => $unit, 'id' => $id, 'action' => 'publish'])->assertRedirect();
        $this->as('platform');

        return $id;
    }

    private function setupClass(): array
    {
        $a = $this->id('DEV-A1');
        $ac = $this->academic($a, 'res');
        $learners = [];
        foreach (['Ada', 'Bola', 'Chidi', 'Dami'] as $i => $n) {
            $learners[] = $this->learner($a, 'Result'.$n, 'QARes'.$i, $ac['class']);
        }
        $english = $this->id('subject-english', 'catalog');
        $maths = $this->id('subject-mathematics', 'catalog');
        $cg = DB::table('class_groups')->find($ac['class']);
        DB::table('level_subjects')->insertOrIgnore([['unit_id' => $cg->unit_id, 'level' => $cg->level, 'subject' => $english], ['unit_id' => $cg->unit_id, 'level' => $cg->level, 'subject' => $maths]]);
        $teacher = $this->staff($a, 'ResTeacher');
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $user->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => $english, 'slot' => null]);

        return compact('a', 'ac', 'learners', 'english', 'maths');
    }

    public function test_scheme_validation_and_calculator()
    {
        $hq = $this->id('HQ');
        $this->as('platform');
        // Invalid components and bands are rejected without saving.
        $this->post('/results/schemes', ['unit' => $hq, 'code' => 'qa-bad', 'title' => 'Bad', 'effective' => today()->toDateString(), 'pass_mark' => 40, 'behaviour_scale' => 5,
            'components' => 'ca1, Test, 20.25', 'bands' => '50, A, x'])->assertSessionHasErrors();
        $this->assertNull(DB::table('definitions')->where('code', 'qa-bad')->first());
        $this->assertSame(125, Results::tenths('12.5'));
        $this->assertNull(Results::tenths('12.55'));
        $this->assertNull(Results::tenths('-1'));
        $scheme = $this->scheme($hq);
        extract($this->setupClass());
        $this->as('school');
        $sheet = DB::transaction(fn () => app(Results::class)->sheet($ac['class'], $ac['term'], true));
        $this->assertSame($scheme, $sheet->scheme_id);
        // Ada 18.5+20+60 = 98.5; Bola recorded zeros; Chidi absent in exam; Dami ties Ada in Maths; Bola missing a Maths component.
        $scores = [
            $learners[0] => ['ca1' => '18.5', 'ca2' => '20', 'exam' => '60'],
            $learners[1] => ['ca1' => '0', 'ca2' => '0', 'exam' => '0'],
            $learners[2] => ['ca1' => '10', 'ca2' => '10', 'exam' => 'ABS'],
            $learners[3] => ['ca1' => '18.5', 'ca2' => '20', 'exam' => '60'],
        ];
        $this->post('/results', ['action' => 'scores', 'class' => $ac['class'], 'term' => $ac['term'], 'subject' => $english, 'score' => $scores])->assertSessionHasNoErrors();
        $maths_scores = [$learners[0] => ['ca1' => '10', 'ca2' => '10', 'exam' => '30'], $learners[1] => ['ca1' => '5', 'ca2' => '5'], $learners[3] => ['ca1' => '12.5', 'ca2' => '7.5', 'exam' => '30']];
        $this->post('/results', ['action' => 'scores', 'class' => $ac['class'], 'term' => $ac['term'], 'subject' => $maths, 'score' => $maths_scores])->assertSessionHasNoErrors();
        // Out of range and two-decimal values are refused.
        $this->post('/results', ['action' => 'scores', 'class' => $ac['class'], 'term' => $ac['term'], 'subject' => $maths, 'score' => [$learners[2] => ['ca1' => '21']]])->assertSessionHasErrors();
        $this->post('/results', ['action' => 'scores', 'class' => $ac['class'], 'term' => $ac['term'], 'subject' => $maths, 'score' => [$learners[2] => ['ca1' => '1.25']]])->assertSessionHasErrors();
        $res = Results::compute(DB::table('result_sheets')->find($sheet->id));
        $l = $res['learners'];
        $this->assertSame(985, $l[$learners[0]]['subjects'][$english]['total']);
        $this->assertSame('A', $l[$learners[0]]['subjects'][$english]['grade']);
        $this->assertSame(0, $l[$learners[1]]['subjects'][$english]['total']);
        $this->assertSame('F', $l[$learners[1]]['subjects'][$english]['grade']);
        $this->assertSame(200, $l[$learners[2]]['subjects'][$english]['total']);
        $this->assertTrue($l[$learners[2]]['subjects'][$english]['cells']['exam']['absent']);
        $this->assertNull($l[$learners[1]]['subjects'][$maths]['total']);
        $this->assertArrayNotHasKey($maths, $l[$learners[2]]['subjects']);
        // Ties share a position and the next position is skipped (1, 1, 3, 4).
        $this->assertSame([1, 4, 3, 1], array_map(fn ($p) => $l[$p]['subjects'][$english]['position'], $learners));
        $this->assertSame([1, 1], [$l[$learners[0]]['subjects'][$maths]['position'], $l[$learners[3]]['subjects'][$maths]['position']]);
        // Class mean of English totals 98.5+0+20+98.5 = 217/4 = 54.25, rounded half up to 54.3.
        $this->assertSame(543, $res['stats'][$english]['mean']);
        $this->assertSame([985, 0], [$res['stats'][$english]['max'], $res['stats'][$english]['min']]);
        // Ada average (98.5 + 50.0) / 2 = 74.25 -> 74.3. Bola has one complete subject: 0.0.
        $this->assertSame(743, $l[$learners[0]]['average']);
        $this->assertSame(0, $l[$learners[1]]['average']);
        $this->assertSame(1, $l[$learners[0]]['position']);
        $this->assertSame(4, $res['ranked']);
        // Non-100 maximum: percentage of a 50-mark scheme.
        $this->assertSame('74.3', Results::fmt(743));

        // Scheme versioning: a new published version does not change the open sheet.
        $v2 = $this->scheme($this->id('HQ'), 'qa-scheme', "ca1, Test, 40\nexam, Exam, 60");
        $this->assertNotSame($v2, $scheme);
        $this->assertSame($scheme, DB::table('result_sheets')->find($sheet->id)->scheme_id);
        $this->assertSame('superseded', DB::table('definitions')->find($scheme)->state);
    }

    public function test_workflow_release_learner_view_revision_and_outputs()
    {
        $this->scheme($this->id('HQ'));
        extract($this->setupClass());
        $sheetUrl = ['class' => $ac['class'], 'term' => $ac['term']];
        $this->as('teacher');
        $this->get('/results?'.http_build_query(['unit' => $a] + $sheetUrl + ['subject' => $english]))->assertOk()->assertSee('Enter marks');
        $score = fn ($v) => array_fill_keys($learners, ['ca1' => $v, 'ca2' => $v, 'exam' => '40']);
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => $score('15')] + $sheetUrl)->assertSessionHasNoErrors();
        // Teacher is not assigned to Mathematics.
        $this->post('/results', ['action' => 'scores', 'subject' => $maths, 'score' => $score('15')] + $sheetUrl)->assertSessionHasErrors();
        // Template round trip. The upload is a preview first (tests/MarksTest.php covers the rest).
        $bytes = $this->get('/marks/excel?'.http_build_query($sheetUrl + ['subject' => $english]))->assertOk()->baseResponse->getFile()->getContent();
        $path = storage_path('app/private/qa-scores.xlsx');
        file_put_contents($path, $bytes);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $tab = $book->getSheetByName('Scores');
        $rows = array_slice($tab->toArray(), 5);
        $this->assertSame(['Learner ID', 'Name', 'First test /20', 'Second test /20', 'Examination /60'], $rows[0]);
        $tab->setCellValue('C7', 19.5)->setCellValue('E7', 'ABS');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $upload = new \Illuminate\Http\UploadedFile($path, 'scores.xlsx', null, null, true);
        $preview = $this->post('/marks/excel', ['subject' => $english, 'file' => $upload] + $sheetUrl)->assertSessionHasNoErrors()->headers->get('Location');
        $this->post($preview, ['action' => 'confirm'])->assertSessionHasNoErrors();
        $first = DB::table('people')->where('identifier', $rows[1][0])->value('id');
        $sheet = DB::table('result_sheets')->where(['class_id' => $ac['class'], 'term_id' => $ac['term']])->first();
        $this->assertEquals(19.5, DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $first, 'component' => 'ca1'])->value('score'));
        $this->assertSame(1, (int) DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $first, 'component' => 'exam'])->value('absent'));
        $this->post('/results', ['action' => 'behaviour', 'kind' => 'teacher', 'rating' => [$learners[0] => []], 'comment' => [$learners[0] => 'Works hard']] + $sheetUrl)->assertSessionHasNoErrors();

        // Learner account: denied before release.
        $learnerUser = \App\Models\User::create(['name' => 'QA Learner', 'email' => 'qa-learner@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('people')->where('id', $learners[0])->update(['user_id' => $learnerUser->id]);
        DB::table('assignments')->insert(['user_id' => $learnerUser->id, 'role_id' => $this->id('learner', 'roles'), 'unit_id' => $a, 'created_at' => now(), 'updated_at' => now()]);
        $this->flushSession()->actingAs($learnerUser);
        $this->get('/results/card?sheet='.$sheet->id.'&person='.$learners[0].'&format=html')->assertForbidden();
        $this->get('/results/mine')->assertOk()->assertSee('No released results');

        // Submit by the teacher, approval by a different officer, release.
        $this->as('teacher');
        $this->post('/results', ['action' => 'submit'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->post('/results', ['action' => 'approve'] + $sheetUrl)->assertForbidden();
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => $score('1')] + $sheetUrl)->assertSessionHasErrors();
        $this->as('school');
        $this->post('/results', ['action' => 'return', 'comment' => 'Check exam scores'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->assertSame('draft', DB::table('result_sheets')->find($sheet->id)->state);
        $this->as('teacher');
        $this->post('/results', ['action' => 'submit'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->as('school');
        $this->post('/results', ['action' => 'approve'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->post('/results', ['action' => 'release'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->assertSame('released', DB::table('result_sheets')->find($sheet->id)->state);
        $this->assertSame(['draft', 'submitted', 'draft', 'submitted', 'approved', 'released'], \App\Ops::steps('result-sheet', $sheet->id)->pluck('to_stage')->all());

        // Learner now sees only their own released card.
        $this->flushSession()->actingAs($learnerUser);
        $this->get('/results/mine')->assertOk()->assertSee('Ops term res');
        $this->get('/results/card?sheet='.$sheet->id.'&person='.$learners[0].'&format=html')->assertOk()->assertSee('Works hard');
        $this->get('/results/card?sheet='.$sheet->id.'&person='.$learners[1].'&format=html')->assertForbidden();
        $this->get('/results?unit='.$a)->assertForbidden();

        // Reasoned revision after release returns the sheet to approved.
        $this->as('teacher');
        $this->post('/results', ['action' => 'revise', 'subject' => $english, 'person' => $learners[1], 'component' => 'exam', 'value' => '45', 'reason' => 'Marking error'] + $sheetUrl)->assertForbidden();
        $this->as('school');
        $this->post('/results', ['action' => 'revise', 'subject' => $english, 'person' => $learners[1], 'component' => 'exam', 'value' => '45', 'reason' => 'Marking error'] + $sheetUrl)->assertSessionHasNoErrors();
        $this->assertSame('approved', DB::table('result_sheets')->find($sheet->id)->state);
        $this->assertSame(1, DB::table('result_revisions')->where('sheet_id', $sheet->id)->count());
        $this->flushSession()->actingAs($learnerUser);
        $this->get('/results/card?sheet='.$sheet->id.'&person='.$learners[0].'&format=html')->assertForbidden();
        $this->as('school');
        $this->post('/results', ['action' => 'release'] + $sheetUrl)->assertSessionHasNoErrors();

        // Outputs reconcile with the calculator.
        $res = Results::compute(DB::table('result_sheets')->find($sheet->id));
        $avg = Results::fmt($res['learners'][$learners[1]]['average']);
        $this->assertSame('75.0', $avg);
        $pdf = $this->get('/results/card?sheet='.$sheet->id.'&person='.$learners[1])->assertOk()->getContent();
        $text = $this->pdfText($pdf, 'qa-report-card');
        $this->assertStringContainsString('ResultBola', $text);
        $this->assertStringContainsString('75.0', $text);
        $bytes = $this->get('/results?'.http_build_query(['unit' => $a] + $sheetUrl + ['export' => 'xlsx']))->assertOk()->baseResponse->getFile()->getContent();
        file_put_contents($path, $bytes);
        $data = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();
        $line = collect($data)->first(fn ($row) => ($row[2] ?? '') === 'ResultBola, Pupil');
        $this->assertEquals(75.0, (float) end($line));
        $this->get('/results/session?class='.$ac['class'])->assertOk();
        // Another school cannot read the sheet.
        $this->as('other');
        $this->get('/results/card?sheet='.$sheet->id.'&format=html')->assertForbidden();
    }

    public function test_cbt_bank_attempt_and_posting()
    {
        $this->scheme($this->id('HQ'));
        extract($this->setupClass());
        $this->as('teacher');
        DB::table('catalog')->whereIn('type', ['session', 'term'])->update(['eligible' => 0]);
        DB::table('catalog')->whereIn('id', [$ac['session'], $ac['term']])->update(['eligible' => 1]);
        $pair = "{$ac['level']}-$english";
        foreach ([['2+2', ['3', '4', '5'], 1], ['Capital of Nasarawa', ['Lafia', 'Keffi'], 0], ['5x2', ['10', '12'], 0]] as [$body, $options, $answer]) {
            $this->post('/questions', ['scope' => 'school', 'unit' => $a, 'pair' => $pair, 'term' => 1, 'type' => 'single', 'body' => $body, 'option' => $options, 'correct' => [$answer], 'marks' => 2, 'difficulty' => 'easy'])->assertSessionHasNoErrors();
        }
        $ids = DB::table('questions')->where('subject', $english)->whereIn('body', ['2+2', 'Capital of Nasarawa', '5x2'])->orderBy('id')->pluck('id')->all();
        $this->assertCount(3, $ids);
        $this->post('/cbt/tests', ['scope' => 'school', 'unit' => $a, 'pair' => $pair, 'term_id' => $ac['term'], 'title' => 'QA CBT', 'mode' => 'exam', 'component' => 'ca1', 'minutes' => 20, 'attempts' => 1, 'pass_mark' => 50,
            'opens_at' => now()->subHour()->toDateTimeString(), 'closes_at' => now()->addHour()->toDateTimeString(), 'classes' => [$ac['class']], 'shuffle_questions' => 0])->assertSessionHasNoErrors();
        $test = DB::table('cbt_tests')->where('title', 'QA CBT')->first();
        $this->post("/cbt/tests/$test->id/questions", ['questions' => $ids, 'pick' => 'fixed'])->assertSessionHasNoErrors();
        $this->post("/cbt/tests/$test->id", ['action' => 'open'])->assertSessionHasNoErrors();
        $learnerUser = \App\Models\User::create(['name' => 'QA Taker', 'email' => 'qa-taker@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('people')->where('id', $learners[0])->update(['user_id' => $learnerUser->id]);
        DB::table('assignments')->insert(['user_id' => $learnerUser->id, 'role_id' => $this->id('learner', 'roles'), 'unit_id' => $a, 'created_at' => now(), 'updated_at' => now()]);
        $this->flushSession()->actingAs($learnerUser);
        $this->get('/cbt')->assertOk()->assertSee('QA CBT');
        $this->post("/learn/test/$test->id/start")->assertRedirect();
        $attempt = DB::table('cbt_attempts')->where(['test_id' => $test->id, 'person_id' => $learners[0]])->first();
        $page = $this->get("/learn/attempt/$attempt->id")->assertOk()->assertSee('Capital of Nasarawa');
        // The answer key is never sent to the browser.
        $this->assertStringNotContainsString('"answers"', $page->getContent());
        // Two of three correct: 4 of 6 marks.
        $this->post("/learn/attempt/$attempt->id/submit", ['answer' => [1 => [1], 2 => [0], 3 => [1]]])->assertRedirect();
        $this->assertEquals(4.0, DB::table('cbt_attempts')->where('id', $attempt->id)->value('score'));
        $this->post("/learn/test/$test->id/start")->assertSessionHasErrors();
        // Teacher posts the scaled score: 4/6 of 20 = 13.3.
        $this->as('teacher');
        $this->get("/cbt/tests/$test->id/results")->assertOk()->assertSee('ResultAda');
        $this->post("/cbt/tests/$test->id", ['action' => 'close'])->assertSessionHasNoErrors();
        $this->post("/cbt/tests/$test->id/transfer/{$ac['class']}")->assertSessionHasNoErrors();
        $sheet = DB::table('result_sheets')->where(['class_id' => $ac['class'], 'term_id' => $ac['term']])->first();
        $this->assertEquals(13.3, DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $learners[0], 'component' => 'ca1'])->value('score'));
        $this->assertSame('cbt', DB::table('scores')->where(['sheet_id' => $sheet->id, 'person_id' => $learners[0], 'component' => 'ca1'])->value('source'));
        // Another school cannot open the results.
        $this->as('other');
        $this->get("/cbt/tests/$test->id/results")->assertForbidden();
    }
}
