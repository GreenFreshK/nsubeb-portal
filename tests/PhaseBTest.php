<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PhaseBTest extends \Illuminate\Foundation\Testing\TestCase
{
    use OpensLearnerImports;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir');
        if ($db->db !== 'nsubebtest' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            throw new \RuntimeException('Tests run only on nsubebtest. Refusing to run against '.$db->db.'.');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->openLearnerImports();

    }

    private function user($alias)
    {
        return User::whereEmail($alias.'@example.invalid')->firstOrFail();
    }

    private function id($code, $table = 'units')
    {
        return DB::table($table)->where('code', $code)->firstOrFail()->id;
    }

    public function test_definitions()
    {
        $this->actingAs($this->user('platform'));
        $hq = $this->id('HQ');
        $u = $this->id('DEV-A1');
        $data = ['unit' => $hq, 'action' => 'draft', 'code' => 'school-letter', 'title' => 'School letter', 'body' => 'Record {unit}', 'category' => DB::table('catalog')->where('type', 'template_category')->value('id'), 'delay' => 0];
        $this->get('/library')->assertOk();
        $this->post('/library', $data)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('print_versions')->latest('id')->value('id');
        $this->post('/library', ['unit' => $hq, 'action' => 'publish', 'id' => $id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/library', ['unit' => $u, 'action' => 'issue', 'id' => $id])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/library?unit='.$u)->assertSee('Record Demo School A1');
        $this->post('/library', ['body' => 'Replacement {unit}'] + $data)->assertSessionHasNoErrors();
        $new = DB::table('print_versions')->latest('id')->value('id');
        $this->post('/library', ['unit' => $hq, 'action' => 'publish', 'id' => $new])->assertRedirect();
        $this->assertDatabaseHas('print_versions', ['id' => $id, 'state' => 'superseded']);
        $this->assertDatabaseHas('issued_forms', ['unit_id' => $u, 'version_id' => $id]);
        $this->get('/library?unit='.$u)->assertSee('Record Demo School A1');
        $this->post('/library', ['unit' => $u, 'action' => 'issue', 'id' => $id])->assertForbidden();
        $this->post('/library', ['body' => '{{php}}'] + $data)->assertSessionHasErrors();
        $this->flushSession();
        $this->post('/library', ['code' => 'notice', 'event' => 'transfer.request', 'category' => DB::table('catalog')->where('type', 'notice_category')->value('id'), 'role_id' => $this->id('school-administrator', 'roles')] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/library', ['unit' => $hq, 'action' => 'publish', 'id' => DB::table('print_versions')->latest('id')->value('id')]);
        \App\Library::send('transfer.request', $u, 'Synthetic');
        $this->flushSession()->actingAs($this->user('school'));
        $this->get('/library?unit='.$u)->assertSee('School letter');
        $this->post('/library', $data)->assertForbidden();
    }

    public function test_report_contents()
    {
        $this->actingAs($this->user('platform'));
        foreach (['staff', 'school', 'learner'] as $k) {
            foreach (\App\RegistryReports::options($k) as $key => $caption) {
                $base = '/registry/'.$k.'?q='.($k === 'school' ? 'Demo' : 'Synthetic').'&report='.$key;
                $path = storage_path('app/private/check-'.$k.'-'.$key);
                file_put_contents($path.'.xlsx', $this->get($base.'&export=xlsx')->assertOk()->streamedContent());
                $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path.'.xlsx');
                $info = $book->getSheetByName('Report')->toArray()[1];
                $rows = $book->getSheetByName('Register')->toArray();
                $this->assertSame(max(1, (int) $info[2]), count($rows) - 1);
                $this->assertStringContainsString($key === 'register' ? 'register' : $caption, $info[1]);
                file_put_contents($path.'.pdf', $this->get($base.'&export=pdf')->assertOk()->getContent());
                $proc = proc_open(['pdftotext.exe', '-layout', $path.'.pdf', $path.'.txt'], [], $pipes);
                $this->assertSame(0, proc_close($proc));
                $pdf = preg_replace('/\s+/', ' ', file_get_contents($path.'.txt'));
                foreach ([$info[0], $info[1], 'Rows / '.$info[2], 'Page 1 of', $rows[0][0], $rows[1][0]] as $item) {
                    $this->assertStringContainsString((string) $item, $pdf, $k.' '.$key);
                }
                $this->assertStringNotContainsString('Emergency contact', $pdf);
            }
        }
    }

    public function test_history()
    {
        $this->actingAs($this->user('platform'));
        $a = $this->id('DEV-A1');
        $b = $this->id('DEV-B1');
        $e = app(\App\Education::class);
        $id = $e->register('learner', $a, ['first_name' => 'Historic', 'surname' => 'TransferQA', 'gender' => 'gender-female', 'birth' => '2017-01-01', 'starts' => '2025-01-01', 'enrolment' => 'enrolment-enrolled', 'admission' => 'OldQA']);
        $e->history('enrolments', $id, $b, ['starts' => '2026-01-01', 'enrolment' => $this->id('enrolment-enrolled', 'catalog'), 'admission' => 'NewQA']);
        $this->flushSession()->actingAs($this->user('school'));
        $url = '/registry/learner?export=xlsx&q=TransferQA&as_of=';
        foreach (['2025-04-05' => 'Historic', '2026-04-05' => 'No matching records'] as $date => $expect) {
            $path = storage_path('app/private/dated.xlsx');
            file_put_contents($path, $this->get($url.$date)->assertOk()->streamedContent());
            $this->assertStringContainsString($expect, json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0)->toArray()));
        }
    }

    public function test_content_only_and_formula()
    {
        $u = User::factory()->create()->refresh();
        $this->actingAs($u);
        $this->get('/registry/staff')->assertForbidden();
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => $this->id('content-manager', 'roles'), 'unit_id' => $this->id('HQ')]);
        $this->get('/admin/website')->assertOk();
        foreach (['/registry/staff', '/registry/learner', '/registry/staff?export=xlsx', '/scope', '/sheets/staff'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/library', ['action' => 'draft', 'unit' => $this->id('HQ')])->assertForbidden();
        $this->flushSession()->actingAs($this->user('platform'));
        $this->post('/units', ['name' => '=FormulaTest', 'code' => 'FMLTEST', 'kind' => 'school', 'parent_id' => $this->id('DEV-A'), 'classification_id' => $this->id('primary', 'classifications'), 'lga_id' => $this->id('lafia', 'lgas')])->assertRedirect();
        $res = $this->get('/registry/school?q=FormulaTest&export=xlsx')->assertOk();
        $file = storage_path('app/private/formula.xlsx');
        file_put_contents($file, $res->streamedContent());
        $cell = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0)->getCell('B2');
        $this->assertSame('s', $cell->getDataType());
        $this->assertSame('=FormulaTest', $cell->getValue());
    }

    public function test_validation_interruption()
    {
        $s = app(\App\Http\Sheets::class);
        $f = tempnam(storage_path('framework'), 'zip');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx(new \PhpOffice\PhpSpreadsheet\Spreadsheet))->save($f);
            $n = DB::table('import_batches')->count();
            $s->validationProbe = fn () => throw new \RuntimeException('interrupted');
            try {
                (new \ReflectionMethod($s, 'read'))->invoke($s, new \Illuminate\Http\UploadedFile($f, 'test.xlsx', null, null, true), []);
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('interrupted', $e->getMessage());
            }
            $this->assertSame($n, DB::table('import_batches')->count());
        } finally {
            unlink($f);
        }
    }

    public function test_recovery()
    {
        $user = $this->user('school');
        $this->actingAs($user);
        $queue = app(\App\ImportQueue::class);
        $cols = app(\App\Http\Sheets::class)->columns('learner');
        $make = function ($n) use ($cols, $user) {
            $rows = [];
            $id = (string) \Illuminate\Support\Str::uuid();
            for ($i = 1; $i <= $n; $i++) {
                $d = ['unit_code' => 'DEV-A1', 'first_name' => 'Batchfolio', 'surname' => 'QA', 'admission' => 'TESTB'.$i, 'gender' => 'gender-male', 'birth' => '2018-01-01', 'starts' => '2026-01-01', 'enrolment' => 'enrolment-enrolled'];
                $rows[] = array_map(fn ($k) => $d[$k] ?? null, $cols);
            }
            DB::table('import_batches')->insert(['id' => $id, 'kind' => 'learner', 'user_id' => $user->id, 'state' => 'validating', 'count' => $n, 'payload' => encrypt([$cols, $rows, [], []]), 'expires_at' => now()->addHour(), 'created_at' => now()]);

            return $id;
        };
        $id = $make(101);
        $b = fn () => DB::table('import_batches')->find($id);
        $interrupt = fn ($target) => function ($point) use ($target) {
            if ($target === $point) {
                throw new \RuntimeException('controlled');
            }
        };
        $this->assertFalse($queue->step($id, $interrupt('preview')));
        $this->assertSame('validating', $b()->state);
        $this->assertTrue($queue->step($id));
        $this->post('/sheets/learner/'.$id)->assertRedirect('/imports/'.$id);
        $this->post('/sheets/learner/'.$id)->assertStatus(409);
        foreach (['start', 'row', 'transaction', 'status'] as $point) {
            $this->assertFalse($queue->step($id, $interrupt($point)));
            $this->assertSame(0, $b()->progress);
            $this->assertDatabaseMissing('enrolments', ['admission' => 'TESTB1']);
            $this->post('/imports/'.$id, ['action' => 'retry'])->assertRedirect();
        }
        $this->assertTrue($queue->step($id));
        $this->assertSame(100, $b()->progress);
        DB::table('assignments')->where('user_id', $user->id)->update(['revoked_at' => now()]);
        $this->assertFalse($queue->step($id));
        $this->assertSame(100, $b()->progress);
        DB::table('assignments')->where('user_id', $user->id)->update(['revoked_at' => null]);
        $this->post('/imports/'.$id, ['action' => 'retry'])->assertRedirect();
        $this->assertFalse($queue->step($id, $interrupt('status')));
        $this->assertDatabaseMissing('enrolments', ['admission' => 'TESTB101']);
        $this->post('/imports/'.$id, ['action' => 'retry'])->assertRedirect();
        $this->assertTrue($queue->step($id));
        $this->assertSame(101, $b()->progress);
        $this->assertFalse($queue->step($id));
        $this->assertEquals(101, DB::table('enrolments')->where('admission', 'like', 'TESTB%')->count());
        $this->assertTrue($queue->step($make(2)));
        $this->get('/imports/'.$id)->assertOk()->assertSee('Completed');
        $this->flushSession()->actingAs($this->user('platform'));
        $path = storage_path('app/private/multiple');
        file_put_contents($path.'.pdf', $this->get('/registry/learner?q=Batchfolio&export=pdf')->assertOk()->getContent());
        $proc = proc_open(['pdftotext.exe', '-layout', $path.'.pdf', $path.'.txt'], [], $pipes);
        $this->assertSame(0, proc_close($proc));
        $text = preg_replace('/\s+/', ' ', file_get_contents($path.'.txt'));
        $this->assertStringContainsString('Page 2 of', $text);
        $this->assertStringContainsString('Rows / 101', $text);
    }

    public function test_dashboard_and_fields()
    {
        $this->actingAs($this->user('platform'));
        $unit = $this->id('DEV-A1');
        $field = ['type' => 'learner_field', 'position' => 1, 'name' => 'Learning media', 'code' => 'medium', 'format' => 'multiple', 'choices' => 'Audio,Paper', 'scope_id' => $unit, 'mandatory' => 1, 'active' => 1, 'confidential' => 1];
        $this->post('/registry/configuration', $field)->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/registry/learner')->assertOk()->assertSee('Learning media');
        $d = ['unit' => $unit, 'first_name' => 'Test', 'surname' => 'RatioFixture', 'gender' => 'gender-male', 'birth' => '2018-01-01', 'enrolment' => 'enrolment-enrolled', 'starts' => '2026-01-01', 'admission' => 'RatioTest'];
        $this->post('/registry/learner', $d + ['x_medium' => ['Invalid']])->assertSessionHasErrors();
        $this->flushSession();
        $this->post('/registry/learner', $d + ['x_medium' => ['Audio', 'Paper']])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('people')->where('surname', 'RatioFixture')->value('id');
        $this->post('/registry/configuration', ['active' => 0, 'id' => $this->id('medium', 'catalog')] + $field)->assertRedirect();
        $this->get('/registry/learner/'.$id)->assertSee('Audio|Paper');
        $stats = $this->get('/registry/learner?unit='.$unit.'&q=RatioFixture')->assertOk()->viewData('stats');
        $this->assertEquals(1, $stats['Active']);
        $this->assertEquals(1, $stats['Total']);
        $stats = $this->get('/registry/school?unit='.$unit)->assertOk()->viewData('stats');
        $this->assertEquals(1, $stats['Total']);
        $this->assertEquals($stats['Teaching staff'] ? round($stats['Active learners'] / $stats['Teaching staff'], 2) : 'Unavailable', $stats['Learners per teacher']);
    }

    public function test_inheritance_and_tree()
    {
        $this->actingAs($this->user('platform'));
        $hq = $this->id('HQ');
        $area = $this->id('DEV-A');
        $school = $this->id('DEV-A1');
        $this->get('/scope')->assertOk();
        $d = ['policy' => 'directory_rows', 'amount' => 17, 'effective' => date('Y-m-d')];
        $this->post('/scope', ['unit' => $area] + $d)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(17, \App\Scope::resolve($school, 'directory_rows')->amount);
        $this->post('/scope', ['unit' => $hq, 'locked' => 1, 'amount' => 9] + $d)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/registry/configuration', ['type' => 'org', 'name' => 'Satellite', 'code' => 'satellite', 'active' => 1, 'position' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $sub = $this->id('satellite', 'catalog');
        $this->post('/scope', ['action' => 'edge', 'parent' => 'lgea', 'child' => 'org-'.$sub, 'active' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $data = ['name' => 'Satellite', 'code' => 'SAT', 'kind' => 'unit', 'subtype_id' => $sub];
        $this->post('/units', ['parent_id' => $hq] + $data)->assertStatus(422);
        $this->post('/units', ['parent_id' => $area] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('units', ['code' => 'SAT']);
        $this->flushSession()->actingAs($this->user('school'));
        $this->assertEquals(9, \App\Scope::resolve($school, 'directory_rows')->amount);
        $this->post('/scope', ['unit' => $school] + $d)->assertForbidden();
        $this->post('/scope', ['unit' => $hq] + $d)->assertForbidden();
    }
}
