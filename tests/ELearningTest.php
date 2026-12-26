<?php

namespace Tests;

use App\Attempts;
use App\Cbt;
use App\Content;
use App\Models\User;
use App\Progress;
use App\QuestionImport;
use App\Questions;
use App\Reports\QuestionStatistics;
use App\Results;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Central content, question imports, the test engine, streaks, lessons, videos and their reports. */
class ELearningTest extends OperationsTestCase
{
    private array $x;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $a = (int) $this->id('DEV-A1');
        $ac = $this->academic($a, 'el');
        DB::table('catalog')->whereIn('type', ['session', 'term'])->update(['eligible' => 0]);
        DB::table('catalog')->whereIn('id', [$ac['session'], $ac['term']])->update(['eligible' => 1]);
        DB::table('catalog')->where('id', $ac['term'])->update(['position' => 1]);
        $learners = [];
        foreach (['Ada', 'Bola', 'Chidi'] as $i => $n) {
            $learners[] = $this->learner($a, 'Learn'.$n, 'QALearn'.$i, $ac['class']);
        }
        foreach (['hausa' => 'Hausa', 'igbo' => 'Igbo'] as $code => $name) {
            DB::table('catalog')->insertOrIgnore(['type' => 'subject', 'code' => "subject-$code", 'name' => $name, 'position' => 50, 'active' => 1]);
        }
        DB::table('catalog')->insertOrIgnore(['type' => 'subject_choice', 'code' => 'choice-nigerian-language', 'name' => 'Nigerian Language', 'position' => 1, 'active' => 1, 'choices' => json_encode(['choose' => 1, 'subjects' => ['subject-hausa', 'subject-igbo']])]);
        $s = [];
        foreach (['english', 'mathematics', 'hausa', 'igbo'] as $code) {
            $s[$code] = (int) $this->id("subject-$code", 'catalog');
        }
        foreach (['english', 'hausa', 'igbo'] as $code) {
            DB::table('level_subjects')->insertOrIgnore(['unit_id' => $a, 'level' => $ac['level'], 'subject' => $s[$code]]);
        }
        foreach ([[0, 'hausa'], [1, 'igbo'], [2, 'igbo']] as [$i, $code]) {
            DB::table('learner_options')->insert(['person_id' => $learners[$i], 'session' => $ac['session'], 'choice' => 'choice-nigerian-language', 'subject' => $s[$code], 'officer' => $this->user('platform')->id, 'created_at' => now()]);
        }
        $teacher = $this->staff($a, 'LearnTeacher');
        DB::table('people')->where('user_id', $this->user('teacher')->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $this->user('teacher')->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => $s['english'], 'slot' => null]);
        $dev = $this->staff((int) $this->id('DEV-B1'), 'LearnDeveloper');
        $this->x = ['school' => $a, 'class' => (int) $ac['class'], 'term' => (int) $ac['term'], 'session' => (int) $ac['session'], 'level' => (int) $ac['level'], 'people' => $learners, 'dev' => $dev, 'devUser' => $this->login($dev, 'teacher', (int) $this->id('DEV-B1')),
            'ada' => $this->login($learners[0], 'learner', $a), 'bola' => $this->login($learners[1], 'learner', $a)] + $s;
        $this->x['pair'] = $this->x['level'].'-'.$s['english'];
        DB::table('definitions')->insert(['family' => 'assessment_scheme', 'code' => 'qa-el', 'unit_id' => $a, 'version' => 1, 'title' => 'QA', 'state' => 'published', 'effective' => today()->subYear()->toDateString(), 'officer' => $this->user('platform')->id, 'publisher' => $this->user('hq')->id, 'created_at' => now(), 'updated_at' => now(),
            'body' => json_encode(['components' => [['code' => 'ca1', 'name' => 'First test', 'max' => 20], ['code' => 'exam', 'name' => 'Examination', 'max' => 80]], 'bands' => [['min' => 50, 'grade' => 'C', 'remark' => 'Good'], ['min' => 0, 'grade' => 'F', 'remark' => 'Fail']], 'pass_mark' => 40, 'behaviour_scale' => 5, 'education' => [], 'options' => ['subject_comment']])]);
    }

    private function login(int $person, string $role, int $unit): User
    {
        $u = User::create(['name' => 'QA '.++$this->n, 'email' => 'qa-el-'.$this->n.'@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('people')->where('id', $person)->update(['user_id' => $u->id]);
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => $this->id($role, 'roles'), 'unit_id' => $unit, 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function on(User $u)
    {
        return $this->flushSession()->actingAs($u->fresh());
    }

    private function assign(array $more = []): void
    {
        DB::table('subject_developers')->insert($more + ['person_id' => $this->x['dev'], 'subject' => $this->x['english'], 'level' => $this->x['level'], 'starts' => today()->subDay()->toDateString(), 'ends' => null, 'officer' => $this->user('hq')->id, 'created_at' => now()]);
    }

    private function topic(int $week = 1, int $day = 1, string $topic = 'Nouns', string $subject = 'english'): int
    {
        return DB::table('scheme_items')->insertGetId(['curriculum' => Content::curriculum(), 'level' => $this->x['level'], 'subject' => $this->x[$subject], 'term' => 1, 'week' => $week, 'day' => $day, 'position' => 1, 'topic' => $topic, 'subtopic' => null, 'objectives' => 'Name things', 'active' => 1, 'officer' => $this->user('hq')->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A question in the bank, built by the same checks as the form. */
    private function question(array $in = [], array $more = []): int
    {
        $this->n++;
        [$row, $bad] = Questions::build($in + ['type' => 'single', 'body' => "Pick the noun $this->n", 'options' => [['text' => 'run', 'correct' => false], ['text' => 'table', 'correct' => true], ['text' => 'blue', 'correct' => false]], 'explanation' => 'SECRET-WHY', 'marks' => 1]);
        $this->assertSame([], $bad);
        $id = DB::table('questions')->insertGetId($more + $row + ['hash' => Questions::hash($row, $this->x['english']), 'scope' => 'school', 'unit_id' => $this->x['school'], 'curriculum' => Content::curriculum(), 'level' => $this->x['level'], 'subject' => $this->x['english'], 'term' => 1, 'week' => 1, 'topic' => 'Nouns', 'state' => 'published', 'author' => $this->user('teacher')->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('questions')->where('id', $id)->update(['root_id' => $id]);

        return $id;
    }

    private function settings(array $more = []): array
    {
        return $more + ['scope' => 'school', 'kind' => 'assessed', 'unit' => $this->x['school'], 'pair' => $this->x['pair'], 'term_id' => $this->x['term'], 'title' => 'QA test', 'mode' => 'exam', 'component' => 'ca1', 'minutes' => 20, 'attempts' => 1, 'scoring' => 'best', 'show_score' => 'now', 'pass_mark' => 50,
            'opens_at' => now()->subHour()->toDateTimeString(), 'closes_at' => now()->addHour()->toDateTimeString(), 'classes' => [$this->x['class']]];
    }

    /** A school test made, filled and opened through the pages by the teacher. */
    private function assessed(array $questions, array $more = []): int
    {
        $this->as('teacher')->post('/cbt/tests', $this->settings($more))->assertSessionHasNoErrors();
        $id = (int) DB::table('cbt_tests')->max('id');
        $this->post("/cbt/tests/$id/questions", ['questions' => $questions, 'pick' => 'fixed'])->assertSessionHasNoErrors();
        $this->post("/cbt/tests/$id", ['action' => 'open'])->assertSessionHasNoErrors();

        return $id;
    }

    /** A published central practice test, as the workflow leaves it. */
    private function practice(array $questions, array $more = []): int
    {
        $set = $more + ['scope' => 'central', 'kind' => 'practice', 'mode' => 'practice', 'unit_id' => Content::hq(), 'title' => 'QA practice', 'level' => $this->x['level'], 'subject' => $this->x['english'], 'term_id' => $this->x['term'], 'term' => 1, 'week' => 1, 'session' => $this->x['session'], 'questions' => json_encode($questions), 'pick' => 'fixed',
            'attempts' => 0, 'scoring' => 'best', 'pass_mark' => 50, 'show_score' => 'now', 'shuffle_questions' => 0, 'shuffle_options' => 0, 'state' => 'published', 'author' => $this->x['devUser']->id, 'created_at' => now(), 'updated_at' => now()];
        $id = DB::table('cbt_tests')->insertGetId($set);
        DB::table('cbt_tests')->where('id', $id)->update(Cbt::freeze((object) ($set + ['id' => $id])) + ['root_id' => $id]);

        return $id;
    }

    private function begin(User $who, int $test): int
    {
        $this->on($who)->post("/learn/test/$test/start")->assertSessionHasNoErrors();

        return (int) DB::table('cbt_attempts')->where('test_id', $test)->max('id');
    }

    private function reply(int $attempt, int $n, $answer)
    {
        return $this->postJson("/learn/attempt/$attempt/answer", ['n' => $n, 'answer' => $answer]);
    }

    private function word(string $bytes): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'qaw').'.docx';
        file_put_contents($p, $bytes);

        return new UploadedFile($p, 'questions.docx', null, null, true);
    }

    private function pdf(): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'qap').'.pdf';
        $d = new \Dompdf\Dompdf;
        $d->loadHtml('<p>Lesson plan</p>');
        $d->render();
        file_put_contents($p, $d->output());

        return new UploadedFile($p, 'plan.pdf', null, null, true);
    }

    // ---- Governance -------------------------------------------------------------------------------------------

    public function test_hq_assigns_developers_and_they_write_only_what_they_were_given()
    {
        $q = ['scope' => 'central', 'pair' => $this->x['pair'], 'term' => 1, 'type' => 'single', 'body' => 'Which word names a thing?', 'option' => ['table', 'run'], 'correct' => [0], 'marks' => 1, 'difficulty' => 'easy'];
        // Before the assignment this teacher writes nothing central.
        $this->on($this->x['devUser'])->post('/questions', $q)->assertForbidden();
        $this->get('/content')->assertForbidden();
        $this->get('/content/plan')->assertForbidden();
        $this->get('/content/developers')->assertForbidden();
        $this->as('hq')->get('/content/developers?q=LearnDeveloper')->assertOk()->assertSee('LearnDeveloper');
        $this->post('/content/developers', ['action' => 'assign', 'person' => $this->x['dev'], 'subject' => $this->x['english'], 'levels' => [$this->x['level']], 'starts' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->on($this->x['devUser'])->get('/content')->assertOk();
        // The planner shows the days of the scheme, each with buttons to add a video, a reading and practice.
        $day = $this->topic();
        $this->get('/content/plan?pair='.$this->x['level'].'-'.$this->x['english'].'&term=1')->assertOk()->assertSee('Plan by week and day')->assertSee('Nouns')->assertSee('/content/video/new?pair='.$this->x['level'].'-'.$this->x['english'].'&amp;term=1&amp;item='.$day, false);
        $this->get('/content/plan?pair=1-1')->assertForbidden();
        $this->post('/questions', $q)->assertSessionHasNoErrors();
        $row = DB::table('questions')->where(['scope' => 'central', 'author' => $this->x['devUser']->id])->first();
        $this->assertSame('draft', $row->state);
        $this->get("/content/question/$row->id")->assertOk();
        // Another subject, and another class, are refused.
        $this->post('/questions', ['pair' => $this->x['level'].'-'.$this->x['mathematics']] + $q)->assertForbidden();
        $other = DB::table('catalog')->where('type', 'level')->where('id', '!=', $this->x['level'])->value('id');
        $this->post('/questions', ['pair' => "$other-{$this->x['english']}"] + $q)->assertForbidden();
        // A class teacher without an assignment, and a developer whose time is over.
        $this->as('teacher')->post('/questions', $q)->assertForbidden();
        $this->get('/content/lesson/new')->assertForbidden();
        $this->post("/questions/$row->id/edit", $q)->assertForbidden();
        DB::table('subject_developers')->where('person_id', $this->x['dev'])->update(['starts' => today()->subDays(9)->toDateString(), 'ends' => today()->subDay()->toDateString()]);
        $this->on($this->x['devUser'])->post('/questions', ['body' => 'Another question'] + $q)->assertForbidden();
    }

    public function test_another_officer_publishes_and_never_while_impersonating()
    {
        $this->assign();
        $id = $this->question([], ['scope' => 'central', 'unit_id' => Content::hq(), 'state' => 'draft', 'author' => $this->x['devUser']->id]);
        $url = "/content/question/$id";
        $this->on($this->x['devUser'])->post($url, ['action' => 'submit'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'publish'])->assertForbidden();
        // Even with the right to review, the writer cannot publish.
        DB::table('assignments')->insert(['user_id' => $this->x['devUser']->id, 'role_id' => $this->id('subeb-administrator', 'roles'), 'unit_id' => Content::hq(), 'created_at' => now(), 'updated_at' => now()]);
        $this->on($this->x['devUser'])->post($url, ['action' => 'publish'])->assertForbidden();
        $this->assertSame('submitted', DB::table('questions')->where('id', $id)->value('state'));
        // Returned with a comment, changed, sent again.
        $this->as('hq')->post($url, ['action' => 'return'])->assertSessionHasErrors();
        $this->post($url, ['action' => 'return', 'comment' => 'Give one more option.'])->assertSessionHasNoErrors();
        $this->assertSame('returned', DB::table('questions')->where('id', $id)->value('state'));
        $this->on($this->x['devUser'])->post($url, ['action' => 'submit'])->assertSessionHasNoErrors();
        // Acting as another user never publishes.
        $role = DB::table('roles')->insertGetId(['code' => 'qa-reviewer', 'name' => 'QA reviewer', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => $role, 'permission_id' => $this->id('content.review', 'permissions')]);
        $reviewer = $this->login($this->staff(Content::hq(), 'LearnReviewer'), 'qa-reviewer', Content::hq());
        $this->as('platform')->post('/impersonation', ['target' => $reviewer->id, 'mode' => 'act'])->assertRedirect();
        $this->post($url, ['action' => 'publish']);
        $this->assertSame('submitted', DB::table('questions')->where('id', $id)->value('state'));
        $this->assertTrue(DB::table('audit_events')->where('action', 'impersonation.blocked')->where('details', 'like', '%content.publish%')->exists());
        $this->as('hq')->post($url, ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame('published', DB::table('questions')->where('id', $id)->value('state'));
        // A new version leaves the published one in use until it is published too.
        $this->on($this->x['devUser'])->post($url, ['action' => 'revise'])->assertRedirect();
        $new = DB::table('questions')->where(['root_id' => $id, 'version' => 2])->first();
        $this->assertSame(['draft', 'published'], [$new->state, DB::table('questions')->where('id', $id)->value('state')]);
        Content::move('question', $new->id, 'submit');
        $this->as('hq')->post("/content/question/$new->id", ['action' => 'publish'])->assertSessionHasNoErrors();
        $this->assertSame('superseded', DB::table('questions')->where('id', $id)->value('state'));
    }

    // ---- Import -----------------------------------------------------------------------------------------------

    public function test_text_and_word_files_are_read_shown_and_saved_only_on_confirm()
    {
        $this->assign();
        $this->topic(1, 1, 'Place value');
        $to = ['scope' => 'central', 'pair' => $this->x['pair'], 'term' => 1, 'way' => 'file'];
        $text = $this->on($this->x['devUser'])->get('/questions/sample.txt')->assertOk()->getContent();
        $this->post('/questions/import', $to + ['way' => 'paste', 'text' => $text])->assertSessionHasNoErrors();
        $i = DB::table('question_imports')->orderByDesc('id')->first();
        $this->assertSame([5, 0, 'preview'], [(int) $i->found, (int) $i->bad, $i->state]);
        $this->get("/questions/import/$i->id")->assertOk()->assertSee('\frac{2}{4}', false);
        $this->assertSame(0, DB::table('questions')->where('import_id', $i->id)->count());
        $this->post("/questions/import/$i->id", ['action' => 'save', 'take' => [0, 1, 2, 3, 4]])->assertSessionHasNoErrors();
        $rows = DB::table('questions')->where('import_id', $i->id)->orderBy('id')->get();
        $this->assertSame(['single', 'multiple', 'boolean', 'short', 'numeric'], $rows->pluck('type')->all());
        $this->assertSame([[1], [0, 2], [0], ['denominator', 'the denominator']], $rows->take(4)->map(fn ($q) => json_decode($q->answers, true))->all());
        $this->assertEquals(['value' => 3.13, 'tolerance' => 0.01], json_decode($rows[4]->answers, true));
        $this->assertStringContainsString('\frac{1}{2}', $rows[1]->body);
        $this->assertSame(['draft'], $rows->pluck('state')->unique()->all());
        $this->assertNotNull($rows[0]->item_id);
        // A second save of the same import is refused, and the same questions are found to be there already.
        $this->post("/questions/import/$i->id", ['action' => 'save', 'take' => [0]])->assertSessionHasErrors();

        $this->post('/questions/import', $to + ['file' => $this->word(QuestionImport::sampleWord("1. Only one here.\nTYPE: true/false\nANSWER: FALSE"))])->assertSessionHasNoErrors();
        $w = DB::table('question_imports')->orderByDesc('id')->first();
        $this->assertSame([2, 0], [(int) $w->found, (int) $w->bad]);
        $this->post("/questions/import/$w->id", ['action' => 'save', 'take' => [0, 1]])->assertSessionHasNoErrors();
        $rows = DB::table('questions')->where('import_id', $w->id)->orderBy('id')->get();
        $this->assertNull($rows[0]->image);
        $this->assertNotNull($rows[1]->image);
        $this->assertSame('A bar cut into four equal parts, three of them shaded', DB::table('private_files')->where('id', $rows[1]->image)->value('alt'));
        $this->assertStringContainsString('\frac{3}{4}', $rows[1]->options);
        $this->assertSame([1], json_decode($rows[1]->answers, true));
    }

    public function test_broken_questions_are_shown_and_never_saved()
    {
        $this->assign();
        $text = "1. Good one?\nA) yes\nB) no\nANSWER: A\n\n2. No answer here?\nA) yes\nB) no\n\n3. Answer not in the list?\nA) yes\nB) no\nANSWER: D\n\n4. Bad maths \$\\frac{1\$?\nA) yes\nB) no\nANSWER: A";
        $this->on($this->x['devUser'])->post('/questions/import', ['scope' => 'central', 'pair' => $this->x['pair'], 'term' => 1, 'way' => 'paste', 'text' => $text])->assertSessionHasNoErrors();
        $i = DB::table('question_imports')->orderByDesc('id')->first();
        $this->assertSame([4, 3], [(int) $i->found, (int) $i->bad]);
        $this->get("/questions/import/$i->id")->assertOk()->assertSee('Correct the text');
        $this->post("/questions/import/$i->id", ['action' => 'save', 'take' => [0, 1]])->assertSessionHasErrors();
        $this->assertSame(0, DB::table('questions')->where('import_id', $i->id)->count());
        // Corrected in place, it can be saved.
        $this->post("/questions/import/$i->id", ['action' => 'change', 'n' => 1, 'source' => "No answer here?\nA) yes\nB) no\nANSWER: B"])->assertSessionHasNoErrors();
        $this->post("/questions/import/$i->id", ['action' => 'save', 'take' => [0, 1]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('questions')->where('import_id', $i->id)->count());
    }

    // ---- Who sees a test --------------------------------------------------------------------------------------

    public function test_a_learner_never_reaches_another_class_subject_or_choice()
    {
        $q = $this->question();
        $mine = $this->practice([$q]);
        $maths = $this->practice([$q], ['subject' => $this->x['mathematics'], 'title' => 'Not offered']);
        $hausa = $this->practice([$q], ['subject' => $this->x['hausa'], 'title' => 'Hausa practice']);
        $igbo = $this->practice([$q], ['subject' => $this->x['igbo'], 'title' => 'Igbo practice']);
        $level = DB::table('catalog')->where('type', 'level')->where('id', '!=', $this->x['level'])->value('id');
        $above = $this->practice([$q], ['level' => $level, 'title' => 'Another level']);
        $draft = $this->practice([$q], ['state' => 'submitted', 'title' => 'Not published']);
        $arm = DB::table('class_groups')->insertGetId(['unit_id' => $this->x['school'], 'session' => $this->x['session'], 'level' => $this->x['level'], 'name' => 'Other arm']);
        $arms = $this->practice([$q], ['scope' => 'school', 'kind' => 'assessed', 'mode' => 'exam', 'unit_id' => $this->x['school'], 'title' => 'Other arm test', 'opens_at' => now()->subHour(), 'closes_at' => now()->addHour(), 'attempts' => 1]);
        DB::table('cbt_targets')->insert(['test_id' => $arms, 'class_id' => $arm]);
        $this->on($this->x['ada'])->get('/learn/practice')->assertOk()->assertSee('QA practice')->assertSee('Hausa practice')->assertDontSee('Igbo practice')->assertDontSee('Not offered')->assertDontSee('Another level')->assertDontSee('Not published');
        $this->get('/cbt')->assertOk()->assertDontSee('Other arm test');
        foreach ([$maths, $igbo, $above, $draft, $arms] as $id) {
            $this->post("/learn/test/$id/start")->assertNotFound();
        }
        foreach ([$mine, $hausa] as $id) {
            $this->post("/learn/test/$id/start")->assertRedirect();
        }
        // Bola chose Igbo, and cannot open an attempt of Ada.
        $attempt = DB::table('cbt_attempts')->where('test_id', $mine)->value('id');
        $this->on($this->x['bola'])->post("/learn/test/$hausa/start")->assertNotFound();
        $this->get("/learn/attempt/$attempt")->assertNotFound();
        $this->reply($attempt, 1, [1])->assertNotFound();
        $this->get("/learn/attempt/$attempt/result")->assertNotFound();
        // A practice of a term that has not begun, and a test that has not opened.
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'planned']);
        $this->get('/learn/practice')->assertDontSee('QA practice');
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'open']);
        $later = $this->assessed([$q], ['title' => 'Later test', 'opens_at' => now()->addMinutes(30)->toDateTimeString()]);
        $this->on($this->x['ada'])->post("/learn/test/$later/start")->assertSessionHasErrors();
        $this->assertSame(0, DB::table('cbt_attempts')->where('test_id', $later)->count());
    }

    public function test_a_teacher_makes_tests_only_for_own_class_and_subject()
    {
        $this->as('teacher')->post('/cbt/tests', $this->settings(['pair' => $this->x['level'].'-'.$this->x['hausa']]))->assertForbidden();
        $this->post('/cbt/tests', $this->settings(['scope' => 'central']))->assertForbidden();
        $this->post('/cbt/tests', $this->settings(['component' => 'nothing']))->assertSessionHasErrors();
        $id = $this->assessed([$this->question()]);
        $this->get("/cbt/tests/$id")->assertOk()->assertSee('QA test');
        $this->as('other')->get("/cbt/tests/$id")->assertForbidden();
        $this->get("/cbt/tests/$id/results")->assertForbidden();
        // Once open, its questions stay as they were.
        $this->as('teacher')->post("/cbt/tests/$id/questions", ['questions' => [$this->question()], 'pick' => 'fixed'])->assertSessionHasErrors();
        DB::table('questions')->update(['body' => 'Changed later']);
        $this->assertStringContainsString('Pick the noun', DB::table('cbt_tests')->where('id', $id)->value('questions'));
    }

    // ---- The engine -------------------------------------------------------------------------------------------

    public function test_no_answer_leaves_the_server_before_the_test_is_handed_in()
    {
        $ids = [$this->question(), $this->question(['type' => 'short', 'body' => 'Name the capital', 'accepted' => ['SECRET-TOWN']]), $this->question(['type' => 'numeric', 'body' => 'Give the number', 'value' => '918273', 'tolerance' => '1'])];
        foreach ([$this->practice($ids), $this->assessed($ids)] as $test) {
            $a = $this->begin($this->x['ada'], $test);
            $page = $this->get("/learn/attempt/$a")->assertOk()->assertSee('Pick the noun')->getContent();
            $home = $this->get('/learn')->getContent().$this->get('/learn/practice')->getContent().$this->get('/cbt')->getContent();
            $json = $this->reply($a, 1, [0])->assertOk()->getContent().$this->reply($a, 2, 'Keffi')->getContent().$this->postJson("/learn/attempt/$a/left", ['event' => 'blur'])->getContent();
            foreach (['SECRET-WHY', 'SECRET-TOWN', '918273', '"answers"', 'explanation', 'is-right', 'correct"'] as $secret) {
                $this->assertStringNotContainsString($secret, $page.$home.$json, $secret);
            }
            $this->assertEqualsCanonicalizing(['saved', 'left'], array_keys($this->reply($a, 1, [0])->json()));
            $this->get("/learn/attempt/$a/result")->assertRedirect("/learn/attempt/$a");
            $this->post("/learn/attempt/$a/submit")->assertRedirect("/learn/attempt/$a/result");
            $result = $this->get("/learn/attempt/$a/result")->assertOk();
            // Practice explains everything at the end. An assessed test never shows answers, as others may still be writing.
            $test === (int) DB::table('cbt_tests')->where('kind', 'practice')->max('id') ? $result->assertSee('SECRET-WHY')->assertSee('SECRET-TOWN') : $result->assertDontSee('SECRET-WHY')->assertDontSee('SECRET-TOWN');
        }
    }

    public function test_every_type_is_marked_correctly()
    {
        $ids = [
            $this->question(['marks' => 2]),
            $this->question(['type' => 'multiple', 'body' => 'Pick two', 'options' => [['text' => 'a', 'correct' => true], ['text' => 'b', 'correct' => false], ['text' => 'c', 'correct' => true]], 'marks' => 1.5]),
            $this->question(['type' => 'boolean', 'body' => 'A noun names', 'truth' => '1']),
            $this->question(['type' => 'short', 'body' => 'Capital of Nasarawa', 'accepted' => ['Lafia', 'Lafia town']]),
            $this->question(['type' => 'numeric', 'body' => 'About three', 'value' => '3.13', 'tolerance' => '0.01']),
        ];
        $right = fn (int $id, $answer) => Questions::mark(Questions::copy(DB::table('questions')->find($id)), $answer);
        $this->assertSame([true, false, false], [$right($ids[0], [1]), $right($ids[0], [0]), $right($ids[0], null)]);
        // Several answers: all of them and nothing else.
        $this->assertSame([true, false, false], [$right($ids[1], [0, 2]), $right($ids[1], [0]), $right($ids[1], [0, 1, 2])]);
        $this->assertSame([true, true, false], [$right($ids[3], ' lafia '), $right($ids[3], 'LAFIA TOWN'), $right($ids[3], 'Keffi')]);
        $this->assertSame([true, true, false, false], [$right($ids[4], '3.12'), $right($ids[4], '3.14'), $right($ids[4], '3.15'), $right($ids[4], 'three')]);
        $test = $this->practice($ids);
        $a = $this->begin($this->x['ada'], $test);
        foreach ([1 => [1], 2 => [0, 2], 3 => [0], 4 => 'lafia', 5 => '3.2'] as $n => $answer) {
            $this->reply($a, $n, $answer)->assertOk();
        }
        $this->post("/learn/attempt/$a/submit");
        $row = DB::table('cbt_attempts')->find($a);
        $this->assertEquals([5.5, 6.5], [(float) $row->score, (float) $row->maximum]);
        // Practice never touches a result sheet.
        $this->assertSame(0, DB::table('scores')->count());
        $this->assertSame(0, DB::table('cbt_transfers')->count());
        $this->as('teacher')->get("/cbt/tests/$test/transfer/{$this->x['class']}")->assertSessionHasErrors();
    }

    public function test_one_open_attempt_resume_and_the_server_clock()
    {
        $test = $this->assessed([$this->question(), $this->question()], ['attempts' => 2]);
        $a = $this->begin($this->x['ada'], $test);
        $this->reply($a, 1, [1])->assertOk();
        $this->postJson("/learn/attempt/$a/answer", ['n' => 2, 'flagged' => true])->assertOk();
        // Starting again continues the same attempt with its answers.
        $this->post("/learn/test/$test/start")->assertRedirect("/learn/attempt/$a");
        $this->assertSame(1, DB::table('cbt_attempts')->where('test_id', $test)->count());
        $this->assertMatchesRegularExpression('/value="1"\s+checked/', $this->get("/learn/attempt/$a")->getContent());
        $this->assertSame(1, (int) DB::table('cbt_answers')->where(['attempt_id' => $a, 'position' => 2])->value('flagged'));
        // The time is over: the server hands in what was saved and takes nothing more.
        $this->travel(21)->minutes();
        $this->reply($a, 2, [1])->assertStatus(409);
        $row = DB::table('cbt_attempts')->find($a);
        $this->assertSame([1, 1.0, 1200], [(int) $row->automatic, (float) $row->score, (int) $row->seconds]);
        $b = $this->begin($this->x['ada'], $test);
        $this->assertNotSame($a, $b);
        $this->post("/learn/attempt/$b/submit", ['answer' => [1 => [1], 2 => [1]]]);
        $this->assertEquals(2, DB::table('cbt_attempts')->where('id', $b)->value('score'));
        $this->post("/learn/test/$test/start")->assertSessionHasErrors();
        // Extra time moves the end for one learner only.
        $this->as('teacher')->post("/cbt/tests/$test/extra", ['class' => $this->x['class'], 'person' => $this->x['people'][1], 'minutes' => 10, 'reason' => 'Poor sight'])->assertSessionHasNoErrors();
        $c = $this->begin($this->x['bola'], $test);
        $this->assertEqualsWithDelta(30 * 60, now()->diffInSeconds(DB::table('cbt_attempts')->where('id', $c)->value('deadline')), 5);
        $this->postJson("/learn/attempt/$c/left", ['event' => 'hidden'])->assertOk();
        $this->assertSame(1, (int) DB::table('cbt_attempts')->where('id', $c)->value('left_page'));
    }

    public function test_random_draw_gives_each_learner_the_asked_number()
    {
        $test = $this->practice([$this->question(), $this->question(), $this->question(), $this->question()], ['pick' => 'random', 'draw' => 2, 'shuffle_options' => 1]);
        $a = $this->begin($this->x['ada'], $test);
        $this->assertSame(2, DB::table('cbt_answers')->where('attempt_id', $a)->distinct()->count('question_id'));
        $this->assertEquals(2, DB::table('cbt_attempts')->where('id', $a)->value('maximum'));
    }

    public function test_practice_for_a_device_has_no_answers_and_is_marked_when_it_is_sent()
    {
        $ids = [$this->question(), $this->question(['type' => 'short', 'body' => 'Name the capital', 'accepted' => ['SECRET-TOWN']]), $this->question(['type' => 'numeric', 'body' => 'Give the number', 'value' => '918273', 'tolerance' => '1'])];
        $test = $this->practice($ids, ['attempts' => 2]);
        $exam = $this->assessed($ids);
        $res = $this->on($this->x['ada'])->getJson('/offline/pack')->assertOk();
        foreach (['SECRET-WHY', 'SECRET-TOWN', '918273', '"answers"', 'explanation', 'correct', 'tolerance', 'accepted'] as $secret) {
            $this->assertStringNotContainsString($secret, $res->getContent(), $secret);
        }
        $this->assertSame([$test], array_column($res->json('practice'), 'id'));
        $p = $res->json('practice.0');
        $this->assertSame([2, 3], [$p['left'], count($p['questions'])]);
        foreach ($res->json('pages') as $page) {
            $this->assertStringNotContainsString('/cbt/', $page);
            $html = $this->withHeader('X-Offline-Save', '1')->get($page)->assertOk()->getContent();
            $this->assertStringNotContainsString('SECRET', $html);
        }
        $this->flushHeaders();
        $work = fn (array $more = []) => $more + ['v' => $p['v'], 'started' => now()->subMinutes(30)->toIso8601String(), 'ended' => now()->subMinutes(20)->toIso8601String(), 'questions' => [['i' => 1, 'options' => [], 'answer' => 'secret-town'], ['i' => 0, 'options' => [2, 1, 0], 'answer' => [1]], ['i' => 2, 'options' => [], 'answer' => '5']]];
        // Never for an assessed test, another version, or questions left out.
        $this->postJson("/learn/offline/$exam", $work())->assertForbidden();
        $this->postJson("/learn/offline/$test", $work(['v' => str_repeat('a', 32)]))->assertStatus(422);
        $this->postJson("/learn/offline/$test", $work(['questions' => [['i' => 0, 'options' => [0, 1, 2], 'answer' => [1]]]]))->assertStatus(422);
        $this->assertSame(0, DB::table('cbt_attempts')->count());
        $head = ['X-Offline-Key' => (string) \Illuminate\Support\Str::uuid(), 'X-Offline-User' => (string) $this->x['ada']->id];
        $this->postJson("/learn/offline/$test", $work(), $head)->assertOk()->assertJson(['ok' => true, 'message' => 'You scored 2 of 3.']);
        $this->postJson("/learn/offline/$test", $work(), $head)->assertOk()->assertJson(['again' => true]);
        $a = DB::table('cbt_attempts')->sole();
        $this->assertSame([1, 2.0, 600], [(int) $a->offline, (float) $a->score, (int) $a->seconds]);
        $this->get("/learn/attempt/$a->id/result")->assertOk()->assertSee('SECRET-WHY');
        $this->assertSame(0, DB::table('scores')->count());
        // The number of attempts counts here too, and another class has no access.
        $this->post("/learn/offline/$test", $work())->assertSessionHasNoErrors();
        $this->post("/learn/offline/$test", $work())->assertSessionHasErrors();
        $this->assertSame(2, DB::table('cbt_attempts')->count());
    }

    // ---- Into the result sheet --------------------------------------------------------------------------------

    public function test_scores_are_scaled_and_transferred_once()
    {
        $this->assertSame([13.3, 13.0, 20.0, 0.1], [Cbt::scaled(2 / 3, 20, 1), Cbt::scaled(2 / 3, 20, 0), Cbt::scaled(1, 20, 1), Cbt::scaled(0.0025, 20, 1)]);
        $test = $this->assessed([$this->question(), $this->question(), $this->question()], ['show_score' => 'release']);
        $a = $this->begin($this->x['ada'], $test);
        $this->post("/learn/attempt/$a/submit", ['answer' => [1 => [1], 2 => [1], 3 => [0]]]);
        $this->get("/learn/attempt/$a/result")->assertOk()->assertDontSee('66.7%');
        $b = $this->begin($this->x['bola'], $test);
        $this->post("/learn/attempt/$b/submit", ['answer' => [1 => [0]]]);
        $url = "/cbt/tests/$test/transfer/{$this->x['class']}";
        $this->as('teacher')->post($url)->assertSessionHasErrors();
        $this->post("/cbt/tests/$test", ['action' => 'release'])->assertSessionHasNoErrors();
        $this->on($this->x['ada'])->get("/learn/attempt/$a/result")->assertSee('66.7%');
        $this->travel(2)->hours();
        $this->as('teacher')->get($url)->assertOk()->assertSee('13.3');
        $this->post($url)->assertSessionHasNoErrors();
        $sheet = DB::table('result_sheets')->where(['class_id' => $this->x['class'], 'term_id' => $this->x['term']])->first();
        $scores = DB::table('scores')->where(['sheet_id' => $sheet->id, 'component' => 'ca1'])->get()->keyBy('person_id');
        $this->assertEquals([13.3, 0.0], [(float) $scores[$this->x['people'][0]]->score, (float) $scores[$this->x['people'][1]]->score]);
        $this->assertSame('cbt', $scores[$this->x['people'][0]]->source);
        // Chidi did not take it: missing, not zero.
        $this->assertFalse(isset($scores[$this->x['people'][2]]));
        $this->post($url)->assertSessionHasErrors();
        $this->assertSame(1, DB::table('cbt_transfers')->where('test_id', $test)->count());
    }

    public function test_a_mark_already_there_needs_a_choice_and_a_reason()
    {
        $ids = [$this->question(), $this->question()];
        foreach (['keep' => 7.0, 'replace' => 10.0] as $choice => $expected) {
            $test = $this->assessed($ids, ['title' => "QA $choice", 'component' => $choice === 'keep' ? 'ca1' : 'exam']);
            $column = $choice === 'keep' ? 'ca1' : 'exam';
            $a = $this->begin($this->x['ada'], $test);
            $this->post("/learn/attempt/$a/submit", ['answer' => [1 => [1], 2 => [0]]]);
            $list = ['class' => $this->x['class'], 'term' => $this->x['term'], 'subject' => $this->x['english']];
            $this->as('teacher')->postJson('/marks/cells', $list + ['cells' => [['person' => $this->x['people'][0], 'component' => $column, 'value' => '7']]]);
            app(Results::class)->sheet($this->x['class'], $this->x['term'], true);
            $sheet = DB::table('result_sheets')->where(['class_id' => $this->x['class'], 'term_id' => $this->x['term']])->value('id');
            DB::table('scores')->updateOrInsert(['sheet_id' => $sheet, 'person_id' => $this->x['people'][0], 'subject' => $this->x['english'], 'component' => $column], ['score' => 7, 'source' => 'manual', 'entered_by' => $this->user('teacher')->id, 'updated_at' => now()]);
            $this->post("/cbt/tests/$test", ['action' => 'close'])->assertSessionHasNoErrors();
            $url = "/cbt/tests/$test/transfer/{$this->x['class']}";
            $this->post($url)->assertSessionHasErrors();
            $this->post($url, ['conflict' => $choice])->assertSessionHasErrors();
            $this->assertSame(0, DB::table('cbt_transfers')->where('test_id', $test)->count());
            $this->post($url, ['conflict' => $choice, 'reason' => 'Agreed with the head teacher'])->assertSessionHasNoErrors();
            $score = (float) DB::table('scores')->where(['sheet_id' => $sheet, 'person_id' => $this->x['people'][0], 'component' => $column])->value('score');
            $this->assertSame($choice === 'keep' ? 7.0 : 40.0, $score);
            $x = DB::table('cbt_transfers')->where('test_id', $test)->first();
            $this->assertSame($choice === 'keep' ? [1, 0] : [0, 1], [(int) $x->kept, (int) $x->replaced]);
        }
    }

    public function test_transfer_stops_for_an_approved_sheet_and_a_closed_term()
    {
        $test = $this->assessed([$this->question()]);
        $a = $this->begin($this->x['ada'], $test);
        $this->post("/learn/attempt/$a/submit", ['answer' => [1 => [1]]]);
        $this->as('teacher')->post("/cbt/tests/$test", ['action' => 'close']);
        $sheet = app(Results::class)->sheet($this->x['class'], $this->x['term'], true);
        $url = "/cbt/tests/$test/transfer/{$this->x['class']}";
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'approved']);
        $this->post($url)->assertSessionHasErrors();
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'draft']);
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'closed']);
        $this->post($url)->assertSessionHasErrors('calendar');
        $this->assertSame(0, DB::table('scores')->count());
        $this->on($this->x['ada'])->post("/learn/test/$test/start")->assertSessionHasErrors();
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'open']);
        $this->as('teacher')->post($url)->assertSessionHasNoErrors();
        $this->assertEquals(20, DB::table('scores')->value('score'));
    }

    public function test_a_central_test_reaches_only_the_chosen_areas()
    {
        $q = [$this->question([], ['scope' => 'central', 'unit_id' => Content::hq()])];
        $open = ['kind' => 'assessed', 'mode' => 'exam', 'component' => 'ca1', 'attempts' => 1, 'opens_at' => now()->subHour(), 'closes_at' => now()->addHour()];
        $ours = $this->practice($q, $open + ['title' => 'Area A test']);
        $theirs = $this->practice($q, $open + ['title' => 'Area B test']);
        $all = $this->practice($q, $open + ['title' => 'State test']);
        DB::table('cbt_targets')->insert([['test_id' => $ours, 'unit_id' => $this->id('DEV-A')], ['test_id' => $theirs, 'unit_id' => $this->id('DEV-B')]]);
        $this->on($this->x['ada'])->get('/cbt')->assertOk()->assertSee('Area A test')->assertSee('State test')->assertDontSee('Area B test');
        $this->post("/learn/test/$theirs/start")->assertNotFound();
        $this->post("/learn/test/$ours/start")->assertRedirect();
        $this->as('teacher')->get("/cbt/tests/$ours/results")->assertOk()->assertSee('LearnAda');
        $this->get("/cbt/tests/$theirs/results")->assertForbidden();
        $this->assertContains((int) $all, Cbt::visible((object) ['class' => DB::table('class_groups')->find($this->x['class']), 'subjects' => [$this->x['english']]])->pluck('t.id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_a_practice_test_is_copied_to_the_next_session()
    {
        $this->assign();
        $q = $this->question([], ['scope' => 'central', 'unit_id' => Content::hq()]);
        $test = $this->practice([$q]);
        DB::table('catalog')->where('type', 'session')->where('id', '!=', $this->x['session'])->update(['active' => 0]);
        $next = DB::table('catalog')->insertGetId(['type' => 'session', 'code' => 'session-qa-next', 'name' => 'QA next', 'position' => 1, 'active' => 1, 'starts' => (today()->year + 1).'-09-01', 'ends' => (today()->year + 2).'-07-31', 'status' => 'planned']);
        DB::table('catalog')->insert(['type' => 'term', 'code' => 'term-qa-next', 'name' => 'First Term', 'position' => 1, 'active' => 1, 'parent_id' => $next, 'starts' => (today()->year + 1).'-09-01', 'ends' => (today()->year + 1).'-12-15', 'status' => 'planned']);
        $this->on($this->x['devUser'])->post("/cbt/tests/$test", ['action' => 'clone'])->assertSessionHasNoErrors();
        $new = DB::table('cbt_tests')->where('cloned_from', $test)->first();
        $this->assertSame([$next, 'submitted', [$q]], [(int) $new->session, $new->state, Cbt::chosen($new)]);
        $this->post("/cbt/tests/$test", ['action' => 'clone'])->assertSessionHasErrors();
        $this->on($this->x['ada'])->post("/learn/test/$new->id/start")->assertNotFound();
    }

    // ---- Streak -----------------------------------------------------------------------------------------------

    public function test_streak_counts_days_in_lagos_and_breaks_on_a_gap()
    {
        $p = $this->x['people'][0];
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:00', 'UTC'));
        foreach (['2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13', '2026-12-17', '2026-12-18', '2026-12-19'] as $i => $day) {
            Progress::log($p, ['lesson', 'video', 'practice'][$i % 3], 900 + $i, null, \Carbon\Carbon::parse("$day 12:00", 'UTC'));
        }
        $s = Progress::streak($p);
        $this->assertSame([3, 4, false, [3], 7], [$s['current'], $s['longest'], $s['today'], $s['badges'], $s['next']]);
        // Half past eleven at night UTC on the 19th is already the 20th in Lagos.
        Progress::log($p, 'lesson', 950, null, \Carbon\Carbon::parse('2026-12-19 23:30', 'UTC'));
        $s = Progress::streak($p);
        $this->assertSame([4, true], [$s['current'], $s['today']]);
        // The same thing twice in a day is one activity; a missed day ends the run.
        Progress::log($p, 'lesson', 950, null);
        $this->assertSame(8, DB::table('learning_activity')->where('person_id', $p)->count());
        $this->travelTo(\Carbon\Carbon::parse('2026-12-22 10:00', 'UTC'));
        $this->assertSame([0, 4], [Progress::streak($p)['current'], Progress::streak($p)['longest']]);
        $this->assertCount(12, Progress::heatmap($p));
    }

    // ---- Lessons and videos -----------------------------------------------------------------------------------

    private function lesson(int $item, array $more = []): int
    {
        $i = DB::table('scheme_items')->find($item);
        $id = DB::table('learning_items')->insertGetId($more + ['kind' => 'lesson', 'title' => "Lesson on $i->topic", 'objectives' => 'Name things', 'body' => '<p>A <strong>noun</strong> is a name. \(x^2\)</p>', 'curriculum' => $i->curriculum, 'level' => $i->level, 'subject' => $i->subject, 'term' => $i->term, 'week' => $i->week, 'day' => $i->day, 'topic' => $i->topic, 'item_id' => $i->id,
            'minutes' => 5, 'state' => 'published', 'author' => $this->x['devUser']->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('learning_items')->where('id', $id)->update(['root_id' => $id]);

        return $id;
    }

    public function test_a_lesson_is_written_cleaned_published_and_finished()
    {
        $this->assign();
        $item = $this->topic();
        $form = ['pair' => $this->x['pair'], 'term' => 1, 'item_id' => $item, 'title' => 'Naming words', 'objectives' => "Say what a noun is\nGive examples", 'body' => '<h2>Nouns</h2><p onclick="x()">A noun names. \(\frac{1}{2}\)</p><script>alert(1)</script><img src="https://elsewhere.example/a.png" alt="x">'];
        $this->on($this->x['devUser'])->get('/content/lesson/new')->assertOk();
        $this->post('/content/lesson/new', $form)->assertSessionHasNoErrors();
        $x = DB::table('learning_items')->where('title', 'Naming words')->first();
        foreach (['<script', 'onclick', 'elsewhere'] as $bad) {
            $this->assertStringNotContainsString($bad, $x->body);
        }
        $this->assertStringContainsString('\frac{1}{2}', $x->body);
        $this->on($this->x['ada'])->get("/learn/lesson/$x->root_id")->assertNotFound();
        $this->on($this->x['devUser'])->post("/content/lesson/$x->id", ['action' => 'submit'])->assertSessionHasNoErrors();
        $this->as('hq')->get("/content/lesson/$x->id")->assertOk();
        $this->post("/content/lesson/$x->id", ['action' => 'publish'])->assertSessionHasNoErrors();
        // My courses: one card for the subject and term; the course page lists the week and plays the item.
        $this->on($this->x['ada'])->get('/learn/lessons')->assertOk()->assertSee('My courses')->assertSee('Naming words');
        $this->get("/learn/course/$x->subject/1")->assertOk()->assertSee('Course content')->assertSee('Week 1')->assertSee('Naming words')->assertSee('Nouns');
        $this->get("/learn/course/$x->subject/1?item=lesson-$x->root_id")->assertOk()->assertSee('I have finished this lesson');
        $this->get("/learn/course/$x->subject/2")->assertNotFound();
        $this->get('/learn/lessons?subject='.$x->subject)->assertOk()->assertSee('Nouns');
        $this->get("/learn/lesson/$x->root_id")->assertOk()->assertSee('Naming words');
        $this->post("/learn/lesson/$x->root_id", ['action' => 'bookmark'])->assertSessionHasNoErrors();
        $this->post("/learn/lesson/$x->root_id", ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->post("/learn/lesson/$x->root_id", ['action' => 'complete']);
        $this->assertSame(1, DB::table('learning_activity')->where(['person_id' => $this->x['people'][0], 'kind' => 'lesson'])->count());
        $this->assertTrue(Progress::streak($this->x['people'][0])['today']);
        $this->get('/learn/lessons?saved=1')->assertOk()->assertSee('Nouns');
        $this->get('/learn/progress')->assertOk();
        // A lesson of a subject this learner did not choose.
        $igbo = $this->lesson($this->topic(1, 2, 'Igbo greetings', 'igbo'));
        $this->get("/learn/lesson/$igbo")->assertNotFound();
        $this->get('/learn/course/'.DB::table('learning_items')->where('root_id', $igbo)->value('subject').'/1')->assertNotFound();
        $this->on($this->x['bola'])->get("/learn/lesson/$igbo")->assertOk();
    }

    public function test_a_teacher_adds_teaches_and_keeps_evidence_without_changing_the_lesson()
    {
        $item = $this->topic();
        $id = $this->lesson($item);
        $before = DB::table('learning_items')->find($id);
        $url = "/teach/{$this->x['class']}/$item";
        $this->as('teacher')->get('/teach')->assertOk()->assertSee('Nouns')->assertSee('My teaching plan')->assertSee('+ Note or PDF')->assertSee('kind=practice', false);
        $this->get($url)->assertOk()->assertSee('Lesson on Nouns');
        $this->post($url, ['action' => 'supplement', 'body' => 'Names of our market days'])->assertSessionHasErrors();
        $this->post($url, ['action' => 'supplement', 'body' => 'Names of our market days', 'reason' => 'Local examples help'])->assertSessionHasNoErrors();
        $this->assertEquals($before, DB::table('learning_items')->find($id));
        $this->on($this->x['ada'])->get("/learn/lesson/$id")->assertSee('Names of our market days')->assertDontSee('Local examples help');
        // The lesson links to the teacher's note, which has a page and a tab of its own, in the order of the weeks.
        $note = DB::table('item_supplements')->where(['root_id' => $id, 'class_id' => $this->x['class']])->value('id');
        $this->get("/learn/course/$before->subject/1?item=lesson-$id")->assertOk()->assertSee('Your teacher wrote notes on this lesson')->assertSee("item=note-$note", false)->assertDontSee('Local examples help');
        $this->get("/learn/course/$before->subject/1?item=note-$note")->assertOk()->assertSee('From your teacher')->assertSee('Names of our market days')->assertSee('My teacher')->assertDontSee('Local examples help');
        $this->get("/learn/course/$before->subject/1?item=note-999999")->assertNotFound();
        $day = today()->subDays(3)->toDateString();
        $this->as('teacher')->post($url, ['action' => 'taught', 'day' => $day, 'period' => '2nd', 'delivery' => 'delivery_status-delivered', 'evidence' => $this->pdf()])->assertSessionHasNoErrors();
        $d = DB::table('diary_entries')->where(['class_id' => $this->x['class'], 'scheme_item_id' => $item])->first();
        $this->assertSame([$id, $day], [(int) $d->lesson_root, substr($d->day, 0, 10)]);
        $this->get("/learn/file/$d->evidence")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->on($this->x['ada'])->get("/learn/file/$d->evidence")->assertNotFound();
        $this->as('other')->get("/learn/file/$d->evidence")->assertNotFound();
        $this->get($url)->assertForbidden();
        // Not finished needs a reason.
        $this->as('teacher')->post($url, ['action' => 'taught', 'day' => $day, 'period' => '3rd', 'delivery' => 'delivery_status-partly-delivered'])->assertSessionHasErrors();
        $this->post($url, ['action' => 'note'])->assertSessionHasNoErrors();
        $note = DB::table('lesson_notes')->where('lesson_root', $id)->first();
        $this->assertStringContainsString('noun', $note->presentation);
        $this->assertStringNotContainsString('<', $note->presentation);
    }

    public function test_coverage_agrees_from_class_to_state()
    {
        DB::table('catalog')->where('id', $this->x['term'])->update(['starts' => today()->subDays(20)->toDateString()]);
        $items = [$this->topic(1, 1, 'Nouns'), $this->topic(1, 2, 'Verbs'), $this->topic(2, 1, 'Adverbs'), $this->topic(20, 5, 'Far ahead')];
        $arm = DB::table('class_groups')->insertGetId(['unit_id' => $this->x['school'], 'session' => $this->x['session'], 'level' => $this->x['level'], 'name' => 'Ops el B']);
        $done = DB::table('catalog')->where('code', 'delivery_status-delivered')->value('id');
        $part = DB::table('catalog')->where('code', 'delivery_status-partly-delivered')->value('id');
        foreach ([[$this->x['class'], 0, $done], [$this->x['class'], 1, $part], [$arm, 0, $done], [$arm, 3, $done]] as $i => [$class, $n, $how]) {
            DB::table('diary_entries')->insert(['unit_id' => $this->x['school'], 'class_id' => $class, 'subject' => $this->x['english'], 'day' => today()->subDays(5)->toDateString(), 'period' => "p$i", 'delivery' => $how, 'progress' => 'x', 'scheme_item_id' => $items[$n], 'author' => $this->user('teacher')->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->as('hq');
        $total = function (array $f) {
            $d = new \App\Reports\LearningReport('coverage');
            $r = \Illuminate\Http\Request::create('/', 'GET', ['term' => $this->x['term']] + $f);

            return array_intersect_key($d->result($r)->totals, array_flip(['planned', 'taught', 'part', 'ahead']));
        };
        // Two arms, three topics due in each.
        $want = ['planned' => 6, 'taught' => 2, 'part' => 1, 'ahead' => 1];
        $school = ['lgea' => $this->id('DEV-A'), 'school' => $this->x['school']];
        foreach ([['by' => 'lgea'], ['by' => 'school'], ['by' => 'class'], ['lgea' => $this->id('DEV-A')], $school, $school + ['by' => 'subject']] as $f) {
            $this->assertEquals($want, $total($f), json_encode($f));
        }
        $this->assertEquals(['planned' => 3, 'taught' => 1, 'part' => 1, 'ahead' => 0], $total($school + ['class' => $this->x['class']]));
        $this->get('/reports/learning/coverage?term='.$this->x['term'])->assertOk()->assertSee('33.3%');
        $this->get('/reports/learning/coverage?export=csv&term='.$this->x['term'])->assertOk();
    }

    private function storage(): void
    {
        config(['video.library' => '4242', 'video.key' => 'qa-library-key', 'video.host' => 'qa.b-cdn.example', 'video.token' => 'qa-token', 'video.webhook' => 'qa-read-only']);
    }

    private function hook(array $body, ?string $signature = null)
    {
        $raw = json_encode($body);

        return $this->call('POST', '/webhooks/video', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BUNNYSTREAM_SIGNATURE' => $signature ?? hash_hmac('sha256', $raw, 'qa-read-only'), 'HTTP_X_BUNNYSTREAM_SIGNATURE_VERSION' => 'v1', 'HTTP_X_BUNNYSTREAM_SIGNATURE_ALGORITHM' => 'hmac-sha256'], $raw);
    }

    public function test_video_pages_work_without_storage_and_the_signal_must_be_genuine()
    {
        $this->assign();
        $item = $this->topic();
        $this->on($this->x['devUser'])->get('/content/video/new')->assertOk()->assertSee('Video storage not configured');
        $this->post('/content/video/new', ['pair' => $this->x['pair'], 'term' => 1, 'item_id' => $item, 'title' => 'Nouns on film', 'body' => 'Watch', 'transcript' => 'Hello'])->assertSessionHasNoErrors();
        $v = DB::table('learning_items')->where('kind', 'video')->first();
        $this->assertSame(['awaiting', null], [$v->video_state, $v->video_id]);
        $this->get("/content/video/$v->id")->assertOk()->assertSee('Video storage not configured');
        $this->hook(['VideoLibraryId' => 4242, 'VideoGuid' => 'abc', 'Status' => 3])->assertForbidden();
        $this->storage();
        Http::fake(['video.bunnycdn.com/*' => Http::response(['guid' => '11111111-2222-4333-8444-555555555555', 'status' => 4, 'length' => 200, 'encodeProgress' => 100])]);
        $up = $this->on($this->x['devUser'])->postJson("/content/video/$v->id/upload")->assertOk();
        $this->assertStringNotContainsString('qa-library-key', $up->getContent());
        $this->assertSame('11111111-2222-4333-8444-555555555555', DB::table('learning_items')->where('id', $v->id)->value('video_id'));
        $news = ['VideoLibraryId' => 4242, 'VideoGuid' => '11111111-2222-4333-8444-555555555555', 'Status' => 3, 'EventId' => 'e1'];
        $this->hook($news, 'forged')->assertForbidden();
        $this->assertSame('awaiting', DB::table('learning_items')->where('id', $v->id)->value('video_state'));
        $this->hook($news)->assertOk();
        $this->hook($news)->assertOk();
        $this->assertSame(1, DB::table('video_events')->count());
        $this->assertSame(['ready', 200], [DB::table('learning_items')->where('id', $v->id)->value('video_state'), (int) DB::table('learning_items')->where('id', $v->id)->value('seconds')]);
        $page = $this->get("/content/video/$v->id")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/11111111-2222-4333-8444-555555555555\?token=[0-9a-f]{64}&amp;expires=\d+/', $page);
        foreach (['qa-library-key', 'qa-token', 'qa-read-only'] as $secret) {
            $this->assertStringNotContainsString($secret, $page);
        }
    }

    public function test_a_video_counts_after_enough_of_it_was_really_played()
    {
        $this->storage();
        $id = $this->lesson($this->topic(), ['kind' => 'video', 'title' => 'Film', 'video_id' => 'vid-2', 'video_state' => 'ready', 'seconds' => 100]);
        $this->on($this->x['ada'])->get("/learn/video/$id")->assertOk();
        // The whole video cannot be claimed in one moment.
        $this->assertLessThan(10, $this->postJson("/learn/video/$id/watched", ['parts' => range(0, 99)])->assertOk()->json('percent'));
        $this->travel(39)->seconds();
        $r = $this->postJson("/learn/video/$id/watched", ['parts' => range(0, 78)])->json();
        $this->assertFalse($r['done']);
        $this->assertSame(0, DB::table('learning_activity')->count());
        $this->travel(10)->seconds();
        $this->assertTrue($this->postJson("/learn/video/$id/watched", ['parts' => range(70, 90)])->json('done'));
        $this->assertSame(1, DB::table('learning_activity')->where('kind', 'video')->count());
        $this->as('hq');
        $t = (new \App\Reports\LearningReport('video'))->result(\Illuminate\Http\Request::create('/', 'GET', ['term' => $this->x['term']]))->totals;
        $this->assertEquals([3, 1, 1], [$t['could'], $t['views'], $t['finished']]);
        $this->post("/learn/video/$id", ['action' => 'complete'])->assertForbidden();
    }

    public function test_a_learner_downloads_a_video_for_a_week_and_it_is_not_counted_as_watching()
    {
        $this->storage();
        $id = $this->lesson($this->topic(), ['kind' => 'video', 'title' => 'Film', 'video_id' => 'vid-3', 'video_state' => 'ready', 'seconds' => 100]);
        Http::fake(['video.bunnycdn.com/*' => Http::response(['hasMP4Fallback' => true, 'availableResolutions' => '240p,360p,720p']),
            'qa.b-cdn.example/*' => Http::response('MP4DATA', 200, ['Content-Type' => 'video/mp4', 'Content-Length' => '7'])]);
        $this->on($this->x['ada'])->get("/learn/course/{$this->x['english']}/1?item=video-$id")->assertOk()->assertSee('Download to watch without internet')->assertSee('up to 7 days');
        DB::table('learning_progress')->delete();
        // Only the device's download asks for it; a link alone gets nothing.
        $this->get("/learn/video/$id/offline")->assertForbidden();
        $r = $this->withHeaders(['X-Offline-Save' => '1'])->get("/learn/video/$id/offline")->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->assertSame('MP4DATA', $r->streamedContent());
        $until = (int) $r->headers->get('X-Until') / 1000;
        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), $until, 60);
        Http::assertSent(fn ($q) => str_contains($q->url(), '/vid-3/play_360p.mp4') && $q->hasHeader('Referer'));
        $this->assertStringNotContainsString('qa.b-cdn.example', $r->streamedContent().(string) $r->headers->get('Location'));
        $this->assertSame(0, DB::table('learning_progress')->count());
        // A subject the learner does not take, and a video that is not ready, give nothing.
        $igbo = $this->lesson($this->topic(1, 2, 'Igbo greetings', 'igbo'), ['kind' => 'video', 'title' => 'Igbo film', 'video_id' => 'vid-4', 'video_state' => 'ready', 'seconds' => 60]);
        $this->get("/learn/video/$igbo/offline")->assertNotFound();
        DB::table('learning_items')->where('id', $id)->update(['video_state' => 'processing']);
        $this->get("/learn/video/$id/offline")->assertNotFound();
    }

    public function test_usage_and_lessons_reports_show_what_learners_open_and_ignore()
    {
        $seen = $this->lesson($this->topic());
        $this->lesson($this->topic(1, 2, 'Plurals'));
        $this->on($this->x['ada'])->get("/learn/lesson/$seen")->assertOk();
        $this->post("/learn/lesson/$seen", ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->on($this->x['bola'])->get("/learn/lesson/$seen")->assertOk();
        $this->get('/reports/learning/usage')->assertForbidden();
        $this->as('hq');
        $of = fn ($kind, $f = []) => (new \App\Reports\LearningReport($kind))->result(\Illuminate\Http\Request::create('/', 'GET', $f + ['term' => $this->x['term']]));
        $l = $of('lessons')->rows;
        $this->assertSame([3, 2, 1], [$l[0]['could'], $l[0]['opened'], $l[0]['finished']]);
        $this->assertStringStartsWith('Lesson on Nouns (lesson)', $l[0]['name']);
        $this->assertSame([0, '0.0%'], [end($l)['opened'], end($l)['share']]);
        $u = $of('usage');
        $this->assertEquals([3, 2, 2, 2, 1], [$u->totals['learners'], $u->totals['week'], $u->totals['term'], $u->totals['opened'], $u->totals['finished']]);
        // Inside a class, every learner has a row of their own.
        $rows = $of('usage', ['school' => $this->x['school'], 'class' => $this->x['class']])->rows;
        $ada = DB::table('people')->find($this->x['people'][0]);
        $this->assertCount(3, $rows);
        $this->assertContains(trim("$ada->first_name $ada->surname"), array_column($rows, 'name'));
        // Each learner: used it today, and the day they last used it.
        $me = collect($rows)->firstWhere('name', trim("$ada->first_name $ada->surname"));
        $this->assertSame([1, today()->format('j M Y')], [$me['today'], $me['last']]);
        $this->assertSame('Not yet', collect($rows)->firstWhere('today', 0)['last'] ?? 'Not yet');
        foreach (['/usage', '/lessons'] as $k) {
            $this->get("/reports/learning$k?term=".$this->x['term'])->assertOk();
            $this->get("/reports/learning$k?export=csv&term=".$this->x['term'])->assertOk();
        }
        $this->as('teacher')->get("/reports/learning/usage?term={$this->x['term']}&class={$this->x['class']}")->assertOk()->assertSee($ada->first_name);
    }

    public function test_progress_by_subject_and_each_learner_and_pdfs_stay_in_the_portal()
    {
        $this->as('hq');
        $file = \App\PrivateFiles::pdf($this->pdf(), 'lesson', $this->x['school']);
        $a = $this->lesson($this->topic(), ['files' => json_encode([['id' => $file, 'name' => 'plan.pdf']])]);
        $this->lesson($this->topic(1, 2, 'Plurals'));
        $this->on($this->x['ada'])->get("/learn/lesson/$a")->assertOk();
        $this->post("/learn/lesson/$a", ['action' => 'complete'])->assertSessionHasNoErrors();
        // A learner reads a PDF only inside the portal: its address opens the reader, and only the reader gets the file.
        $this->get("/learn/file/$file")->assertRedirect("/learn/read/$file");
        $this->get("/learn/read/$file")->assertOk()->assertSee('data-reader', false)->assertSee("/learn/file/$file", false)->assertDontSee('data-file="pdf"', false);
        $this->get("/learn/file/$file", ['X-Reader' => '1'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline');
        $this->get("/learn/file/$file", ['X-Offline-Save' => '1'])->assertOk();
        $this->get("/learn/course/{$this->x['english']}/1?item=lesson-$a")->assertOk()->assertSee("/learn/read/$file", false)->assertDontSee("href=\"/learn/file/$file", false);
        $this->on($this->x['bola'])->get("/learn/read/$file")->assertOk();
        // The reader follows the same rule as the file itself.
        $this->as('other');
        $this->assertSame($this->get("/learn/file/$file")->status(), $this->get("/learn/read/$file")->status());
        // Progress: what there is to do for each learner and subject, and what they finished; a column for each subject.
        $this->as('hq');
        $of = fn ($f = []) => (new \App\Reports\LearningReport('progress'))->result(\Illuminate\Http\Request::create('/', 'GET', $f + ['term' => $this->x['term']]));
        $r = $of();
        $this->assertEquals([3, 6, 1, 1, 1], [$r->totals['learners'], $r->totals['could'], $r->totals['opened'], $r->totals['finished'], $r->totals['lessons']]);
        $s = 's'.$this->x['english'];
        $this->assertArrayHasKey($s, $r->columns);
        $this->assertSame('16.7%', $r->rows[0][$s]);
        // Inside a class: one row for each learner.
        $rows = $of(['school' => $this->x['school'], 'class' => $this->x['class']])->rows;
        $this->assertCount(3, $rows);
        $ada = DB::table('people')->find($this->x['people'][0]);
        $mine = collect($rows)->firstWhere('name', trim("$ada->first_name $ada->surname"));
        $this->assertSame(['50.0%', '50.0%'], [$mine[$s], $mine['share']]);
        $this->get('/reports/learning?term='.$this->x['term'])->assertOk()->assertSee('Learning progress by subject')->assertSee('heat-', false);
        $this->get('/reports/learning?export=csv&term='.$this->x['term'])->assertOk();
        $this->get('/reports/learning/practice?term='.$this->x['term'])->assertOk();
        $this->as('teacher')->get("/reports/learning?term={$this->x['term']}&school={$this->x['school']}&class={$this->x['class']}")->assertOk()->assertSee($ada->first_name);
    }

    public function test_a_teacher_writes_practice_questions_inside_the_test_and_may_add_subeb_ones_only_to_assessed()
    {
        $central = $this->question([], ['scope' => 'central', 'unit_id' => Content::hq()]);
        // Practice for the class, made from the teaching plan: the class and subject are known, the day is kept.
        $this->as('teacher')->get('/cbt/tests/new?kind=practice&pair='.$this->x['pair'].'&unit='.$this->x['school'].'&week=1&day=2')->assertOk()->assertSee('Make a practice test')->assertSee('cbt-for', false);
        $this->post('/cbt/tests', ['scope' => 'school', 'kind' => 'practice', 'unit' => $this->x['school'], 'pair' => $this->x['pair'], 'term_id' => $this->x['term'], 'title' => 'My practice', 'attempts' => 0, 'pass_mark' => 50, 'week' => 1, 'day' => 2, 'classes' => [$this->x['class']]])->assertSessionHasNoErrors();
        $id = (int) DB::table('cbt_tests')->max('id');
        $this->assertSame(['practice', 1, 2], [DB::table('cbt_tests')->find($id)->kind, (int) DB::table('cbt_tests')->find($id)->week, (int) DB::table('cbt_tests')->find($id)->day]);
        // SUBEB's questions are not offered for practice: they are already in the learners' practice.
        $this->get("/cbt/tests/$id/questions")->assertOk()->assertSee('Write a question')->assertDontSee(\App\RichText::plain(DB::table('questions')->find($central)->body, 160));
        // A question written in the window joins the test at once.
        $this->post('/questions', ['scope' => 'school', 'unit' => $this->x['school'], 'pair' => $this->x['pair'], 'term' => 1, 'week' => 1, 'for_test' => $id, 'type' => 'single', 'body' => 'Which is a naming word?', 'option' => ['jump', 'Lafia', 'quickly', ''], 'correct' => [1], 'marks' => 1, 'difficulty' => 'easy', 'then' => 'another'])
            ->assertRedirect("/cbt/tests/$id/questions")->assertSessionHas('write_again', true);
        $q = (int) DB::table('questions')->where('scope', 'school')->max('id');
        $this->assertSame([$q], json_decode(DB::table('cbt_tests')->find($id)->questions, true));
        $this->post("/cbt/tests/$id/questions", ['questions' => [$central], 'pick' => 'fixed'])->assertSessionHasErrors();
        // An assessed test may take SUBEB's questions as well as the teacher's own.
        $this->post('/cbt/tests', $this->settings())->assertSessionHasNoErrors();
        $test = (int) DB::table('cbt_tests')->max('id');
        $this->get("/cbt/tests/$test/questions")->assertOk()->assertSee(\App\RichText::plain(DB::table('questions')->find($central)->body, 160))->assertSee('SUBEB');
        $this->post("/cbt/tests/$test/questions", ['questions' => [$central, $q], 'pick' => 'fixed'])->assertSessionHasNoErrors();
        // The head teacher and the EMIS officer assign subject teachers.
        $roles = DB::table('roles')->whereIn('code', ['head-teacher', 'emis-officer'])->pluck('id');
        $this->assertSame($roles->count(), DB::table('permission_role as pr')->join('permissions as p', 'p.id', 'pr.permission_id')->where('p.code', 'academic.manage')->whereIn('pr.role_id', $roles)->count());
        $this->assertGreaterThan(0, $roles->count());
    }

    public function test_a_teacher_sees_the_scheme_of_the_current_term_and_ticks_the_weeks_completed()
    {
        $monday = $this->topic(1, 1, 'Nouns');
        $tuesday = $this->topic(1, 2, 'Plurals');
        $this->topic(2, 1, 'Verbs');
        $this->lesson($monday);
        $this->lesson($tuesday);
        $for = $this->x['class'].'-'.$this->x['english'];
        $this->as('teacher')->get('/curriculum')->assertOk()->assertSee('Scheme of work')->assertSee('Nouns')->assertSee('Verbs')->assertSee('Add the notes first')->assertSee('+ Add note')->assertDontSee('Adapt locally');
        // A week is completed only when the learners have a note for every day of it with a SUBEB lesson.
        $this->post('/curriculum/week', ['for' => $for, 'term' => 1, 'week' => 2, 'done' => 1])->assertSessionHasErrors();
        $this->post("/teach/{$this->x['class']}/$monday", ['action' => 'supplement', 'body' => 'Monday: naming words', 'reason' => 'Summary for my class'])->assertSessionHasNoErrors();
        $this->post('/curriculum/week', ['for' => $for, 'term' => 1, 'week' => 1, 'done' => 1])->assertSessionHasErrors();
        $this->assertStringContainsString('Tuesday', session('errors')->first());
        $this->post("/teach/{$this->x['class']}/$tuesday", ['action' => 'supplement', 'body' => 'Tuesday: plurals', 'reason' => 'Summary for my class'])->assertSessionHasNoErrors();
        $this->get('/curriculum')->assertSee('2 of 2 days with a note')->assertSee('Mark as completed');
        $this->post('/curriculum/week', ['for' => $for, 'term' => 1, 'week' => 1, 'done' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('scheme_progress')->where(['class_id' => $this->x['class'], 'subject' => $this->x['english'], 'term' => 1, 'week' => 1])->count());
        $this->get('/curriculum')->assertSee('1 of 2 weeks completed')->assertDontSee('/teach/'.$this->x['class'].'/'.$monday.'" class="btn', false);
        // Only the current term: a teacher does not tick weeks of another term, nor of a class they do not teach.
        $this->post('/curriculum/week', ['for' => $for, 'term' => 2, 'week' => 1, 'done' => 1])->assertForbidden();
        $this->post('/curriculum/week', ['for' => '999-'.$this->x['english'], 'term' => 1, 'week' => 1, 'done' => 1])->assertForbidden();
        $this->post('/curriculum/week', ['for' => $for, 'term' => 1, 'week' => 1, 'done' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('scheme_progress')->where(['class_id' => $this->x['class']])->count());
        // The test form of a teacher offers only the current term.
        $this->get('/cbt/tests/new?kind=practice&pair='.$this->x['pair'].'&unit='.$this->x['school'])->assertOk()->assertSee('name="term_id" value="'.$this->x['term'].'"', false)->assertDontSee('<select name="term_id"', false);
    }

    // ---- Pictures and reports ---------------------------------------------------------------------------------

    public function test_question_pictures_open_only_for_people_who_may_see_the_question()
    {
        Storage::fake('local');
        $this->assign();
        $p = tempnam(sys_get_temp_dir(), 'qai').'.png';
        imagepng(imagecreatetruecolor(60, 40), $p);
        $up = fn () => new UploadedFile($p, 'shape.png', 'image/png', null, true);
        $form = ['scope' => 'central', 'pair' => $this->x['pair'], 'term' => 1, 'type' => 'boolean', 'truth' => '1', 'body' => 'The shape is a rectangle.', 'marks' => 1, 'difficulty' => 'easy'];
        $this->on($this->x['devUser'])->post('/questions', $form + ['image' => $up()])->assertSessionHasErrors();
        $this->post('/questions', $form + ['image' => $up(), 'alt' => 'A rectangle'])->assertSessionHasNoErrors();
        $q = DB::table('questions')->where('scope', 'central')->orderByDesc('id')->first();
        $this->get("/learn/file/$q->image")->assertOk();
        $this->on($this->x['ada'])->get("/learn/file/$q->image")->assertNotFound();
        DB::table('questions')->where('id', $q->id)->update(['state' => 'published']);
        $exam = $this->assessed([$this->question()]);
        DB::table('cbt_tests')->where('id', $exam)->update(['questions' => json_encode([Questions::copy(DB::table('questions')->find($q->id))])]);
        $this->on($this->x['ada'])->get("/learn/file/$q->image")->assertNotFound();
        $test = $this->practice([$q->id]);
        $a = $this->begin($this->x['ada'], $test);
        $this->get("/learn/attempt/$a")->assertOk()->assertSee('A rectangle');
        $this->get("/learn/file/$q->image")->assertOk();
        // The class may keep practice on a device. A picture of an assessed test opens only for those who started it.
        $this->on($this->x['bola'])->get("/learn/file/$q->image")->assertOk();
        DB::table('cbt_tests')->where('id', $test)->update(['state' => 'closed']);
        $this->get("/learn/file/$q->image")->assertNotFound();
    }

    public function test_reports_count_taking_part_and_find_weak_questions()
    {
        $easy = $this->question([], ['topic' => 'Nouns']);
        $hard = $this->question([], ['topic' => 'Verbs']);
        $test = $this->practice([$easy, $hard]);
        foreach ([$this->x['ada'], $this->x['bola']] as $who) {
            $a = $this->begin($who, $test);
            $this->post("/learn/attempt/$a/submit", ['answer' => [1 => [1], 2 => [0]]]);
        }
        $this->get('/learn/progress')->assertOk()->assertSee('Needs work')->assertSee('Strong');
        $this->get('/reports/learning')->assertForbidden();
        $this->as('hq');
        $of = fn ($kind, $f = []) => (new \App\Reports\LearningReport($kind))->result(\Illuminate\Http\Request::create('/', 'GET', $f + ['term' => $this->x['term']]));
        $t = $of('practice');
        $this->assertEquals([3, 2, 2, 1000], [$t->totals['learners'], $t->totals['active'], $t->totals['attempts'], $t->totals['_points']]);
        $this->assertSame('50.0%', $t->rows[0]['average']);
        $topics = $of('topics')->rows;
        $this->assertStringStartsWith('Verbs', $topics[0]['name']);
        $this->assertSame(['0.0%', '100.0%'], array_column($topics, 'share'));
        foreach (['', '/practice', '/tests', '/topics', '/coverage', '/video'] as $k) {
            $this->get("/reports/learning$k?term=".$this->x['term'])->assertOk();
        }
        $this->get('/content/statistics')->assertOk();
        // Judging a question: strong learners right and weak ones wrong is good; the other way round points at the key.
        $group = fn ($f) => array_map(fn ($i) => [$f($i), $i / 20], range(1, 20));
        [$p, $d, $say] = QuestionStatistics::judge($group(fn ($i) => $i > 10));
        $this->assertSame([0.5, 1, 'Good'], [$p, (int) $d, $say]);
        $this->assertSame('Check the answer key', QuestionStatistics::judge($group(fn ($i) => $i <= 10))[2]);
        $this->assertNull(QuestionStatistics::judge(array_slice($group(fn () => true), 0, 9))[0]);
    }

    public function test_pages_open_for_the_people_who_use_them()
    {
        $this->assign();
        $item = $this->topic();
        $this->lesson($item);
        $q = $this->question();
        $test = $this->assessed([$q]);
        foreach (['/cbt', '/cbt/tests/new', '/questions', '/questions/new', '/questions/import', "/questions/$q", "/questions/$q/edit", "/cbt/tests/$test/results", '/teach', '/reports/learning', '/content/scheme'] as $u) {
            $this->assertContains($this->as('teacher')->get($u)->getStatusCode(), $u === '/content/scheme' ? [200, 403] : [200], $u);
        }
        foreach (['/content', '/content/scheme?level='.$this->x['level'].'&subject='.$this->x['english'], '/content/statistics', '/questions?scope=central', '/questions/new?scope=central', '/questions/import?scope=central', '/content/video/new', '/cbt/tests/new?scope=central', '/cbt/tests/new?scope=central&kind=assessed'] as $u) {
            $this->assertSame(200, $this->on($this->x['devUser'])->get($u)->getStatusCode(), $u);
        }
        foreach (['/learn', '/learn/practice', '/cbt', '/learn/lessons', '/learn/progress'] as $u) {
            $this->assertSame(200, $this->on($this->x['ada'])->get($u)->getStatusCode(), $u);
        }
        $this->assertSame(200, $this->as('hq')->get('/content/review')->getStatusCode());
        foreach (['/questions', '/content/review', '/teach', '/cbt/tests/new'] as $u) {
            $this->assertSame(403, $this->on($this->x['ada'])->get($u)->getStatusCode(), $u);
        }
        $this->assertSame(['week' => null, 'day' => null, 'school' => false], \App\Learn::schemeDay(null, $this->x['school'], '2026-12-20'));
        $this->assertTrue(method_exists(Attempts::class, 'expire'));
    }
}
