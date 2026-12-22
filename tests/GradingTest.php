<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Grading;
use App\Models\User;
use App\Results;
use App\Standards;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Grading systems by education level: grades added one or many at a time, in use as soon as they are saved, and picked by the teacher in comment results. */
class GradingTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function grading(array $data)
    {
        return $this->post('/standards/grading', $data);
    }

    private function grades(string $education): array
    {
        return array_column(Grading::body(Standards::gradingFor($education))['bands'], 'grade');
    }

    public function test_page_has_one_system_per_level_and_no_standing_bands_or_dates(): void
    {
        $this->login('hq.officer2');
        $this->get('/standards/grading')->assertOk()->assertSee('NSUBEB Standard Grading')->assertSee('ECCDE')->assertSee('Add grading system')
            ->assertDontSee('standing', false)->assertDontSee('Effective')->assertDontSee('name="effective"', false)->assertDontSee('Publish')->assertDontSee('second HQ officer');
        $this->get('/standards/grading?system=nsubeb-standard')->assertOk()->assertSee('Add multiple grades')->assertSee('Add single grade')->assertSee('Delete selected')->assertSee('#01')->assertSee('80.00%');
        $this->get('/standards/grading?system=nsubeb-standard&add=many')->assertOk()->assertSee('Add another grade')->assertSee('Save all grades')->assertSee('name="min[]"', false);
        $this->get('/standards/grading?system=nothing')->assertNotFound();
        // A level belongs to one system only.
        $this->grading(['action' => 'system', 'title' => 'JSS Grading', 'type' => 'marks', 'education' => ['education-junior-secondary']])->assertSessionHasErrors();
        $this->login('cpk.head');
        $this->grading(['action' => 'grades', 'system' => 'nsubeb-standard', 'name' => ['Z'], 'min' => ['1'], 'max' => ['2'], 'remark' => ['x']])->assertForbidden();
    }

    public function test_separate_system_for_junior_secondary_with_grades_added_together(): void
    {
        $this->login('hq.officer2');
        $this->grading(['action' => 'system', 'system' => 'nsubeb-standard', 'title' => 'Primary Grading', 'education' => ['education-primary'], 'pass_mark' => 40])->assertSessionHasNoErrors();
        $this->assertNull(Standards::gradingFor('education-junior-secondary'));
        $this->grading(['action' => 'system', 'title' => 'JSS Grading', 'type' => 'marks', 'education' => ['education-junior-secondary'], 'pass_mark' => 50])->assertSessionHasNoErrors()->assertRedirect('/standards/grading?system=grading-jss-grading');
        $jss = ['action' => 'grades', 'system' => 'grading-jss-grading'];
        $this->get('/standards/grading?system=grading-jss-grading')->assertOk()->assertSee('not in use yet')->assertSee('No grades yet');
        // Wrong rows are refused and nothing is saved.
        foreach ([[['A', 'B'], ['60', '50'], ['100', '65']], [['A'], ['70'], ['60']], [['A'], ['70'], ['100.555']], [['A', 'a'], ['70', '0'], ['100', '69']], [['A*'], ['70'], ['100']]] as [$n, $lo, $hi]) {
            $this->grading($jss + ['name' => $n, 'min' => $lo, 'max' => $hi, 'remark' => array_fill(0, count($n), 'Good')])->assertSessionHasErrors();
        }
        $this->assertSame([], Grading::systems()['grading-jss-grading']->grades);
        // Whole marks as in KEMIS (60 to 69, then 70) are complete. Blank rows are skipped.
        $this->grading($jss + ['name' => ['Distinction', '', 'Pass', 'F'], 'min' => ['70', '', '50', '0'], 'max' => ['100', '', '69', '49'], 'remark' => ['Excellent', '', 'Good', 'Fail']])->assertSessionHasNoErrors();
        $this->assertSame(['Distinction', 'Pass', 'F'], $this->grades('education-junior-secondary'));
        $this->assertSame(today()->toDateString(), Standards::gradingFor('education-junior-secondary')->effective);
        $this->assertSame('published', Standards::gradingFor('education-junior-secondary')->state, 'In use at once, without a second officer.');
        $this->assertCount(6, $this->grades('education-primary'));
        // Deleting a grade leaves a gap: the last complete grades stay in use until it is filled.
        $f = collect(Grading::systems()['grading-jss-grading']->grades)->firstWhere('grade', 'Pass')['key'];
        $this->grading(['action' => 'grades-delete', 'system' => 'grading-jss-grading', 'keys' => [$f]])->assertSessionHasNoErrors();
        $this->assertSame(['Distinction', 'Pass', 'F'], $this->grades('education-junior-secondary'));
        $this->get('/standards/grading?system=grading-jss-grading')->assertOk()->assertSee('No grade covers marks between 49 and 70.')->assertSee('previous grades still apply');
        $this->grading($jss + ['name' => ['C', 'D'], 'min' => ['60', '50'], 'max' => ['69', '59'], 'remark' => ['Good', 'Pass']])->assertSessionHasNoErrors();
        $this->assertSame(['Distinction', 'C', 'D', 'F'], $this->grades('education-junior-secondary'));
        // A page opened before someone else's change cannot overwrite it.
        $work = Grading::systems()['grading-jss-grading'];
        $edit = ['action' => 'grade', 'system' => 'grading-jss-grading', 'key' => $work->grades[0]['key'], 'min' => '70', 'max' => '100', 'remark' => 'Excellent'];
        $this->grading($edit + ['name' => 'A', 'base' => $work->work->id])->assertSessionHasNoErrors();
        $this->grading($edit + ['name' => 'B', 'base' => $work->work->id])->assertSessionHasErrors();
        $this->assertSame('A', $this->grades('education-junior-secondary')[0]);
        // Unused, so it can be deleted.
        $this->grading(['action' => 'system-delete', 'system' => 'grading-jss-grading'])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('definitions')->where('code', 'grading-jss-grading')->exists());
        // The sample data does not bring back a system HQ deleted.
        $this->grading(['action' => 'system-delete', 'system' => 'nsubeb-standard'])->assertSessionHasNoErrors();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
        $this->assertNull(Standards::gradingFor('education-primary'));
    }

    public function test_a_change_reaches_open_results_at_once_and_never_approved_ones(): void
    {
        $class = (int) DB::table('class_groups')->where('name', 'Primary 4A')->value('id');
        $url = ['class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $english = $this->id('subject-english', 'catalog');
        $person = (int) DB::table('placements')->where(['class_id' => $class, 'current' => 1])->orderBy('person_id')->value('person_id');
        $grade = fn () => Results::compute(DB::table('result_sheets')->where(['class_id' => $class, 'term_id' => $url['term']])->first())['learners'][$person]['subjects'][$english];
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$person => ['ca1' => '16', 'ca2' => '16', 'exam' => '43']]] + $url)->assertSessionHasNoErrors();
        $this->assertSame('B', $grade()['grade']);
        $rename = function (string $name) {
            $this->login('hq.officer2');
            $b = Grading::systems()['nsubeb-standard']->grades[1];
            $this->grading(['action' => 'grade', 'system' => 'nsubeb-standard', 'key' => $b['key'], 'name' => $name, 'min' => (string) $b['min'], 'max' => (string) $b['max'], 'remark' => 'Very Good'])->assertSessionHasNoErrors();
        };
        $rename('B2');
        $this->assertSame('B2', $grade()['grade'], 'In use as soon as it is saved.');
        $this->grading(['action' => 'system', 'system' => 'nsubeb-standard', 'title' => 'NSUBEB Standard Grading', 'education' => ['education-primary', 'education-junior-secondary'], 'pass_mark' => 80])->assertSessionHasNoErrors();
        $this->assertFalse($grade()['pass']);
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->post('/results', ['action' => 'approve'] + $url)->assertSessionHasNoErrors();
        $rename('B3');
        $this->assertSame('B2', $grade()['grade'], 'An approved result keeps its grades.');
        $this->grading(['action' => 'system-delete', 'system' => 'nsubeb-standard'])->assertSessionHasErrors();
        // Returned to the teacher, the sheet follows the grades in use again.
        $this->login('cpk.head');
        $this->post('/results', ['action' => 'return', 'comment' => 'Check the exam'] + $url)->assertSessionHasNoErrors();
        $this->assertSame('B3', $grade()['grade']);
    }

    public function test_comment_results_use_the_grades_of_the_level(): void
    {
        $school = $this->id('NS-KRU-001');
        $english = $this->id('subject-english', 'catalog');
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $school, 'session' => $this->id('2026-2027', 'catalog'), 'level' => $this->id('level-early-childhood-2', 'catalog'), 'name' => 'QA ECCE 2A']);
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $school, 'level' => $this->id('level-early-childhood-2', 'catalog'), 'subject' => $english]);
        $person = $this->learner($school, 'Ecce', 'QAEcce1', $class);
        $teacher = DB::table('people')->where('user_id', User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->value('id'))->value('id');
        DB::table('teaching')->insert(['class_id' => $class, 'person_id' => $teacher, 'subject' => null, 'slot' => null]);
        $url = ['class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $page = "/results?unit=$school&class=$class&term={$url['term']}&subject=$english";
        $sheet = fn () => DB::table('result_sheets')->where(['class_id' => $class, 'term_id' => $url['term']])->first();
        $save = fn ($v) => $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$person => ['comment' => $v]]] + $url);
        $this->login('hq.officer2');
        $this->post('/standards/formats', ['education' => 'education-early-childhood', 'type' => 'comments', 'show' => ['grade', 'remark', 'grading_scale', 'teacher_comment']])->assertSessionHasNoErrors();
        $this->login('cpk.teacher');
        $this->get($page)->assertOk()->assertSee('has comment results')->assertSee('A (80 – 100) Excellent')->assertDontSee('Pass mark');
        $save('99')->assertSessionHasErrors();
        $save('2')->assertSessionHasNoErrors();
        $x = Results::compute($sheet())['learners'][$person];
        $this->assertSame(['B', null, null], [$x['subjects'][$english]['grade'], $x['subjects'][$english]['total'], $x['average']]);
        $this->get($page)->assertOk()->assertSee('Very Good');
        $this->get("/marks/excel?class=$class&term={$url['term']}&subject=$english")->assertSessionHasErrors();
        // A grade teachers have given cannot be deleted while results are open; an unused one can.
        $this->login('hq.officer2');
        $this->grading(['action' => 'grades-delete', 'system' => 'nsubeb-standard', 'keys' => [2]])->assertSessionHasErrors();
        $this->grading(['action' => 'system-delete', 'system' => 'nsubeb-standard'])->assertSessionHasErrors();
        $this->grading(['action' => 'grades-delete', 'system' => 'nsubeb-standard', 'keys' => [4]])->assertSessionHasNoErrors();
        $this->grading(['action' => 'grades', 'system' => 'nsubeb-standard', 'name' => ['P'], 'min' => ['50'], 'max' => ['59.99'], 'remark' => ['Trying']])->assertSessionHasNoErrors();
        $this->assertSame(7, collect(Grading::systems()['nsubeb-standard']->grades)->firstWhere('grade', 'P')['key'], 'The number of a deleted grade is not used again.');
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->post('/results', ['action' => 'approve'] + $url)->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('New grade');
        $this->post('/results', ['action' => 'revise', 'subject' => $english, 'person' => $person, 'component' => 'comment', 'value' => '1', 'reason' => 'Typing mistake'] + $url)->assertSessionHasNoErrors();
        $this->get("/results/card?sheet={$sheet()->id}&person=$person&format=html")->assertOk()->assertSee('LEARNER COMMENT RESULT')->assertSee('A (80 - 100)')->assertSee('P (50 - 59.99)')->assertSee('Excellent')->assertDontSee('Your average')->assertDontSee('Subject average');
        $this->get("/results/card?sheet={$sheet()->id}&person=$person")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("$page&export=xlsx")->assertOk();
    }
}
