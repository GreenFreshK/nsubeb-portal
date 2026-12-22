<?php

namespace Tests;

use App\LearnerOptions;
use App\Marks;
use App\Results;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Marks entry by hand, by Excel and by a scanned sheet: one store, one set of rules. */
class MarksTest extends OperationsTestCase
{
    private array $x;

    protected function setUp(): void
    {
        parent::setUp();
        $a = $this->id('DEV-A1');
        $ac = $this->academic($a, 'mk');
        $learners = [];
        foreach (['Ada', 'Bola', 'Chidi'] as $i => $n) {
            $learners[] = $this->learner($a, 'Mark'.$n, 'QAMark'.$i, $ac['class']);
        }
        foreach (['hausa' => 'Hausa', 'igbo' => 'Igbo'] as $code => $name) {
            DB::table('catalog')->insertOrIgnore(['type' => 'subject', 'code' => "subject-$code", 'name' => $name, 'position' => 50, 'active' => 1]);
        }
        DB::table('catalog')->insertOrIgnore(['type' => 'subject_choice', 'code' => 'choice-nigerian-language', 'name' => 'Nigerian Language', 'position' => 1, 'active' => 1, 'choices' => json_encode(['choose' => 1, 'subjects' => ['subject-hausa', 'subject-igbo']])]);
        $subjects = [];
        foreach (['english', 'mathematics', 'hausa', 'igbo'] as $code) {
            $subjects[$code] = (int) $this->id("subject-$code", 'catalog');
            DB::table('level_subjects')->insertOrIgnore(['unit_id' => $a, 'level' => $ac['level'], 'subject' => $subjects[$code]]);
        }
        $teacher = $this->staff($a, 'MarkTeacher');
        $user = $this->user('teacher');
        DB::table('people')->where('user_id', $user->id)->update(['user_id' => null]);
        DB::table('people')->where('id', $teacher)->update(['user_id' => $user->id]);
        DB::table('teaching')->insert(['class_id' => $ac['class'], 'person_id' => $teacher, 'subject' => $subjects['english'], 'slot' => null]);
        $this->x = ['school' => (int) $a, 'class' => (int) $ac['class'], 'term' => (int) $ac['term'], 'session' => (int) $ac['session'], 'level' => $ac['level'], 'learners' => $learners, 'teacher' => $teacher] + $subjects;
        $this->scheme("ca1, First test, 20\nca2, Second test, 20\nexam, Examination, 60");
    }

    private function scheme(string $components): void
    {
        DB::table('definitions')->insert(['family' => 'assessment_scheme', 'code' => 'qa-marks', 'unit_id' => $this->x['school'], 'version' => (int) DB::table('definitions')->where('code', 'qa-marks')->max('version') + 1, 'title' => 'QA marks', 'state' => 'published',
            'effective' => today()->subYear()->toDateString(), 'officer' => $this->user('platform')->id, 'publisher' => $this->user('hq')->id, 'created_at' => now(), 'updated_at' => now(), 'body' => json_encode(['components' => array_map(function ($l) {
                [$c, $n, $m] = array_map('trim', explode(',', $l));

                return ['code' => $c, 'name' => $n, 'max' => (int) $m];
            }, explode("\n", $components)), 'bands' => [['min' => 70, 'grade' => 'A', 'remark' => 'Excellent'], ['min' => 50, 'grade' => 'C', 'remark' => 'Good'], ['min' => 0, 'grade' => 'F', 'remark' => 'Fail']], 'pass_mark' => 40, 'behaviour_scale' => 5, 'education' => [], 'options' => ['subject_comment']])]);
    }

    private function list(string $subject = 'english', array $more = []): array
    {
        return $more + ['class' => $this->x['class'], 'term' => $this->x['term'], 'subject' => $this->x[$subject]];
    }

    private function cells(array $cells, string $subject = 'english')
    {
        return $this->postJson('/marks/cells', $this->list($subject, ['cells' => $cells]));
    }

    private function sheet(): object
    {
        return DB::table('result_sheets')->where(['class_id' => $this->x['class'], 'term_id' => $this->x['term']])->first();
    }

    private function stored(int $person, string $component, string $subject = 'english'): ?object
    {
        $s = DB::table('result_sheets')->where(['class_id' => $this->x['class'], 'term_id' => $this->x['term']])->value('id');

        return DB::table('scores')->where(['sheet_id' => $s, 'person_id' => $person, 'subject' => $this->x[$subject], 'component' => $component])->first();
    }

    public function test_a_teacher_enters_only_for_the_assigned_class_and_subject()
    {
        [$ada] = $this->x['learners'];
        $this->as('teacher');
        $this->get('/marks?'.http_build_query($this->list()))->assertOk()->assertSee('MarkAda')->assertSee('First test')->assertSee('/20', false);
        $this->cells([$ada => ['ca1' => '15']])->assertOk()->assertJsonPath('saved', 1);
        $this->assertSame(['manual', $this->user('teacher')->id], [$this->stored($ada, 'ca1')->source, (int) $this->stored($ada, 'ca1')->entered_by]);
        // Not this subject, by page, autosave, Excel or paper.
        $this->cells([$ada => ['ca1' => '15']], 'mathematics')->assertForbidden();
        $this->get('/marks/excel?'.http_build_query($this->list('mathematics')))->assertForbidden();
        $this->get('/marks/sheet?'.http_build_query($this->list('mathematics')))->assertForbidden();
        $this->get('/marks?'.http_build_query($this->list('mathematics')))->assertOk()->assertDontSee('data-subject="'.$this->x['mathematics'].'"', false);
        // Nor another class, and nobody from another school.
        $other = DB::table('class_groups')->insertGetId(['unit_id' => $this->x['school'], 'session' => $this->x['session'], 'level' => $this->x['level'], 'name' => 'QA other arm']);
        $this->postJson('/marks/cells', ['class' => $other, 'cells' => [$ada => ['ca1' => '15']]] + $this->list())->assertForbidden();
        $this->get('/marks/learner?'.http_build_query($this->list()))->assertForbidden();
        $this->as('learner');
        $this->cells([$ada => ['ca1' => '15']])->assertForbidden();
        // An officer of the school has every subject.
        $this->as('school');
        $this->cells([$ada => ['ca1' => '9']], 'mathematics')->assertOk()->assertJsonPath('saved', 1);
        $this->get('/marks/learner?'.http_build_query($this->list('english', ['person' => $ada])))->assertOk()->assertSee('Mathematics');
        $this->post('/marks/learner', $this->list('english', ['person' => $ada, 'score' => [$this->x['mathematics'] => ['ca2' => '11'], $this->x['english'] => ['ca2' => 'A']]]))->assertSessionHasNoErrors();
        $this->assertSame(['11', 'A'], [Marks::show($this->stored($ada, 'ca2', 'mathematics')), Marks::show($this->stored($ada, 'ca2'))]);
    }

    public function test_class_teacher_has_the_subjects_without_a_subject_teacher()
    {
        $form = $this->staff($this->x['school'], 'FormTeacher');
        DB::table('teaching')->insert(['class_id' => $this->x['class'], 'person_id' => $form, 'subject' => null, 'slot' => 'form']);
        DB::table('people')->where('id', $this->x['teacher'])->update(['user_id' => null]);
        DB::table('people')->where('id', $form)->update(['user_id' => $this->user('teacher')->id]);
        $this->as('teacher');
        $this->cells([$this->x['learners'][0] => ['ca1' => '5']], 'mathematics')->assertOk();
        $this->cells([$this->x['learners'][0] => ['ca1' => '5']])->assertForbidden();
    }

    public function test_missing_zero_absent_and_exempt_stay_different_and_bad_marks_are_never_stored()
    {
        [$ada, $bola, $chidi] = $this->x['learners'];
        $this->as('teacher');
        $out = $this->cells([$ada => ['ca1' => '20', 'ca2' => '21', 'exam' => '60'], $bola => ['ca1' => '0', 'ca2' => 'a', 'exam' => '-1'], $chidi => ['ca1' => '10', 'ca2' => '12.55', 'exam' => 'X', 'zz' => '1']])->assertOk()->json();
        $this->assertSame(['ca2'], array_keys($out['errors'][$ada]));
        $this->assertSame(['exam'], array_keys($out['errors'][$bola]));
        $this->assertSame(['ca2', 'zz'], array_keys($out['errors'][$chidi]));
        $this->assertNull($this->stored($ada, 'ca2'));
        $this->assertSame(['0', 'A', 'X', ''], [Marks::show($this->stored($bola, 'ca1')), Marks::show($this->stored($bola, 'ca2')), Marks::show($this->stored($chidi, 'exam')), Marks::show($this->stored($bola, 'exam'))]);
        $this->assertSame('-', $out['lines'][$ada]['total'], 'No total while a mark is missing.');
        // Absent counts as zero; an exempt part leaves the maximum, so 10 + 10 of 40 is 50%.
        $out = $this->cells([$ada => ['ca2' => '20'], $bola => ['exam' => '35'], $chidi => ['ca2' => '10']])->assertOk()->json('lines');
        $this->assertSame(['100.0', 'A', 'complete'], [$out[$ada]['total'], $out[$ada]['grade'], $out[$ada]['state']]);
        $this->assertSame(['35.0', 'F'], [$out[$bola]['total'], $out[$bola]['grade']]);
        $this->assertSame(['20.0', 'C'], [$out[$chidi]['total'], $out[$chidi]['grade']]);
        $res = Results::compute($this->sheet())['learners'];
        $this->assertSame([1, 3, 2], array_map(fn ($p) => $res[$p]['subjects'][$this->x['english']]['position'], [$ada, $bola, $chidi]));
        $this->assertSame([1000, 350, 500], array_map(fn ($p) => $res[$p]['average'], [$ada, $bola, $chidi]));
        $this->assertSame([1000, 400], [$res[$ada]['max'], $res[$chidi]['max']]);
        // Blank clears. Sending the same mark again changes nothing and keeps who entered it.
        $this->cells([$bola => ['exam' => ''], $ada => ['ca1' => '20.0']])->assertOk()->assertJsonPath('saved', 1);
        $this->assertNull($this->stored($bola, 'exam'));
        // Whole numbers only, when the policy says so.
        DB::table('scope_rules')->insert(['unit_id' => $this->x['school'], 'policy' => 'marks_decimals', 'amount' => 0, 'locked' => 0, 'effective' => today()->toDateString(), 'officer' => $this->user('platform')->id, 'created_at' => now()]);
        $this->assertNotEmpty($this->cells([$bola => ['exam' => '12.5']])->json('errors'));
        $this->assertEmpty($this->cells([$bola => ['exam' => '12.0']])->json('errors'));
        // The subject teacher's comment is kept apart from the marks.
        $this->cells([$ada => ['note' => 'Reads with feeling.']])->assertOk();
        $this->assertSame('Reads with feeling.', Results::compute($this->sheet())['learners'][$ada]['subjects'][$this->x['english']]['note']);
        $this->as('school');
        $this->get("/results/card?sheet={$this->sheet()->id}&person=$ada&format=html")->assertOk()->assertSee('Reads with feeling.');
    }

    public function test_marks_typed_without_internet_never_overwrite_a_newer_mark()
    {
        [$ada, $bola] = $this->x['learners'];
        $this->as('teacher');
        $this->cells([$ada => ['ca1' => '15'], $bola => ['ca1' => '9']])->assertOk();
        // The list was opened when Ada had nothing and Bola had 9. Ada's mark is newer, so it stays and the teacher is told.
        $send = fn (array $cells, array $was) => $this->postJson('/marks/cells', $this->list('english', ['cells' => $cells, 'was' => $was]))->assertOk();
        $r = $send([$ada => ['ca1' => '12', 'ca2' => '7'], $bola => ['ca1' => '10']], [$ada => ['ca1' => '', 'ca2' => ''], $bola => ['ca1' => '9']]);
        $this->assertSame([15.0, 7.0, 10.0], [(float) $this->stored($ada, 'ca1')->score, (float) $this->stored($ada, 'ca2')->score, (float) $this->stored($bola, 'ca1')->score]);
        $this->assertStringContainsString('changed this mark to 15', $r->json("errors.$ada.ca1"));
        $this->assertSame('15', $r->json("now.$ada.ca1"));
        // Typed again after seeing it, the new mark is taken. The same mark twice is no conflict, however it is written.
        $send([$ada => ['ca1' => '12']], [$ada => ['ca1' => '15']]);
        $this->assertSame(12.0, (float) $this->stored($ada, 'ca1')->score);
        $this->assertSame([], (array) $send([$ada => ['ca1' => '12.0']], [$ada => ['ca1' => '15']])->json('errors'));
        $send([$ada => ['ca1' => 'abs']], [$ada => ['ca1' => '12']]);
        $this->assertSame([], (array) $send([$ada => ['ca1' => 'A']], [$ada => ['ca1' => '3']])->json('errors'));
    }

    public function test_only_learners_who_take_the_option_are_listed()
    {
        [$ada, $bola] = $this->x['learners'];
        DB::table('teaching')->where('class_id', $this->x['class'])->update(['subject' => $this->x['hausa']]);
        $this->as('teacher');
        $this->assertSame(['*'], array_keys($this->cells([$ada => ['ca1' => '5']], 'hausa')->assertOk()->json("errors.$ada")));
        $this->assertNull($this->stored($ada, 'ca1', 'hausa'));
        $this->get('/marks/options?class='.$this->x['class'])->assertForbidden();
        $this->as('school');
        $this->get('/marks/options?class='.$this->x['class'])->assertOk()->assertSee('Nigerian Language');
        $take = fn ($who, $what) => $this->post('/marks/options', ['class' => $this->x['class'], 'take' => [$who => ['choice-nigerian-language' => $what]]]);
        $take($ada, [$this->x['english']])->assertSessionHasErrors();
        $take($ada, [$this->x['hausa'], $this->x['igbo']])->assertSessionHasErrors();
        $take($ada, [$this->x['hausa']])->assertSessionHasNoErrors();
        $take($bola, [$this->x['igbo']])->assertSessionHasNoErrors();
        $class = DB::table('class_groups')->find($this->x['class']);
        $o = LearnerOptions::offered($class, [$ada, $bola]);
        $this->assertContains($this->x['hausa'], $o[$ada]);
        $this->assertNotContains($this->x['igbo'], $o[$ada]);
        $this->assertNotContains($this->x['hausa'], $o[$bola]);
        $this->as('teacher');
        $this->cells([$ada => ['ca1' => '5']], 'hausa')->assertOk()->assertJsonPath('saved', 1);
        $this->get('/marks?'.http_build_query($this->list('hausa')))->assertOk()->assertSee('MarkAda')->assertDontSee('MarkBola');
        $this->as('school');
        $take($ada, [$this->x['igbo']])->assertSessionHasErrors();
    }

    public function test_closed_term_blocks_every_way_in()
    {
        [$ada] = $this->x['learners'];
        $this->as('teacher');
        $file = $this->filled(['C7' => 12]);
        $batch = $this->upload($file);
        DB::table('catalog')->where('id', $this->x['term'])->update(['status' => 'closed']);
        $this->cells([$ada => ['ca1' => '5']])->assertStatus(422);
        $this->upload($file, false);
        $this->post("/marks/batch/$batch", ['action' => 'confirm'])->assertSessionHasErrors();
        $this->allowAi();
        $this->as('teacher');
        $this->from('/marks')->post('/marks/scan', $this->list('english', ['photo' => UploadedFile::fake()->image('a.jpg', 900, 700)]))->assertSessionHasErrors('calendar');
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('scores')->where('sheet_id', $this->sheet()->id)->count());
        $this->get('/marks?'.http_build_query($this->list()))->assertOk()->assertDontSee('data-open', false);
    }

    // ---- Excel ----

    private function template(array $more = [], string $subject = 'english'): string
    {
        return $this->get('/marks/excel?'.http_build_query($this->list($subject, $more)))->assertOk()->baseResponse->getFile()->getPathname();
    }

    private function filled(array $cells, string $subject = 'english', ?\Closure $do = null): string
    {
        $book = IOFactory::load($this->template([], $subject));
        foreach ($cells as $at => $v) {
            $book->getSheetByName('Scores')->setCellValue($at, $v);
        }
        $do && $do($book);
        $path = tempnam(sys_get_temp_dir(), 'mkt').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return $path;
    }

    private function upload(string $path, bool $good = true, array $to = [])
    {
        $r = $this->from('/marks')->post('/marks/excel', $to + $this->list('english', ['file' => new UploadedFile($path, 'marks.xlsx', null, null, true)]));
        if (! $good) {
            $r->assertSessionHasErrors();
            $this->app['session.store']->forget('errors');

            return null;
        }
        $r->assertSessionHasNoErrors();

        return (int) basename($r->headers->get('Location'));
    }

    public function test_excel_template_is_filled_locked_and_checked()
    {
        [$ada, $bola] = $this->x['learners'];
        $this->as('teacher');
        $this->cells([$ada => ['ca1' => '15', 'ca2' => 'A']]);
        $book = IOFactory::load($this->template());
        $s = $book->getSheetByName('Scores');
        $this->assertSame(['Learner ID', 'Name', 'First test /20', 'Second test /20', 'Examination /60'], $s->rangeToArray('A6:E6')[0]);
        $this->assertSame([DB::table('people')->where('id', $ada)->value('identifier'), 'MarkAda, Pupil', '15', 'A', null], $s->rangeToArray('A7:E7')[0]);
        $this->assertNotNull($book->getSheetByName('Instructions'));
        $this->assertSame('veryHidden', $book->getSheetByName('About')->getSheetState());
        $this->assertTrue($s->getProtection()->getSheet());
        $this->assertSame(['inherit', 'unprotected'], [$s->getStyle('A7')->getProtection()->getLocked(), $s->getStyle('C7')->getProtection()->getLocked()]);
        $this->assertStringContainsString('<=20', $s->getDataValidation('C7')->getFormula1());
        // The preview saves nothing; confirming saves only good marks, with their batch.
        $path = $this->filled(['C7' => 16, 'D7' => 'A', 'E7' => 61, 'C8' => 0, 'D8' => 'x', 'E8' => '=10+20', 'B8' => 'Somebody Else', 'A10' => 'NS-NOBODY', 'C10' => 9]);
        $id = $this->upload($path);
        $this->assertSame('15', Marks::show($this->stored($ada, 'ca1')));
        $page = $this->get("/marks/batch/$id")->assertOk()->assertSee('Nothing has been saved yet')->assertSee('was 15')->assertSee('is not a learner of this class')->assertSee('was changed to')->assertSee('is more than 60');
        $page->assertSeeInOrder(['<b>2</b> new', '<b>1</b> changed', '<b>1</b> already there', '<b>2</b> refused'], false);
        $this->post("/marks/batch/$id", ['action' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(['16', '0', 'X', ''], [Marks::show($this->stored($ada, 'ca1')), Marks::show($this->stored($bola, 'ca1')), Marks::show($this->stored($bola, 'ca2')), Marks::show($this->stored($ada, 'exam'))]);
        $this->assertSame(['excel', $id], [$this->stored($ada, 'ca1')->source, (int) $this->stored($ada, 'ca1')->batch_id]);
        $this->assertSame('manual', $this->stored($ada, 'ca2')->source, 'An unchanged mark keeps its origin.');
        $this->post("/marks/batch/$id", ['action' => 'confirm'])->assertSessionHasErrors();
        // Marks changed after the preview: the comparison is shown again first.
        $id = $this->upload($this->filled(['C9' => 7]));
        $this->cells([$ada => ['ca1' => '3']]);
        $this->post("/marks/batch/$id", ['action' => 'confirm'])->assertSessionHasErrors();
        $this->assertSame('3', Marks::show($this->stored($ada, 'ca1')));
        $this->post("/marks/batch/$id", ['action' => 'discard'])->assertSessionHasNoErrors();
        $this->assertSame('discarded', DB::table('mark_batches')->where('id', $id)->value('state'));
    }

    public function test_excel_refuses_a_file_made_for_something_else()
    {
        $this->as('school');
        $english = $this->filled(['C7' => 12]);
        $this->upload($english, false, ['subject' => $this->x['mathematics']]);
        $other = DB::table('class_groups')->insertGetId(['unit_id' => $this->x['school'], 'session' => $this->x['session'], 'level' => $this->x['level'], 'name' => 'QA other arm']);
        $this->upload($english, false, ['class' => $other]);
        $forged = $this->filled(['C7' => 12], 'english', function ($book) use ($other) {
            $about = json_decode($book->getSheetByName('About')->getCell('A1')->getValue(), true);
            $book->getSheetByName('About')->setCellValue('A1', json_encode(['class' => $other] + $about));
        });
        $this->upload($forged, false, ['class' => $other]);
        $this->upload($this->filled(['C6' => 'Other /20']), true);
        $this->assertStringContainsString('headings were changed', DB::table('mark_batches')->orderByDesc('id')->value('payload'));
        $plain = tempnam(sys_get_temp_dir(), 'mkt').'.xlsx';
        IOFactory::createWriter(new \PhpOffice\PhpSpreadsheet\Spreadsheet, 'Xlsx')->save($plain);
        $this->upload($plain, false);
        // A newer result format: the sheet had no marks, so it took the new one.
        $this->scheme("ca1, First test, 40\nexam, Examination, 60");
        DB::table('result_sheets')->where('id', $this->sheet()->id)->update(['scheme_id' => DB::table('definitions')->where('code', 'qa-marks')->max('id')]);
        $this->upload($english, false);
        $this->assertSame(0, DB::table('scores')->where('sheet_id', $this->sheet()->id)->count());
    }

    public function test_one_file_for_every_subject_of_the_class()
    {
        [$ada] = $this->x['learners'];
        $this->as('school');
        LearnerOptions::offered(DB::table('class_groups')->find($this->x['class']), [$ada]);
        $path = $this->template(['all' => 1]);
        $book = IOFactory::load($path);
        $this->assertContains('Mathematics', $book->getSheetNames());
        $book->getSheetByName('Mathematics')->setCellValue('C7', 8);
        $book->getSheetByName('English')->setCellValue('C7', 9);
        $file = tempnam(sys_get_temp_dir(), 'mkt').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($file);
        $id = $this->upload($file, true, ['all' => 1, 'subject' => null]);
        $this->post("/marks/batch/$id", ['action' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame(['9', '8'], [Marks::show($this->stored($ada, 'ca1')), Marks::show($this->stored($ada, 'ca1', 'mathematics'))]);
        // The same file cannot be sent as one subject.
        $this->upload($file, false);
    }

    // ---- Scanned sheets ----

    private function allowAi(bool $approve = true): void
    {
        config(['ai.env' => ['provider' => 'groq', 'model' => 'test-model', 'key' => 'test-key-not-real']]);
        Http::preventStrayRequests();
        Storage::fake('local');
        if ($approve) {
            DB::table('scope_rules')->insert(['unit_id' => $this->id('HQ'), 'policy' => 'ai_marks_scan', 'amount' => 1, 'locked' => 0, 'effective' => today()->toDateString(), 'officer' => $this->user('platform')->id, 'created_at' => now()]);
        }
    }

    private function reads(array $data): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($data)]]]])]);
    }

    private function scan()
    {
        return $this->from('/marks')->post('/marks/scan', $this->list('english', ['photo' => UploadedFile::fake()->image('sheet.jpg', 1200, 900)]));
    }

    public function test_scan_is_refused_until_it_is_switched_on_and_approved()
    {
        Http::preventStrayRequests();
        $this->as('teacher');
        $this->get('/marks?'.http_build_query($this->list()))->assertOk()->assertSee('has not been approved by NSUBEB')->assertDontSee('/marks/scan', false);
        $this->scan()->assertSessionHasErrors();
        $this->allowAi(false);
        $this->scan()->assertSessionHasErrors();
        $this->allowAi();
        config(['ai.env.key' => null]);
        $this->scan()->assertSessionHasErrors();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('mark_batches')->count());
        // The sheet itself can always be printed, with a code on every line.
        $pdf = $this->get('/marks/sheet?'.http_build_query($this->list()))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        Storage::disk('local')->makeDirectory('.');
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_scan_needs_a_person_to_confirm_what_was_unclear()
    {
        [$ada, $bola, $chidi] = $this->x['learners'];
        $this->allowAi();
        $this->as('teacher');
        $this->get('/marks/sheet?'.http_build_query($this->list()))->assertOk();
        $codes = \App\MarksScan::codes($this->sheet(), $this->x['english'], collect($this->x['learners'])->map(fn ($id) => (object) ['id' => $id]));
        $this->assertCount(3, array_unique($codes));
        $cell = fn ($v, $sure) => ['v' => $v, 'sure' => $sure];
        $this->reads(['sheet' => \App\MarksScan::sheetCode($this->sheet(), $this->x['english']), 'rows' => [
            ['code' => $codes[$ada], 'id' => '', 'name' => 'Markada Pupil', 'cells' => ['ca1' => $cell('18', 0.99), 'ca2' => $cell('A', 0.98), 'exam' => $cell('55', 0.4)]],
            ['code' => '', 'id' => '', 'name' => 'Pupil MarkBola', 'cells' => ['ca1' => $cell('12', 0.97), 'ca2' => $cell('25', 0.99), 'exam' => $cell('', 1)]],
            ['code' => '???', 'id' => '', 'name' => 'Zzz Qqq', 'cells' => ['ca1' => $cell('7', 0.99), 'ca2' => $cell('8', 0.99), 'exam' => $cell('9', 0.99)]],
        ]]);
        $this->scan()->assertSessionHasNoErrors();
        $batch = DB::table('mark_batches')->first();
        $this->assertSame(['ai-scan', 'preview'], [$batch->method, $batch->state]);
        $this->assertSame(0, DB::table('scores')->where('sheet_id', $this->sheet()->id)->count());
        $rows = json_decode($batch->payload, true)['rows'];
        $this->assertSame([[$ada, 'code'], [$bola, 'name'], [null, 'none']], array_map(fn ($x) => [$x['person'], $x['how']], $rows));
        $this->assertSame([false, false, true], array_column($rows[0]['cells'], 'low'));
        $this->assertTrue($rows[1]['cells']['ca2']['low'], 'A mark above the maximum is never taken as read.');
        $this->get("/marks/batch/$batch->id")->assertOk()->assertSee('40% sure')->assertSee('Zzz Qqq')->assertSee('Name only');
        // The photo is private, and the use is logged without the key or the names.
        $this->get("/marks/batch/$batch->id/image")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $log = DB::table('audit_events')->where('action', 'ai.marks_scan')->value('details');
        $this->assertStringContainsString('"size":', $log);
        $this->assertStringNotContainsString('test-key', $log);
        $this->assertStringNotContainsString('Mark', $log);
        Http::assertSent(fn ($q) => ! str_contains($q->body(), 'MarkAda') && str_contains($q->body(), 'data:image\/jpeg;base64'));
        $row = fn ($i, $p, $c1, $c2, $ex) => [$i => ['person' => $p, 'cell' => ['ca1' => $c1, 'ca2' => $c2, 'exam' => $ex]]];
        $sent = $row(0, $ada, '18', 'A', '55') + $row(1, $bola, '12', '15', '') + $row(2, '', '7', '8', '9');
        $save = fn ($data) => $this->from("/marks/batch/$batch->id")->post("/marks/batch/$batch->id", ['action' => 'confirm'] + $data);
        $save(['row' => $sent])->assertSessionHasErrors('scan');
        $this->assertSame(3, count(session('errors')->get('scan')), 'The unclear mark, the name-only match and the unmatched line.');
        $this->assertSame(0, DB::table('scores')->where('sheet_id', $this->sheet()->id)->count());
        $sent[2]['person'] = (string) $ada;
        $save(['row' => $sent, 'ok' => [0 => ['exam' => 1], 1 => ['person' => 1]]])->assertSessionHasErrors('scan');
        $sent[2]['person'] = (string) $chidi;
        $save(['row' => $sent, 'ok' => [0 => ['exam' => 1], 1 => ['person' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(['18', 'A', '55', '15', '9'], [Marks::show($this->stored($ada, 'ca1')), Marks::show($this->stored($ada, 'ca2')), Marks::show($this->stored($ada, 'exam')), Marks::show($this->stored($bola, 'ca2')), Marks::show($this->stored($chidi, 'exam'))]);
        $this->assertSame(['ai-scan', (int) $batch->id], [$this->stored($ada, 'ca1')->source, (int) $this->stored($ada, 'ca1')->batch_id]);
        $this->as('learner');
        $this->get("/marks/batch/$batch->id/image")->assertForbidden();
    }

    // ---- After submission and reports ----

    public function test_after_submission_a_change_needs_a_reason_and_leaves_a_record()
    {
        [$ada] = $this->x['learners'];
        $sheet = ['class' => $this->x['class'], 'term' => $this->x['term']];
        $this->as('teacher');
        $this->cells([$ada => ['ca1' => '15', 'ca2' => '10', 'exam' => '30']]);
        $file = $this->filled(['C7' => 1]);
        $this->post('/results', ['action' => 'submit'] + $sheet)->assertSessionHasNoErrors();
        $this->cells([$ada => ['ca1' => '16']])->assertStatus(422);
        $this->upload($file, false);
        $this->post('/results', ['action' => 'revise', 'person' => $ada, 'component' => 'ca1', 'value' => '16', 'reason' => 'Marked again'] + $this->list())->assertForbidden();
        $this->as('school');
        $fix = fn ($v, $why) => $this->post('/results', ['action' => 'revise', 'person' => $ada, 'component' => 'ca1', 'value' => $v, 'reason' => $why] + $this->list());
        $fix('16', '')->assertSessionHasErrors('reason');
        $fix('21', 'Marked again')->assertSessionHasErrors();
        $fix('X', 'Was in hospital')->assertSessionHasNoErrors();
        $v = DB::table('result_revisions')->where('sheet_id', $this->sheet()->id)->get();
        $this->assertCount(1, $v);
        $this->assertSame([15.0, 1, 'Was in hospital'], [(float) $v[0]->old_score, (int) $v[0]->new_exempt, $v[0]->reason]);
        $this->assertSame(['X', 'revision'], [Marks::show($this->stored($ada, 'ca1')), $this->stored($ada, 'ca1')->source]);
        // 10 + 30 of the 80 that is left.
        $this->assertSame(500, Results::compute($this->sheet())['learners'][$ada]['average']);
        $this->get('/marks?'.http_build_query($this->list()))->assertOk()->assertSee('marks are locked')->assertSee('Correct a mark');
    }

    public function test_completion_report_adds_up_and_keeps_to_the_area()
    {
        [$ada, $bola, $chidi] = $this->x['learners'];
        DB::table('level_subjects')->where(['unit_id' => $this->x['school'], 'level' => $this->x['level']])->whereIn('subject', [$this->x['hausa'], $this->x['igbo']])->delete();
        $this->as('school');
        $this->cells(array_fill_keys([$ada, $bola, $chidi], ['ca1' => '1', 'ca2' => 'A', 'exam' => 'X']))->assertOk();
        $this->cells([$ada => ['ca1' => '4']], 'mathematics')->assertOk();
        $term = DB::table('catalog')->find($this->x['term']);
        $class = DB::table('class_groups')->where('id', $this->x['class'])->get();
        $p = Marks::progress($class, $term)[$this->x['class']];
        $this->assertSame(['complete', 3, 3], [$p[$this->x['english']]['state'], $p[$this->x['english']]['done'], $p[$this->x['english']]['learners']]);
        $this->assertSame(['partial', 0], [$p[$this->x['mathematics']]['state'], $p[$this->x['mathematics']]['done']]);
        $q = ['term' => $this->x['term'], 'school' => $this->x['school'], 'class' => $this->x['class']];
        $page = $this->get('/marks/completion?'.http_build_query($q))->assertOk()->assertSee('Mathematics')->assertSee('50.0%');
        preg_match('/Fingerprint ([0-9A-F-]+)/', $page->getContent(), $m);
        $csv = $this->get('/marks/completion?'.http_build_query($q + ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString($m[1], $csv);
        $total = fn ($alias) => collect(tap(new \App\Reports\MarksReport, fn () => $this->as($alias))->rows((new \App\Reports\MarksReport)->filters(request()->merge(['term' => $this->x['term']]))))->sum('complete');
        $this->assertSame(1, $total('platform'));
        // Another school cannot be opened, whatever the address says.
        $other = DB::table('units')->where(['kind' => 'school', 'active' => 1])->whereNotIn('id', app(\App\Registry::class)->units($this->user('school'), 'results.view')->pluck('id'))->value('id');
        $this->as('school')->get('/marks/completion?school='.$other)->assertForbidden();
    }
}
