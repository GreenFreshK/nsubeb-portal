<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class PhaseCTest extends \Illuminate\Foundation\Testing\TestCase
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

    public function test_counts_and_dates()
    {
        $this->actingAs($this->user('platform'));
        $a = $this->id('DEV-A1');
        $b = $this->id('DEV-B1');
        $e = app(\App\Education::class);
        $base = ['first_name' => 'Demo', 'surname' => 'FolioCheck', 'gender' => 'gender-female', 'birth' => '2017-01-01', 'starts' => '2025-01-01', 'enrolment' => 'enrolment-enrolled'];
        foreach ([1, 2, 3] as $i) {
            $id = $e->register('learner', $a, $base + ['admission' => 'QAFolio'.$i]);
        }
        $e->history('enrolments', $id, $b, ['starts' => '2026-01-01', 'enrolment' => $this->id('enrolment-enrolled', 'catalog'), 'admission' => 'QAFolioNew']);
        $s = ['first_name' => 'Test', 'surname' => 'FolioCheck', 'birth' => '1980-01-01', 'gender' => 'gender-female', 'starts' => '2025-01-01', 'appointed' => '2024-12-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching', 'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher'];
        foreach ([1, 2] as $i) {
            $staff = $e->register('staff', $a, $s + ['official' => 'QAFolio'.$i]);
        }
        DB::table('appointments')->where('person_id', $staff)->update(['expires' => '2025-12-01']);
        $e->history('postings', $staff, $b, ['starts' => '2026-01-01', 'posting' => $this->id('posting-initial', 'catalog')]);
        foreach (['platform', 'school'] as $actor) {
            $this->flushSession()->actingAs($this->user($actor));
            foreach (['staff' => 2, 'learner' => 3] as $kind => $n) {
                $url = "/registry/$kind?unit=$a&q=FolioCheck";
                foreach (['&as_of=2025-05-05' => $n, '' => $n - 1] as $query => $expected) {
                    $v = $this->get($url.$query)->assertOk();
                    $stats = $v->viewData('stats');
                    $this->assertEquals($expected, $stats['Total']);
                    $this->assertEquals($expected, $stats['Active']);
                    $this->assertEquals($expected, $stats['LGEA']->sum());
                    $this->assertEquals($expected, count($v->viewData('rows')));
                    foreach ($kind === 'staff' ? ['a.group_id', 'a.category', 'a.work'] : ['p.gender', 'h.enrolment'] as $field) {
                        $this->assertEquals($expected, $stats[$field]->sum());
                    }
                }
            }
        }
        $this->flushSession()->actingAs($this->user('platform'));
        foreach (['staff', 'school', 'learner'] as $kind) {
            $base = "/registry/$kind?as_of=2025-05-05&unit=$a".($kind === 'school' ? '' : '&q=FolioCheck');
            $this->get($base)->assertOk();
            foreach (\App\RegistryReports::options($kind) as $k => $title) {
                $bytes = $this->get($base.'&export=xlsx&report='.$k)->assertOk()->streamedContent();
                $pdf = $this->get($base.'&export=pdf&report='.$k)->assertOk()->getContent();
                $path = storage_path('app/private/dated-'.$kind.'-'.$k);
                file_put_contents($path.'.xlsx', $bytes);
                file_put_contents($path.'.pdf', $pdf);
                $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path.'.xlsx');
                $data = $book->getSheetByName('Register')->toArray();
                $meta = $book->getSheetByName('Report')->toArray()[1];
                $this->assertStringContainsString('2025-05-05', $meta[1]);
                $this->assertSame(0, proc_close(proc_open(['pdftotext.exe', '-layout', $path.'.pdf', $path.'.txt'], [], $pipes)));
                $text = preg_replace('/\s+/', ' ', file_get_contents($path.'.txt'));
                $this->assertStringContainsString('Rows / '.$meta[2], $text);
                $this->assertStringContainsString('2025-05-05', $text);
                if ($k === 'units') {
                    $this->assertSame('DEV-A1', $data[1][0]);
                    $this->assertEquals(2, $data[1][3]);
                    $this->assertStringContainsString('DEV-A1', $text);
                }
                if (in_array($k, ['appointments', 'postings', 'register']) && $kind !== 'school') {
                    $this->assertEquals($kind === 'staff' ? 2 : 3, $meta[2]);
                    foreach (array_slice($data, 1) as $record) {
                        $this->assertStringContainsString($record[0], $text);
                    }
                }
            }
        }
    }

    public function test_import_controls()
    {
        $this->actingAs($this->user('platform'));
        $hq = $this->id('HQ');
        $u = $this->id('DEV-A1');
        $p = ['unit' => $hq, 'effective' => today()->toDateString(), 'amount' => 0, 'locked' => 1];
        $this->post('/scope', $p + ['policy' => 'column_learner:surname'])->assertStatus(422);
        $this->post('/scope', $p + ['policy' => 'column_learner:emergency'])->assertRedirect()->assertSessionHasNoErrors();
        $s = app(\App\Http\Sheets::class);
        $cols = $s->columns('learner');
        $this->assertNotContains('emergency', $cols);
        $this->assertContains('admission', $cols);
        $d = ['unit_code' => 'DEV-A1', 'first_name' => 'Policy', 'surname' => 'Test', 'gender' => 'gender-female', 'birth' => '2017-01-01', 'starts' => '2025-01-01', 'enrolment' => 'enrolment-enrolled', 'admission' => 'QA-policy'];
        $rows = [array_map(fn ($k) => $d[$k] ?? null, $cols)];
        [$errors,$v] = $s->previewRows($rows, $cols, 'learner');
        $this->assertEmpty($errors);
        $this->post('/scope', ['policy' => 'import_reject_repeated_keys', 'amount' => 1] + $p)->assertSessionHasNoErrors();
        [$issues] = $s->previewRows([$rows[0], $rows[0]], $cols, 'learner');
        $this->assertStringContainsString('Repeated workbook identity', $issues[0][1]);
        $this->post('/scope', ['unit' => $u, 'locked' => 0, 'policy' => 'allow_learner'] + $p)->assertRedirect()->assertSessionHasNoErrors();
        try {
            $s->executeRows($cols, $rows, 'learner', $v);
            $this->fail();
        } catch (\Illuminate\Validation\ValidationException $x) {
            $this->assertStringContainsString('disabled', $x->getMessage());
        }
        $this->assertDatabaseMissing('enrolments', ['admission' => 'QA-policy']);
        $this->flushSession()->actingAs($this->user('school'));
        $this->post('/scope', $p + ['policy' => 'allow_staff'])->assertForbidden();
    }

    public function test_scheduling()
    {
        $actor = $this->user('platform');
        $this->actingAs($actor);
        $a = $this->id('DEV-A1');
        $b = DB::table('units')->find($this->id('DEV-B1'))->parent_id;
        $d = ['unit_id' => $a, 'parent_id' => $b, 'move' => 'plan', 'reason' => 'QA change', 'effective' => today()->addDay()->toDateString()];
        $this->get('/scope')->assertOk()->assertSee('Scheduled changes');
        $this->post('/scope', ['parent_id' => $a] + $d)->assertSessionHasErrors();
        $this->post('/scope', $d)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('planned_moves')->latest('id')->value('id');
        $this->post('/scope', $d)->assertSessionHasErrors();
        $approve = ['move_id' => $id, 'move' => 'approve'];
        $this->post('/scope', $approve)->assertForbidden();
        $other = User::factory()->create()->refresh();
        DB::table('assignments')->insert(['user_id' => $other->id, 'unit_id' => $this->id('HQ'), 'role_id' => DB::table('assignments')->where('user_id', $actor->id)->value('role_id')]);
        $this->flushSession()->actingAs($other);
        $this->post('/scope', $approve)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(\App\PlannedMove::run($id));
        $prior = today()->toDateString();
        $area = $this->user('area');
        $allowed = fn () => app(\App\Registry::class)->units($area, 'school.view')->where('units.id', $a)->exists();
        $this->assertTrue($allowed());
        $this->travel(2)->days();
        $this->assertTrue(\App\PlannedMove::run($id));
        $this->assertFalse(\App\PlannedMove::run($id));
        $this->assertDatabaseHas('units', ['id' => $a, 'parent_id' => $b]);
        $this->assertDatabaseHas('unit_history', ['unit_id' => $a, 'parent_id' => $b, 'reason' => 'QA change']);
        $this->assertFalse($allowed());
        $this->assertSame($this->id('DEV-A'), \App\History::area(\App\History::tree($prior), $a));
        $this->assertSame($b, \App\History::area(\App\History::tree(), $a));
        $this->flushSession()->actingAs($area);
        $this->get('/registry/school?unit='.$a.'&as_of='.$prior.'&export=xlsx')->assertForbidden();
        $this->travelBack();
    }

    public function test_school_versions()
    {
        $this->actingAs($this->user('platform'));
        $a = $this->id('DEV-A1');
        $old = DB::table('classifications')->find(DB::table('units')->find($a)->classification_id);
        $d = ['name' => 'Folio school type', 'code' => 'folio_school_type', 'position' => 1, 'type' => 'classification', 'active' => 1];
        $this->post('/registry/configuration', $d)->assertSessionHasNoErrors();
        $new = $this->id($d['code'], 'classifications');
        $this->post('/registry/school/'.$a, ['action' => 'profile', 'classification_id' => $new, 'operation' => 'operation-open'])->assertSessionHasNoErrors()->assertRedirect();
        $first = today()->toDateString();
        $this->travel(2)->days();
        $this->post('/registry/school/'.$a, ['action' => 'profile', 'classification_id' => $old->id, 'operation' => 'operation-closed'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/registry/configuration', ['id' => $new, 'name' => 'Updated school type', 'active' => 0] + $d)->assertSessionHasNoErrors();
        $url = "/registry/school?unit=$a";
        $this->assertEquals(0, $this->get($url)->assertOk()->viewData('stats')['Operational']);
        $this->assertEquals(1, $this->get($url.'&as_of='.$first)->assertOk()->viewData('stats')['Operational']);
        $path = storage_path('app/private/dated-classification-check.xlsx');
        file_put_contents($path, $this->get($url.'&as_of='.$first.'&report=classification&export=xlsx')->assertOk()->streamedContent());
        $row = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheetByName('Register')->toArray()[1];
        $this->assertEquals([$d['code'], $d['name'], 1], $row);
        $this->travelBack();
    }

    public function test_library()
    {
        $this->actingAs($this->user('platform'));
        $hq = $this->id('HQ');
        $a = $this->id('DEV-A1');
        $b = $this->id('DEV-B1');
        foreach (['template_group', 'template_category'] as $type) {
            $d = ['name' => 'Folio '.$type, 'code' => 'folio_'.$type, 'active' => 1, 'type' => $type, 'position' => 0];
            if (isset($cat)) {
                $d['parent_id'] = $cat;
            }
            $this->post('/registry/configuration', $d)->assertSessionHasNoErrors()->assertRedirect();
            $cat = $this->id($d['code'], 'catalog');
        }
        $d = ['action' => 'draft', 'code' => 'folio', 'unit' => $hq, 'category' => $cat, 'delay' => 0, 'title' => 'Folio', 'body' => 'For {unit}', 'footer' => 'End', 'fields' => [['section' => 'Meeting', 'type' => 'date', 'label' => 'Day', 'required' => 1, 'position' => 1]]];
        $this->post('/library', $d)->assertSessionHasNoErrors()->assertRedirect();
        $id = DB::table('print_versions')->latest('id')->value('id');
        $this->post('/library', ['action' => 'publish', 'id' => $id, 'unit' => $hq])->assertRedirect();
        $issue = ['action' => 'issue', 'id' => $id, 'unit' => $a];
        $this->post('/library', $issue)->assertSessionHasErrors();
        $this->post('/library', $issue + ['answer' => ['2026-01-01']])->assertSessionHasNoErrors();
        $this->post('/library', ['action' => 'copy', 'code' => 'folio-copy', 'unit' => $hq, 'id' => $id])->assertRedirect();
        $this->assertDatabaseHas('print_versions', ['code' => 'folio-copy', 'state' => 'draft']);
        $this->get('/library?unit='.$a)->assertSee('2026-01-01')->assertSee('Meeting');
        $notice = ['event' => 'transfer.request', 'code' => 'mailtest', 'category' => DB::table('catalog')->where('type', 'notice_category')->value('id'), 'role_id' => $this->id('school-administrator', 'roles'), 'body' => 'Alert {reference}'] + $d;
        $this->post('/library', $notice)->assertSessionHasNoErrors();
        $ver = DB::table('print_versions')->latest('id')->value('id');
        $this->post('/library', ['action' => 'publish', 'id' => $ver, 'unit' => $hq])->assertRedirect();
        \App\Library::send('transfer.request', $a, 'AlphaQA');
        \App\Library::send('transfer.request', $b, 'BravoQA');
        $this->get('/library?unit='.$a)->assertDontSee('AlphaQA');
        $this->flushSession()->actingAs($this->user('school'));
        $this->get('/library?unit='.$a)->assertSee('AlphaQA')->assertDontSee('BravoQA')->assertDontSee('Meeting');
        $this->get('/library?unit='.$b)->assertForbidden();
        $this->post('/library', ['unit' => $a, 'action' => 'preferences', 'mute' => ['transfer.request']])->assertRedirect();
        $this->get('/library?unit='.$a)->assertDontSee('AlphaQA');
    }

    public function test_independent_school_population()
    {
        $this->actingAs($this->user('platform'));
        $area = $this->id('DEV-A');
        $a = DB::table('units')->insertGetId(['code' => 'COUNTQA', 'name' => 'Counting QA', 'parent_id' => $area, 'kind' => 'school', 'classification_id' => $this->id('primary', 'classifications'), 'lga_id' => $this->id('lafia', 'lgas')]);
        $unit = $this->id('DEV-A1');
        $ref = fn ($s) => $this->id($s, 'catalog');
        $e = app(\App\Education::class);
        DB::table('school_profiles')->insert(['unit_id' => $a, 'operation' => $ref('operation-open')]);
        $view = fn ($kind) => $this->get("/registry/$kind?unit=$a")->assertOk()->viewData('stats');
        $this->assertSame(0, $view('staff')['Total']);
        $this->assertSame('Unavailable', $view('school')['Learners per teacher']);
        foreach (['group', 'category', 'category'] as $i => $type) {
            $d = ['name' => 'Folio QA '.$i, 'type' => $type, 'code' => 'folio_qa_'.$i, 'active' => 1, 'position' => 5];
            if ($i) {
                $d['parent_id'] = $ref('folio_qa_'.($i - 1));
            }
            $this->post('/registry/configuration', $d)->assertSessionHasNoErrors();
        }
        $s = ['first_name' => 'Test', 'surname' => 'Counting', 'birth' => '1980-01-01', 'gender' => 'gender-female', 'starts' => '2026-01-01', 'appointed' => '2024-12-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'folio_qa_2', 'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher'];
        $ids = [];
        foreach ([['expires' => today()->addDays(4)->toDateString()], ['expires' => '2026-05-01'], ['work' => 'work-non-teaching']] as $i => $changes) {
            $ids[] = $e->register('staff', $a, $changes + ['official' => 'CountQA'.$i] + $s);
        }
        DB::table('secondary_postings')->insert(['person_id' => $ids[0], 'unit_id' => $unit, 'posting' => $ref('posting-initial'), 'starts' => '2026-02-01', 'ends' => '2026-11-01', 'officer' => auth()->id(), 'reason' => 'QA']);
        foreach (['One', 'Two'] as $course) {
            DB::table('qualifications')->insert(['person_id' => $ids[0], 'award' => $ref('qualification-degree'), 'institution' => 'Example', 'course' => $course, 'year' => 2020]);
        }
        $this->post('/registry/configuration', ['type' => 'session', 'code' => 'countyear', 'name' => 'Count year', 'active' => 1, 'eligible' => 1, 'position' => 0, 'starts' => '2026-01-01', 'ends' => '2026-12-31'])->assertSessionHasNoErrors();
        $class = DB::table('class_groups')->insertGetId(['unit_id' => $a, 'name' => 'Count class', 'level' => $ref('level-primary-1'), 'session' => $ref('countyear')]);
        foreach (range(1, 5) as $i) {
            $info = ['first_name' => 'Synthetic', 'surname' => 'Counting', 'gender' => 'gender-female', 'birth' => '2017-01-01', 'starts' => '2026-01-01', 'enrolment' => $i === 5 ? 'enrolment-withdrawn' : 'enrolment-enrolled', 'admission' => 'CountL'.$i];
            if ($i <= 3) {
                $info['class_id'] = $class;
            }
            $l = $e->register('learner', $a, $info);
        }
        foreach ([$ids[0], $l] as $id) {
            DB::table('movements')->insert(['person_id' => $id, 'source' => $unit, 'destination' => $a, 'reason' => DB::table('catalog')->whereType('reason')->value('id'), 'effective' => today(), 'stage' => 'completed', 'requested_by' => auth()->id(), 'pending' => null, 'policy' => '{}', 'created_at' => now()]);
        }
        $local = User::factory()->create()->refresh();
        DB::table('assignments')->insert(['user_id' => $local->id, 'unit_id' => $a, 'role_id' => $this->id('school-administrator', 'roles')]);
        foreach (['platform', 'hq', 'area', 'local'] as $alias) {
            $this->flushSession()->actingAs($alias === 'local' ? $local : $this->user($alias));
            $schools = $view('school');
            $staff = $view('staff');
            $kids = $view('learner');
            foreach (['Total' => 1, 'Operational' => 1, 'Unknown status' => 0, 'Teaching staff' => 1, 'Active learners' => 4, 'Learners per teacher' => 4] as $k => $n) {
                $this->assertEquals($n, $schools[$k], $alias.$k);
            }
            foreach (['Total' => 3, 'Active' => 2, 'Expiring' => 1, 'Transfers' => 1] as $k => $n) {
                $this->assertEquals($n, $staff[$k], $k);
            }
            foreach (['Total' => 5, 'Active' => 4, 'Without class' => 2, 'Transfers' => 1] as $k => $n) {
                $this->assertEquals($n, $kids[$k], $k);
            }
            $this->assertEquals(1, $staff['Qualifications']->sum());
            $this->assertEquals(3, $staff['a.group_id'][$ref('folio_qa_0')]);
            $this->assertEquals(3, $staff['a.category'][$ref('folio_qa_2')]);
            $this->assertEquals(2, $staff['a.work'][$ref('work-teaching')]);
            $this->assertEquals(1, $staff['a.work'][$ref('work-non-teaching')]);
            $this->assertEquals(3, $kids['Education levels']->sum());
            $this->assertEquals(3, $kids['Classes'][$class]);
            $this->assertEquals(5, $kids['LGEA'][$area]);
            $this->assertEquals(5, $kids['p.gender'][$ref('gender-female')]);
        }
    }
}
