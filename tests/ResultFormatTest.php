<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\ResultFormat;
use App\Results;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Result formats by education level: 1 to 16 CAs plus the exam, totalling 100, and what the report card shows. */
class ResultFormatTest extends OperationsTestCase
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

    private function format(string $level, array $ca, $exam, array $show = [], ?int $cas = null, string $type = 'marks')
    {
        return $this->post('/standards/formats', ['education' => "education-$level", 'type' => $type, 'cas' => $cas ?? (count($ca) ?: null), 'ca' => $ca, 'exam' => $exam, 'show' => $show]);
    }

    public function test_headquarters_sets_cas_and_exam_marks_for_each_level(): void
    {
        $this->login('hq.officer2');
        $this->get('/standards/formats')->assertOk()->assertSee('2 CAs + Exam')->assertSee('3 CAs + Exam')->assertSee('Comment results')->assertSee('Change format')->assertSee('Format of each session')
            ->assertDontSee('Format assignments')->assertDontSee('Components, one per line')->assertDontSee('Effective')->assertDontSee('Mid-term')->assertDontSee('Publish');
        // Edit and preview are modals on the page itself.
        $page = $this->get('/standards/formats')->assertOk()->assertSee('16 CAs + Exam')->assertDontSee('17 CAs')->assertSee('LEARNER COMMENT RESULT')->assertSee('Number of CAs')->assertDontSee('?edit=', false)->assertDontSee('?preview=', false)->assertDontSee('data-auto-open', false);
        foreach (['primary', 'early-childhood', 'junior-secondary'] as $level) {
            $page->assertSee("<dialog id=\"edit-education-$level\"", false)->assertSee('<dialog id="card-'.ResultFormat::for("education-$level")->id.'"', false);
        }
        // A refused save opens the modal again with what was typed.
        $this->followingRedirects()->from('/standards/formats')->format('primary', ['21', '20'], '50')->assertOk()->assertSee('data-auto-open', false)->assertSee('must total 100. They total 91')->assertSee('value="21"', false);
        $this->followRedirects = false;
        // The total is always 100, the exam is always there, and 16 CAs is the limit.
        $this->format('primary', ['20', '20'], '50')->assertSessionHasErrors();
        $this->format('primary', ['100'], '')->assertSessionHasErrors();
        $this->format('primary', ['40', ''], '60')->assertSessionHasErrors();
        $this->format('primary', array_fill(0, 17, '2'), '66')->assertSessionHasErrors();
        $this->format('primary', [], '', [], 0)->assertSessionHasErrors();
        $this->format('primary', ['40'], '60', ['not-an-option'])->assertSessionHasErrors();
        $this->assertSame([20, 20], ResultFormat::levels()['education-primary']->cas, 'Refused changes save nothing.');
        $this->format('primary', array_fill(0, 16, '2.5'), '60')->assertSessionHasNoErrors()->assertRedirect('/standards/formats');
        $this->assertCount(16, ResultFormat::levels()['education-primary']->cas);
        $this->assertSame('published', ResultFormat::for('education-primary')->state, 'In use at once, without a second officer.');
        // Boxes left over from a larger number of CAs are ignored, and the other levels are untouched.
        $this->format('primary', ['40', '30', '30'], '60', ['class_position'], 1)->assertSessionHasNoErrors();
        $this->assertSame([40], ResultFormat::levels()['education-primary']->cas);
        $this->assertSame(['class_position'], ResultFormat::levels()['education-primary']->options);
        $this->assertSame([10, 10, 20], ResultFormat::levels()['education-junior-secondary']->cas);
        $this->login('cpk.head');
        $this->get('/standards/formats')->assertForbidden();
        $this->format('primary', ['40'], '60')->assertForbidden();
    }

    public function test_a_session_with_results_keeps_its_format_and_the_new_one_starts_next_session(): void
    {
        $class = (int) DB::table('class_groups')->where('name', 'Primary 4A')->value('id');
        $url = ['class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $english = $this->id('subject-english', 'catalog');
        $people = DB::table('placements')->where(['class_id' => $class, 'current' => 1])->orderBy('person_id')->limit(2)->pluck('person_id')->all();
        $sheet = fn () => DB::table('result_sheets')->where(['class_id' => $class, 'term_id' => $url['term']])->first();
        $card = fn () => $this->get("/results/card?sheet={$sheet()->id}&person={$people[0]}&format=html")->assertOk();
        // Before any results, a change is used at once.
        $this->login('hq.officer2');
        $this->format('primary', ['20', '20'], '60', ['ca_breakdown', 'class_position', 'subject_position', 'class_average', 'behaviour', 'rating_key'])->assertSessionHas('status', fn ($m) => str_contains($m, 'in use now'));
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$people[0] => ['ca1' => '15', 'ca2' => '16', 'exam' => '50'], $people[1] => ['ca1' => '10', 'ca2' => '10', 'exam' => '41']]] + $url)->assertSessionHasNoErrors();
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'note' => [$people[0] => 'Words']] + $url)->assertSessionHasErrors();
        $same = fn () => $card()->assertSee('LEARNER PROGRESS REPORT')->assertSee('CA 2 (20)')->assertSee('81.0')->assertSee('Class position 1 of 2')->assertSee('Class average 71.0%')
            ->assertDontSee('C.A. (40)')->assertDontSee('Subject average')->assertDontSee('Grade distribution')->assertDontSee('Times present')->assertDontSee('SCHOOL STAMP')->assertDontSee('Nasarawa State Nasarawa State');
        // Behaviour: the traits are placeholders until ratings are entered, then affective and psychomotor skills appear.
        $same()->assertSee('BEHAVIOURAL DOMAIN')->assertSee('Punctuality')->assertDontSee('AFFECTIVE SKILLS');
        $this->post('/results', ['action' => 'behaviour', 'kind' => 'teacher', 'rating' => [$people[0] => [$this->id('behaviour-punctuality', 'catalog') => 5, $this->id('behaviour-handwriting', 'catalog') => 4]], 'comment' => [$people[0] => 'A steady learner.']] + $url)->assertSessionHasNoErrors();
        $same()->assertSee('AFFECTIVE SKILLS')->assertSee('PSYCHOMOTOR SKILLS');
        $this->get("/marks/remarks?class=$class&term={$url['term']}")->assertOk()->assertSee('name="rating['.$people[0].']['.$this->id('behaviour-punctuality', 'catalog').']" value="5"', false)->assertDontSee('name="comment['.$people[0].']"', false);
        $this->get("/results/card?sheet={$sheet()->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Now this session has results: a change waits for the next session.
        $old = $sheet()->scheme_id;
        $this->login('hq.officer2');
        $this->format('primary', ['10'], '90')->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, '2026/2027 keeps its present format'));
        $this->assertSame($old, ResultFormat::for('education-primary', '2026/2027')->id);
        $new = ResultFormat::for('education-primary', '2027/2028')->id;
        $this->assertNotSame($old, $new);
        $this->get('/standards/formats')->assertOk()->assertSee('New format, from the session after 2026/2027')->assertSee('2 CAs + Exam');
        $this->get('/standards/formats')->assertSee("<dialog id=\"card-$new\"", false)->assertSee('C.A. (10)');
        $this->login('cpk.teacher');
        $same();
        // A class that starts its results later in the same session still gets that session's format.
        $later = DB::table('class_groups')->where('id', $class)->first();
        $term = DB::table('catalog')->find($url['term']);
        $this->assertSame($old, Results::schemeFor($later, $term)->id);
        // Next session: the new format is used, and the old one is archived but still prints the old reports.
        $session = (array) DB::table('catalog')->find($later->session);
        unset($session['id']);
        DB::table('catalog')->where('type', 'session')->update(['eligible' => 0]);
        $next = DB::table('catalog')->where(['type' => 'session', 'name' => '2027/2028'])->value('id')
            ?? DB::table('catalog')->insertGetId(['code' => '2027-2028', 'name' => '2027/2028', 'starts' => '2027-09-13', 'ends' => '2028-07-21'] + $session);
        DB::table('catalog')->where('id', $next)->update(['eligible' => 1]);
        $fresh = (object) (['session' => $next] + (array) $later);
        $this->assertSame($new, Results::schemeFor($fresh, $term)->id);
        $this->login('hq.officer2');
        $this->get('/standards/formats')->assertOk()->assertSee('1 CA + Exam')->assertSeeInOrder(['Format of each session', 'Next new session', 'CA 1: 10, Exam: 90', '2027/2028', 'Current', 'CA 1: 10, Exam: 90', '2026/2027', 'Archived', 'CA 1: 20, CA 2: 20, Exam: 60']);
        $this->get('/standards/formats')->assertSee("<dialog id=\"card-$old\"", false)->assertSee('CA 2 (20)');
        // No results yet in the new session, so a correction is used at once there and only there.
        $this->format('primary', ['30'], '70')->assertSessionHas('status', fn ($m) => str_contains($m, 'in use now'));
        $this->assertSame([30], ResultFormat::levels()['education-primary']->live->cas);
        $this->assertSame($old, ResultFormat::for('education-primary', '2026/2027')->id);
        $this->login('cpk.teacher');
        $same();
    }

    public function test_closed_sessions_keep_their_format_when_no_session_is_current(): void
    {
        DB::table('catalog')->where('type', 'session')->update(['eligible' => 0, 'status' => 'closed']);
        $last = DB::table('catalog')->where(['type' => 'session', 'active' => 1])->max('name');
        $old = ResultFormat::for('education-primary')->id;
        $this->login('hq.officer2');
        $this->get('/standards/formats')->assertOk()->assertSee("$last is closed or already has results");
        $this->format('primary', ['40'], '60')->assertSessionHas('status', fn ($m) => str_contains($m, "$last keeps its present format"));
        foreach (DB::table('catalog')->where(['type' => 'session', 'active' => 1])->pluck('name') as $name) {
            $this->assertSame($old, ResultFormat::for('education-primary', $name)->id);
        }
        $this->assertSame([40], ResultFormat::levels()['education-primary']->next->cas);
        // The next session takes it without anyone doing anything.
        $this->assertNotSame($old, ResultFormat::for('education-primary', '2098/2099')->id);
    }

    public function test_no_later_change_reaches_an_old_session(): void
    {
        $session = $this->id('2026-2027', 'catalog');
        $class = DB::table('class_groups')->where('name', 'Primary 4A')->first();
        $url = ['class' => $class->id, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $english = $this->id('subject-english', 'catalog');
        $person = DB::table('placements')->where(['class_id' => $class->id, 'current' => 1])->orderBy('person_id')->value('person_id');
        $sheet = fn () => DB::table('result_sheets')->where(['class_id' => $class->id, 'term_id' => $url['term']])->first();
        $card = fn () => preg_replace('/<p class="rc-draft">.*?<\/p>/', '', strstr($this->get("/results/card?sheet={$sheet()->id}&person=$person&format=html")->assertOk()->getContent(), '<div class="page rc'));
        $this->login('cpk.teacher');
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$person => ['ca1' => '20', 'ca2' => '20', 'exam' => '45']]] + $url)->assertSessionHasNoErrors();
        $this->post('/results', ['action' => 'behaviour', 'kind' => 'teacher', 'rating' => [$person => [$this->id('behaviour-punctuality', 'catalog') => 5]]] + $url)->assertSessionHasNoErrors();
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $before = $card();
        foreach (['85.0', '<td>A</td>', 'Excellent', 'Punctuality', 'Central Pilot Primary School'] as $text) {
            $this->assertStringContainsString($text, $before);
        }
        // The session ends with the result submitted but never approved.
        $this->login('hq.officer2');
        $this->post('/standards/calendar', ['action' => 'status', 'id' => $session, 'to' => 'closed', 'reason' => 'End of the session', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame('closed', DB::table('catalog')->where('id', $session)->value('status'));
        $locked = $sheet()->grading_id;
        $this->assertNotNull($locked);
        // Then headquarters changes everything a report card shows.
        $this->post('/standards/grading', ['action' => 'grade', 'system' => 'nsubeb-standard', 'key' => 1, 'name' => 'A1', 'min' => '80', 'max' => '100', 'remark' => 'Distinction'])->assertSessionHasNoErrors();
        $this->format('primary', ['10'], '90', ['class_position'])->assertSessionHasNoErrors();
        $this->format('primary', [], '', ['grade'], null, 'comments')->assertSessionHasNoErrors();
        DB::table('catalog')->where('id', $english)->update(['name' => 'Renamed subject']);
        DB::table('catalog')->where('code', 'behaviour-punctuality')->update(['name' => 'Renamed trait', 'active' => 0]);
        DB::table('catalog')->where('type', 'behaviour_rating')->update(['name' => 'Renamed rating']);
        DB::table('units')->where('id', $class->unit_id)->update(['name' => 'Renamed school']);
        $this->assertSame('A1', \App\Grading::body(\App\Standards::gradingFor('education-primary'))['bands'][0]['grade']);
        $this->login('cpk.teacher');
        $this->assertSame($before, $card(), 'The old report is the same, word for word.');
        // Returned, approved or reopened later: still the same report.
        $this->login('cpk.head');
        $this->post('/results', ['action' => 'return', 'comment' => 'Check once more'] + $url)->assertSessionHasNoErrors();
        $this->assertSame($before, $card());
        DB::table('result_sheets')->where('id', $sheet()->id)->update(['state' => 'submitted']);
        $this->post('/results', ['action' => 'approve'] + $url)->assertSessionHasNoErrors();
        $this->assertSame($before, $card());
        $this->login('hq.officer2');
        DB::table('catalog')->where('id', $session)->update(['status' => 'open']);
        $this->post('/standards/grading', ['action' => 'grade', 'system' => 'nsubeb-standard', 'key' => 1, 'name' => 'A2', 'min' => '80', 'max' => '100', 'remark' => 'Distinction'])->assertSessionHasNoErrors();
        $this->login('cpk.head');
        $this->assertSame($before, $card());
        // A class whose results come late in the old session gets that session's grades, not today's.
        DB::table('catalog')->where('id', $session)->update(['status' => 'closed']);
        $late = DB::table('class_groups')->insertGetId(['unit_id' => $class->unit_id, 'session' => $session, 'level' => $class->level, 'name' => 'QA Primary 4Z']);
        $id = DB::table('result_sheets')->insertGetId(['class_id' => $late, 'term_id' => $url['term'], 'scheme_id' => $sheet()->scheme_id, 'state' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('A', Results::scheme(DB::table('result_sheets')->find($id))['bands'][0]['grade']);
    }

    public function test_headquarters_chooses_marks_or_comments_for_ecce(): void
    {
        $ecce = fn () => ResultFormat::levels()['education-early-childhood'];
        $this->assertTrue($ecce()->comments);
        $this->login('hq.officer2');
        // ECCE like the other classes: marks, total, grade and remark from the marks grading system.
        $this->format('early-childhood', ['40'], '60', ['grade', 'remark', 'average'])->assertSessionHasNoErrors();
        $this->assertFalse($ecce()->comments);
        $this->get('/standards/formats')->assertOk()->assertSee('1 CA + Exam')->assertSeeInOrder(['Format of each session', '2025/2026', 'Comment results']);
        $school = $this->id('NS-KRU-001');
        $english = $this->id('subject-english', 'catalog');
        $level = $this->id('level-early-childhood-2', 'catalog');
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $school, 'session' => $this->id('2026-2027', 'catalog'), 'level' => $level, 'name' => 'QA ECCE 2C']);
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $school, 'level' => $level, 'subject' => $english]);
        $person = $this->learner($school, 'Ecce', 'QAEcce3', $class);
        $teacher = DB::table('people')->where('user_id', User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->value('id'))->value('id');
        DB::table('teaching')->insert(['class_id' => $class, 'person_id' => $teacher, 'subject' => null, 'slot' => null]);
        $url = ['class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $this->login('cpk.teacher');
        $this->get("/results?unit=$school&class=$class&term={$url['term']}&subject=$english")->assertOk()->assertDontSee('has comment results')->assertSee(e("/marks?class=$class&term={$url['term']}&subject=$english"), false);
        $this->get("/marks?class=$class&term={$url['term']}&subject=$english")->assertOk()->assertSee('data-c="ca1" data-max="40"', false);
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$person => ['ca1' => '35', 'exam' => '50']]] + $url)->assertSessionHasNoErrors();
        $x = Results::compute(DB::table('result_sheets')->where('class_id', $class)->first())['learners'][$person]['subjects'][$english];
        $this->assertSame([850, 'A', 'Excellent'], [$x['total'], $x['grade'], $x['remark']]);
        // Going back to comments waits for the next session, and this session's marks stay as they are.
        $this->login('hq.officer2');
        $this->format('early-childhood', [], '', ['grade', 'class_position'], null, 'comments')->assertSessionHas('status', fn ($m) => str_contains($m, '2026/2027 keeps its present format'));
        $this->assertTrue($ecce()->next->comments);
        $this->assertSame(['grade'], $ecce()->next->options, 'Positions do not apply to comment results.');
        $this->assertFalse($ecce()->live->comments);
        // Any level can be given either kind.
        $this->format('primary', [], '', ['grade'], null, 'comments')->assertSessionHasNoErrors();
        // A level without a grading system cannot have a format.
        $this->post('/standards/grading', ['action' => 'system', 'system' => 'nsubeb-standard', 'title' => 'NSUBEB Standard Grading', 'education' => ['education-primary'], 'pass_mark' => 40])->assertSessionHasNoErrors();
        $this->format('junior-secondary', ['40'], '60')->assertSessionHasErrors();
    }

    public function test_ecce_teachers_write_comments_and_the_head_moderates_them(): void
    {
        $school = $this->id('NS-KRU-001');
        $level = $this->id('level-early-childhood-2', 'catalog');
        $english = $this->id('subject-english', 'catalog');
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $school, 'session' => $this->id('2026-2027', 'catalog'), 'level' => $level, 'name' => 'QA ECCE 2B']);
        DB::table('level_subjects')->insertOrIgnore(['unit_id' => $school, 'level' => $level, 'subject' => $english]);
        $person = $this->learner($school, 'Ecce', 'QAEcce2', $class);
        $teacher = DB::table('people')->where('user_id', User::where('email', 'cpk.teacher'.DemoSeed::DOMAIN)->value('id'))->value('id');
        DB::table('teaching')->insert(['class_id' => $class, 'person_id' => $teacher, 'subject' => null, 'slot' => null]);
        $url = ['class' => $class, 'term' => $this->id('2026-2027-t1', 'catalog')];
        $page = "/results?unit=$school&class=$class&term={$url['term']}&subject=$english";
        $sheet = fn () => DB::table('result_sheets')->where('class_id', $class)->first();
        $entry = fn () => Results::compute($sheet())['learners'][$person]['subjects'][$english] ?? null;
        $write = fn ($note, $grade) => $this->post('/results', ['action' => 'scores', 'subject' => $english, 'note' => [$person => $note], 'score' => [$person => ['comment' => $grade]]] + $url);
        $this->login('cpk.teacher');
        $this->get($page)->assertOk()->assertSee('has comment results')->assertDontSee('CA 1');
        $this->get("/marks?class=$class&term={$url['term']}&subject=$english")->assertOk()->assertSee('data-row="'.$person.'"', false)->assertSee('data-c="note"', false)->assertDontSee('data-c="ca1"', false);
        // Scores are refused. The comment, the grade, or both can be given.
        $this->post('/results', ['action' => 'scores', 'subject' => $english, 'score' => [$person => ['ca1' => '30']]] + $url)->assertSessionHasErrors();
        $write(str_repeat('x', 301), '')->assertSessionHasErrors();
        $write('', '3')->assertSessionHasNoErrors();
        $this->assertSame(['C', 'Good', null], [$entry()['grade'], $entry()['remark'], $entry()['total']]);
        $write('Can now write the letters A to F.', '')->assertSessionHasNoErrors();
        $this->assertSame([null, 'Can now write the letters A to F.'], [$entry()['grade'], $entry()['remark']]);
        $write('', '')->assertSessionHasNoErrors();
        $this->assertNull($entry());
        $write('Can now write the letters A to F.', '2')->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('Comments done: 1 of')->assertSee('Can now write the letters A to F.');
        $correct = fn (array $d) => $this->post('/results', ['action' => 'revise', 'subject' => $english, 'person' => $person, 'component' => 'comment', 'reason' => 'Clearer wording'] + $d + $url);
        $this->post('/results', ['action' => 'submit'] + $url)->assertSessionHasNoErrors();
        $write('Too late', '1')->assertSessionHasErrors();
        $correct(['note' => 'By the teacher'])->assertForbidden();
        // The head corrects the words before approving: the grade stays, and the change is recorded with its reason.
        $this->login('cpk.head');
        $this->get($page)->assertOk()->assertSee('Moderation: correct a comment or grade');
        $correct([])->assertSessionHasErrors();
        $correct(['note' => 'Writes the letters A to F without help.', 'grade' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['B', 'Writes the letters A to F without help.'], [$entry()['grade'], $entry()['remark']]);
        $this->assertDatabaseHas('result_revisions', ['sheet_id' => $sheet()->id, 'old_note' => 'Can now write the letters A to F.', 'new_note' => 'Writes the letters A to F without help.', 'reason' => 'Clearer wording']);
        $this->post('/results', ['action' => 'approve'] + $url)->assertSessionHasNoErrors();
        $this->get("/results/card?sheet={$sheet()->id}&person=$person&format=html")->assertOk()->assertSee('LEARNER COMMENT RESULT')->assertSee('COMMENTS BY SUBJECT')->assertSee('Writes the letters A to F without help.')->assertSee('B (70 - 79.99)')
            ->assertSee('Total subjects: 1')->assertSee('Class teacher')->assertDontSee('COGNITIVE DOMAIN')->assertDontSee('Exam (')->assertDontSee('Your average');
        $this->get("/results/card?sheet={$sheet()->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("$page&export=xlsx")->assertOk();
        $this->get("/results/session?class=$class")->assertOk();
    }
}
