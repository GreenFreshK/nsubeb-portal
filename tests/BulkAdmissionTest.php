<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Bulk learner admission by table, Excel and AI photo reading, and the AI settings of headquarters. No real AI service is called. */
class BulkAdmissionTest extends OperationsTestCase
{
    private int $session;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->session = $this->id('2026-2027', 'catalog');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function target(string $school, string $level, array $more = []): array
    {
        return $more + ['school' => $this->id($school), 'session' => $this->session, 'class' => 'l:'.$this->id($level, 'catalog')];
    }

    private function arm(string $school, string $level, string $arm): int
    {
        return DB::table('school_arms')->insertGetId(['unit_id' => $this->id($school), 'level' => $this->id($level, 'catalog'), 'arm' => $arm]);
    }

    private function row(int $line, string $first, string $middle, string $surname, string $gender = 'gender-female', string $religion = ''): array
    {
        return ['line' => $line, 'first_name' => $first, 'middle_name' => $middle, 'surname' => $surname, 'gender' => $gender, 'religion' => $religion];
    }

    private function typed(array $target, array $rows, array $more = [])
    {
        return $this->from('/learners/bulk')->post('/learners/bulk', $more + ['method' => 'typed', 'rows' => json_encode($rows)] + $target);
    }

    private function inClass(string $school, string $class)
    {
        return DB::table('people as p')->join('placements as pl', 'pl.person_id', 'p.id')->join('class_groups as c', 'c.id', 'pl.class_id')->join('enrolments as en', 'en.person_id', 'p.id')
            ->where(['pl.current' => 1, 'en.current' => 1, 'c.unit_id' => $this->id($school), 'c.name' => $class, 'c.session' => $this->session])->orderBy('p.id')->get(['p.*', 'en.admission', 'en.unit_id']);
    }

    public function test_only_head_office_lgea_and_school_heads_admit_and_only_in_their_own_schools(): void
    {
        $rows = [$this->row(1, 'Zubaida', '', 'Testcase')];
        $level = 'level-primary-2';
        foreach (['cpk.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/learners/bulk')->assertForbidden();
            $this->get('/learners/bulk/template')->assertForbidden();
            $this->typed($this->target('NS-KRU-001', $level), $rows)->assertForbidden();
            $this->postJson('/learners/bulk/scan', $this->target('NS-KRU-001', $level))->assertForbidden();
        }
        // A head sees only the one school, without choosing it.
        $this->login('cpk.head');
        $this->get('/learners/bulk')->assertOk()->assertSee('Central Pilot Primary School')->assertSee('Learner data entry')->assertDontSee('Change school');
        $this->get('/learners/bulk?school='.$this->id('NS-KEF-001'))->assertForbidden();
        $this->typed($this->target('NS-KEF-001', $level), $rows)->assertForbidden();
        // The head-teacher role is enough by itself, and an EMIS officer of a school or an LGEA office may admit there.
        $head = User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id');
        DB::table('assignments')->where(['user_id' => $head, 'role_id' => $this->id('school-administrator', 'roles')])->update(['revoked_at' => now()]);
        $this->typed($this->target('NS-KRU-001', $level), $rows)->assertSessionHasNoErrors();
        DB::table('assignments')->where('user_id', $head)->update(['revoked_at' => now()]);
        DB::table('assignments')->insert(['user_id' => $head, 'unit_id' => $this->id('LGEA-karu'), 'role_id' => $this->id('emis-officer', 'roles')]);
        $this->login('cpk.head');
        $this->get('/learners/bulk')->assertOk()->assertSee('Which school?')->assertSee('Nyanya-Gwandara')->assertDontSee('Kofar Hausa');
        $this->typed($this->target('NS-KRU-002', $level), $rows)->assertSessionHasNoErrors();
        $this->typed($this->target('NS-KEF-001', $level), $rows)->assertForbidden();
        $this->login('keffi.admin');
        $this->typed($this->target('NS-KEF-001', $level), $rows)->assertSessionHasNoErrors();
        $this->typed($this->target('NS-KRU-001', $level), $rows)->assertForbidden();
        $this->login('hq.admin');
        $this->get('/learners/bulk')->assertOk()->assertSee('Which school?')->assertSee('Kofar Hausa');
        $this->typed($this->target('NS-LAF-002', $level), $rows)->assertSessionHasNoErrors();
        $this->assertCount(1, $this->inClass('NS-LAF-002', 'Primary 2'));
    }

    public function test_typed_list_admits_everybody_or_nobody(): void
    {
        $this->login('cpk.head');
        $target = $this->target('NS-KRU-001', 'level-primary-1', ['arm' => $this->arm('NS-KRU-001', 'level-primary-1', 'B')]);
        $count = DB::table('people')->count();
        $bad = [$this->row(1, 'Good', '', 'Person'), $this->row(3, '', '', 'Nofirst'), $this->row(4, 'R2D2', '', 'Robot'), $this->row(5, 'No', '', 'Gender', ''), $this->row(6, 'Odd', '', 'Faith', 'male', 'Jedi')];
        $this->typed($target, $bad)->assertSessionHasErrors(['line.3', 'line.4', 'line.5', 'line.6'])->assertSessionDoesntHaveErrors(['line.1']);
        $this->typed($target, [])->assertSessionHasErrors();
        $this->typed($target, [$this->row(1, '=SUM(1)', '', 'Formula')])->assertSessionHasErrors();
        $this->assertSame($count, DB::table('people')->count());
        $this->assertFalse(DB::table('class_groups')->where(['unit_id' => $this->id('NS-KRU-001'), 'name' => 'Primary 1B'])->exists(), 'A refused list creates no class.');
        $this->get('/learners/bulk')->assertOk()->assertSee('Nothing has been saved yet');
        // Saved: tidy names, words for gender and religion, admission numbers in order, no date of birth asked.
        $this->typed($target, [$this->row(1, 'ZAINAB', ' ', 'TESTCASE', 'F', 'Muslim'), $this->row(4, 'musa', 'ali', "o'neil", 'male', 'religion-christianity'), $this->row(5, 'Bala', '', 'McTest', 'M')])
            ->assertSessionHasNoErrors()->assertRedirect('/learners/bulk?school='.$this->id('NS-KRU-001'));
        $this->get('/learners/bulk')->assertSee('3 learners admitted into Primary 1B')->assertSee('STU/2026/KRU-CPN/00028 to STU/2026/KRU-CPN/00030')->assertSee('the next user ID is <strong>STU/2026/KRU-CPN/00031</strong>', false);
        $in = $this->inClass('NS-KRU-001', 'Primary 1B');
        $this->assertSame(['Zainab Testcase', "Musa O'Neil", 'Bala McTest'], $in->map(fn ($p) => "$p->first_name $p->surname")->all());
        $this->assertSame(['STU/2026/KRU-CPN/00028', 'STU/2026/KRU-CPN/00029', 'STU/2026/KRU-CPN/00030'], $in->pluck('identifier')->all());
        $this->assertSame([null], $in->pluck('admission')->unique()->values()->all(), 'The admission number is left to the school.');
        $this->assertSame('STU/2026/KRU-CPN/00028', DB::table('people')->where('id', $in[0]->id)->value('identifier'));
        $this->assertSame([$this->id('religion-islam', 'catalog'), $this->id('religion-christianity', 'catalog'), null], $in->map(fn ($p) => $p->religion ? (int) $p->religion : null)->all());
        $this->assertSame([null], $in->pluck('birth')->unique()->values()->all());
        $this->get('/registry/learner/'.$in[0]->id)->assertOk()->assertSee('Date of birth not added yet')->assertSee('Islam');
        // The same names again are stopped, unless the officer says they are different learners. Later learners are typed in.
        $again = [$this->row(1, 'Zainab', '', 'Testcase')];
        $this->typed($target, $again)->assertSessionHasErrors(['line.1', 'same_names']);
        $this->typed($target, [$this->row(1, 'New', '', 'One'), $this->row(2, 'new', '', 'ONE')])->assertSessionHasErrors(['line.2', 'same_names']);
        $this->typed($target, $again, ['same_names' => 1])->assertSessionHasNoErrors();
        $this->assertSame('STU/2026/KRU-CPN/00031', $this->inClass('NS-KRU-001', 'Primary 1B')->last()->identifier);
        $this->assertSame(2, DB::table('audit_events')->where('action', 'learner.bulk_admitted')->where('details', 'like', '%"unit":'.$this->id('NS-KRU-001').',%')->count());
        // A class the school does not have, and a closed session.
        $this->typed($this->target('NS-KRU-001', 'level-junior-secondary-1'), $again)->assertSessionHasErrors();
        $this->typed(['session' => $this->id('2025-2026', 'catalog')] + $target, $again, ['same_names' => 1]);
        DB::table('catalog')->where('type', 'session')->update(['status' => 'closed']);
        $this->typed($target, [$this->row(1, 'Too', '', 'Late')])->assertSessionHasErrors();
        $this->get('/learners/bulk')->assertOk()->assertSee('No session is open for admission');
    }

    public function test_required_extra_fields_do_not_block_and_a_big_class_is_admitted(): void
    {
        DB::table('catalog')->insert(['type' => 'learner_field', 'code' => 'must', 'name' => 'Must have', 'format' => 'text', 'mandatory' => 1, 'active' => 1]);
        $this->login('cpk.head');
        $letters = range('a', 'z');
        $rows = array_map(fn ($i) => $this->row($i, 'Pupil'.$letters[$i % 26], 'Mid'.$letters[intdiv($i, 26)], 'Crowd'), range(1, 200));
        $target = $this->target('NS-KRU-001', 'level-primary-6');
        $this->typed($target, [...$rows, $this->row(201, 'One', '', 'Toomany')])->assertSessionHasErrors();
        $this->typed($target, $rows)->assertSessionHasNoErrors();
        $this->assertCount(200, $this->inClass('NS-KRU-001', 'Primary 6'));
    }

    private function upload(array $target, string $bytes, array $more = [])
    {
        return $this->from('/learners/bulk')->post('/learners/bulk', $more + ['method' => 'excel', 'file' => UploadedFile::fake()->createWithContent('list.xlsx', $bytes)] + $target);
    }

    /** Downloads the template for a class and fills it. */
    private function book(array $target, array $rows): string
    {
        $path = tempnam(storage_path('framework'), 'adm');
        try {
            file_put_contents($path, $this->get('/learners/bulk/template?'.http_build_query($target))->assertOk()->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $s = $book->getSheetByName('Learners');
            $this->assertStringContainsString('Central Pilot', $s->getCell('A3')->getValue());
            $this->assertSame('"Female,Male"', $s->getCell('E9')->getDataValidation()->getFormula1());
            foreach ($rows as $line => $cells) {
                $s->fromArray($cells, null, 'B'.(6 + $line));
            }
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    public function test_excel_template_admits_an_empty_class_once(): void
    {
        $this->login('cpk.head');
        $target = $this->target('NS-KRU-001', 'level-primary-3');
        $bytes = $this->book($target, [1 => ['Sadiya', 'Bello', 'Exceltest', 'Female', 'Islam'], 4 => ['Peter', null, 'Exceltest', 'Male', 'Christianity']]);
        // The sheet of one class cannot be loaded into another.
        $this->upload($this->target('NS-KRU-001', 'level-primary-5'), $bytes)->assertSessionHasErrors();
        $wrong = $this->book($target, [2 => ['Sadiya', null, null, 'Female', null]]);
        $this->upload($target, $wrong)->assertSessionHasErrors('line.2');
        $this->assertCount(0, $this->inClass('NS-KRU-001', 'Primary 3'));
        $this->upload($target, $bytes)->assertSessionHasNoErrors();
        $this->assertSame(['Sadiya', 'Peter'], $this->inClass('NS-KRU-001', 'Primary 3')->pluck('first_name')->all());
        // Once the class has learners no sheet is taken, whatever names are in it; the table still works.
        $other = $this->book($target, [1 => ['Someone', null, 'Else', 'Male', null]]);
        $this->upload($target, $other)->assertSessionHasErrors();
        $class = DB::table('class_groups')->where(['unit_id' => $target['school'], 'name' => 'Primary 3', 'session' => $this->session])->value('id');
        $this->assertCount(2, $this->inClass('NS-KRU-001', 'Primary 3'));
        $this->get('/learners/bulk')->assertSee('data-learners="2"', false);
        $this->typed($target, [$this->row(1, 'Late', '', 'Comer')])->assertSessionHasNoErrors();
        $this->upload($this->target('NS-KRU-001', 'level-primary-5'), 'not a workbook')->assertSessionHasErrors();
        // The old workbooks that changed or moved admitted learners are closed unless HQ opens them.
        foreach (['learner', 'learner-update', 'placement'] as $kind) {
            $this->get("/sheets/$kind")->assertSessionHasErrors();
        }
        $this->get('/registry/learner')->assertOk()->assertSee('Open bulk admission')->assertDontSee('/sheets/learner', false);
    }

    public function test_paper_sheet_has_the_columns_in_order(): void
    {
        $this->login('cpk.head');
        $pdf = $this->get('/learners/bulk/sheet?'.http_build_query($this->target('NS-KRU-001', 'level-primary-3')))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $text = $this->pdfText($pdf, 'admission-sheet-test');
        $this->assertMatchesRegularExpression('/FIRST NAME\s+MIDDLE NAME\s+SURNAME\s+GENDER\s+RELIGION/', $text);
        $this->assertStringNotContainsString('Traditional', $text);
        foreach (['Central Pilot', 'Primary 3', 'F = Female', 'M = Male', 'I = Islam', 'C = Christianity'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        // Room for as many learners as the Excel template, with nothing pushed onto an extra page.
        $pages = fn ($pdf) => substr_count($pdf, '/Type /Page') - substr_count($pdf, '/Type /Pages');
        $this->assertSame(10, substr_count($text, 'LEARNER ADMISSION SHEET'));
        $this->assertSame(10, $pages($pdf));
        $this->assertStringContainsString('Page 10 of 10', $text);
        $this->assertMatchesRegularExpression('/^\s*200\s*$/m', $text);
        $this->assertSame(3, $pages($this->get('/learners/bulk/sheet?learners=60')->assertOk()->getContent()));
        $this->assertSame(10, $pages($this->get('/learners/bulk/sheet?learners=500')->assertOk()->getContent()), 'Never more than one admission takes.');
        $this->get('/learners/bulk')->assertOk()->assertSee('Up to 200 (10 pages)')->assertSee('Up to 60 (3 pages)');
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('page.jpg', 1200, 900);
    }

    public function test_headquarters_chooses_the_ai_and_photos_fill_the_table_only(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // this test reads more pages than a person could
        $secret = 'gsk_test_secret_value_9876';
        $status = 200;
        $reply = '{"rows":[]}';
        Http::fake(function ($request) use (&$status, &$reply) {
            return str_ends_with($request->url(), '/models') ? Http::response(['data' => [['id' => 'models/reader-one'], ['id' => 'reader-two']]], $status)
                : Http::response(['choices' => [['message' => ['content' => $reply]]]], $status);
        });
        $z = $this->arm('NS-KRU-001', 'level-primary-4', 'Z');
        $scan = fn (string $level = 'level-primary-4') => $this->postJson('/learners/bulk/scan', $this->target('NS-KRU-001', $level) + ['arm' => $level === 'level-primary-4' ? $z : null, 'photo' => $this->photo()]);
        foreach (['cpk.head', 'karu.admin', 'cpk.teacher', 'hq.admin', 'kemis.agent'] as $refused) {
            $this->login($refused);
            $this->get('/configuration/ai')->assertForbidden();
            $this->post('/configuration/ai', ['action' => 'off'])->assertForbidden();
        }
        $this->login('cpk.head');
        $scan()->assertStatus(422)->assertJsonPath('errors.record.0', 'No AI service is switched on yet.');
        Http::assertNothingSent();

        $this->login('kemis.lead');
        $set = fn (array $d) => $this->from('/configuration/ai')->post('/configuration/ai', $d);
        $this->get('/configuration/ai')->assertOk()->assertSee('AI is off')->assertSee('Groq')->assertSee('Google Gemini')->assertSee('OpenAI');
        $set(['action' => 'use', 'code' => 'groq'])->assertSessionHasErrors();
        $set(['action' => 'save', 'code' => 'elsewhere', 'model' => 'x'])->assertSessionHasErrors();
        // The key is in .env. One sent to the page is ignored.
        config(['ai.providers.groq.key' => $secret]);
        $set(['action' => 'save', 'code' => 'groq', 'model' => 'reader-one', 'secret' => 'typed-into-the-page'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ai_providers')->where('code', 'groq')->value('secret'));
        $row = fn ($code = 'groq') => DB::table('ai_providers')->where('code', $code)->first();
        $this->assertStringNotContainsString($secret, json_encode($row()));
        $this->get('/configuration/ai')->assertSee('The key is in .env')->assertDontSee($secret)->assertDontSee('9876')->assertDontSee('name="secret"', false);
        $reply = 'I cannot see pictures.';
        $set(['action' => 'test', 'code' => 'groq'])->assertSessionHasErrors();
        $this->assertNull($row()->tested_at);
        $reply = 'The number is 4827.';
        $set(['action' => 'test', 'code' => 'groq'])->assertSessionHasNoErrors();
        $this->assertNotNull($row()->tested_at);
        $this->assertSame(['reader-one', 'reader-two'], json_decode($row()->models));
        $set(['action' => 'use', 'code' => 'groq'])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('audit_events')->where('details', 'like', "%$secret%")->exists());

        // Reading a page: the answer is tidied, doubtful cells are marked, and nobody is admitted.
        $this->login('cpk.head');
        $this->get('/learners/bulk')->assertOk()->assertSee('Read the names')->assertSee('sent to Groq');
        $people = DB::table('people')->count();
        $reply = "<think>{hmm}</think>Here:\n```json\n".json_encode(['rows' => [['first_name' => 'AMINA', 'middle_name' => '', 'surname' => 'SCANTEST', 'gender' => 'F', 'religion' => 'I', 'unsure' => ['surname', 'nonsense']],
            ['first_name' => 'John', 'middle_name' => 'Paul', 'surname' => 'Scantest', 'gender' => '?', 'religion' => 'Moslem'], ['first_name' => '', 'middle_name' => '', 'surname' => ''], 'junk']])."\n```";
        $rows = $scan()->assertOk()->json('rows');
        $this->assertCount(2, $rows);
        $this->assertSame(['first_name' => 'Amina', 'middle_name' => '', 'surname' => 'Scantest', 'gender' => 'gender-female', 'religion' => 'religion-islam', 'unsure' => ['surname']], $rows[0]);
        $this->assertSame(['', 'religion-islam', ['gender']], [$rows[1]['gender'], $rows[1]['religion'], $rows[1]['unsure']]);
        $this->assertSame($people, DB::table('people')->count());
        $this->assertFalse(DB::table('audit_events')->where('details', 'like', '%Scantest%')->exists(), 'Names read by AI are not written to the audit.');
        Http::assertSent(fn ($q) => $q->url() === 'https://api.groq.com/openai/v1/chat/completions' && $q->hasHeader('Authorization', "Bearer $secret") && $q['model'] === 'reader-one'
            && str_contains($q['messages'][0]['content'][0]['text'], 'F = Female') && ! str_contains($q->body(), 'Central Pilot'));
        // After checking, the officer admits through the same rules.
        $this->typed($this->target('NS-KRU-001', 'level-primary-4', ['arm' => $z]), [['line' => 1] + $rows[0], ['line' => 2, 'gender' => 'gender-male'] + $rows[1]], ['scanned' => 1])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->inClass('NS-KRU-001', 'Primary 4Z'));
        $this->assertTrue(DB::table('audit_events')->where('action', 'learner.bulk_admitted')->where('details', 'like', '%ai_scan%')->exists());
        $scan()->assertStatus(422); // the class now has learners
        // Failures are explained in plain words.
        foreach ([401 => 'refused the key', 404 => 'choose another model', 429 => 'reached its limit', 500 => 'not working'] as $status => $words) {
            $this->assertStringContainsString($words, $scan('level-primary-5')->assertStatus(422)->json('errors.ai.0'));
        }
        $status = 200;
        $reply = 'no list here';
        $scan('level-primary-5')->assertStatus(422);
        $this->postJson('/learners/bulk/scan', $this->target('NS-KRU-001', 'level-primary-5') + ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);

        // KEMIS changes to another service; only one is in use. Then AI is switched off.
        $this->login('kemis.lead');
        config(['ai.providers.openai.key' => 'sk-another-secret']);
        $set(['action' => 'save', 'code' => 'openai', 'model' => 'reader-two'])->assertSessionHasNoErrors();
        $set(['action' => 'use', 'code' => 'openai'])->assertSessionHasNoErrors();
        $this->assertSame(['openai'], DB::table('ai_providers')->where('active', 1)->pluck('code')->all());
        $reply = '{"rows":[{"first_name":"Ali","surname":"Two","gender":"M"}]}';
        $this->login('cpk.head');
        $scan('level-primary-5')->assertOk();
        Http::assertSent(fn ($q) => str_starts_with($q->url(), 'https://api.openai.com/v1/') && $q['model'] === 'reader-two');
        $this->login('kemis.lead');
        $set(['action' => 'off'])->assertSessionHasNoErrors();
        $this->assertNull(\App\Ai::active());
        $this->login('cpk.head');
        $scan('level-primary-5')->assertStatus(422);
    }
}
