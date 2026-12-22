<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RegistryTest extends \Illuminate\Foundation\Testing\TestCase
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

    public function test_all_supported_reports(): void
    {
        $this->loginAs('platform');
        foreach (['staff', 'learner', 'school'] as $kind) {
            foreach (\App\RegistryReports::options($kind) as $key => $name) {
                $url = '/registry/'.$kind.'?export=xlsx&report='.$key;
                if ($kind === 'learner' && app(\App\Education::class)->people('learner')->count() > 5000) {
                    if ($key === 'register') {
                        $this->getJson($url)->assertStatus(422);
                    }
                    $url .= '&q=Synthetic';
                }
                $this->get($url)->assertOk()->assertDownload($kind.'.xlsx');
            }
        }
    }

    public function test_secondary_posting_evidence_and_reseeding(): void
    {
        $this->loginAs('platform');
        $cfg = '/registry/configuration';
        $this->post($cfg, ['type' => 'document', 'code' => 'consent', 'name' => 'Transfer evidence', 'position' => 1, 'active' => 1, 'mandatory' => 1, 'applies_to' => 'staff'])->assertSessionHasNoErrors();
        $this->post($cfg, ['type' => 'group', 'code' => 'group-temporary', 'id' => $this->id('group-temporary', 'catalog'), 'name' => 'Practice term staff', 'position' => 4, 'active' => 1])->assertSessionHasNoErrors();
        (new \Database\Seeders\EducationSeeder)->run();
        $this->assertDatabaseHas('catalog', ['code' => 'group-temporary', 'name' => 'Practice term staff']);
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $url = '/registry/staff/'.DB::table('people')->where('official', 'test-only')->value('id');
        $this->get($url)->assertSee('Transfer evidence');
        $extra = ['action' => 'secondary', 'unit_id' => $this->id('DEV-D'), 'posting' => 'posting-initial', 'starts' => '2026-04-01', 'ends' => '2026-06-01', 'reason' => 'Temporary cover'];
        $this->post($url, $extra)->assertSessionHasNoErrors();
        $this->post($url, $extra)->assertSessionHasErrors();
        $this->post($url, ['action' => 'transfer', 'destination' => $this->id('DEV-B1'), 'reason' => 'reason-relocation', 'effective' => '2026-05-01'])->assertSessionHasErrors();
    }

    public function test_session_transition_and_progression(): void
    {
        $this->loginAs('platform');
        $school = $this->id('DEV-A1');
        $u = '/registry/school/'.$school;
        foreach ([2024, 2025] as $i => $year) {
            $code = "practice-$year";
            $this->post('/registry/configuration', ['type' => 'session', 'code' => $code, 'name' => "Academic $year", 'position' => $i, 'active' => 1, 'eligible' => 1, 'starts' => "$year-01-01", 'ends' => "$year-12-31"])->assertSessionHasNoErrors();
            $this->post($u, ['action' => 'class', 'session' => $code, 'name' => "Test $year", 'level' => 'level-primary-'.($i + 1)])->assertSessionHasNoErrors();
            $classes[] = DB::table('class_groups')->where('name', "Test $year")->value('id');
            if (! $i) {
                $this->post('/registry/learner', ['unit' => $school, 'first_name' => 'Test', 'surname' => 'Class', 'birth' => '2016-01-01', 'gender' => 'gender-female', 'enrolment' => 'enrolment-enrolled', 'admission' => 'TRANSITION-QA', 'starts' => '2024-01-02', 'class_id' => $classes[0]])->assertSessionHasNoErrors();
            }
        }
        $this->assertDatabaseHas('catalog', ['code' => 'practice-2024', 'eligible' => 0]);
        $this->assertDatabaseHas('placements', ['class_id' => $classes[0], 'current' => 1]);
        $this->post('/registry/configuration', ['type' => 'progression', 'code' => 'qa-promote', 'name' => 'Advance', 'parent_id' => $this->id('level-primary-1', 'catalog'), 'target_id' => $this->id('level-primary-2', 'catalog'), 'position' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $id = DB::table('enrolments')->where('admission', 'TRANSITION-QA')->value('person_id');
        $placement = ['action' => 'placement', 'starts' => '2025-01-02', 'class_id' => $classes[1], 'reason' => 'Promotion'];
        $this->post('/registry/learner/'.$id, $placement)->assertSessionHasErrors();
        $this->post('/registry/learner/'.$id, ['progression' => 'qa-promote'] + $placement)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('placements', ['class_id' => $classes[0], 'ends' => '2025-01-02']);
        $this->assertDatabaseHas('placements', ['class_id' => $classes[1], 'current' => 1]);
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $staff = DB::table('people')->where('official', 'test-only')->value('id');
        $this->post('/registry/staff/'.$staff, ['action' => 'teaching', 'class_id' => $classes[1], 'subject' => 'subject-english'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('teaching', ['person_id' => $staff, 'class_id' => $classes[1]]);
    }

    public function test_role_lifecycle_and_external_reference(): void
    {
        $this->loginAs('platform');
        $this->post('/access/role', ['name' => 'Temporary QA role', 'code' => 'qa-role'])->assertSessionHasNoErrors();
        $role = $this->id('qa-role', 'roles');
        $this->post('/access/role', ['name' => 'Revised QA role', 'id' => $role, 'active' => 0, 'position' => 9])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['code' => 'qa-role', 'name' => 'Revised QA role', 'active' => 0]);
        $this->post('/access/assignment', ['role_id' => $role, 'unit_id' => $this->id('DEV-A1'), 'user_id' => $this->user('teacher')->id, 'operation' => 'grant'])->assertForbidden();
        $this->post('/registry/configuration', ['type' => 'issuer', 'name' => 'Academic board', 'code' => 'academic-board', 'active' => 1, 'position' => 1])->assertSessionHasNoErrors();
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $url = '/registry/staff/'.DB::table('people')->where('official', 'test-only')->value('id');
        $this->post($url, ['action' => 'external', 'issuer' => 'academic-board', 'reference' => 'Practice-Reference'])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Practice-Reference');
    }

    public function test_registry(): void
    {
        $this->actingAs($this->user('platform'));
        foreach (['configuration', 'staff', 'learner', 'school', 'school/'.$this->id('DEV-A1')] as $k) {
            $this->get('/registry/'.$k)->assertOk();
        }
    }

    public function test_accounts(): void
    {
        Storage::fake('local');
        $this->loginAs('platform');
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $url = '/registry/staff/'.DB::table('people')->where('official', 'test-only')->value('id');
        $email = 'account-test@example.invalid';
        $this->post($url, ['action' => 'account', 'operation' => 'create', 'email' => $email])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $email, 'active' => 0]);
        $this->post($url, ['action' => 'account', 'operation' => 'activate'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists('recovery/'.hash('sha256', $email).'.txt');
        $this->assertDatabaseHas('users', ['email' => $email, 'active' => 1]);
        $this->post($url, ['action' => 'account', 'operation' => 'suspend'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $email, 'active' => 0]);
    }

    public function test_archive_and_local_presentation(): void
    {
        $this->loginAs('school');
        $unit = $this->id('DEV-A1');
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $p = DB::table('people')->where('official', 'test-only')->first();
        $url = '/registry/staff/'.$p->id;
        $this->post($url, ['action' => 'archive', 'effective' => '2026-02-01', 'reason' => 'Synthetic'])->assertSessionHasNoErrors();
        $this->get($url)->assertNotFound();
        $this->get($url.'?archived=1')->assertOk();
        $this->post($url.'?archived=1', ['action' => 'restore', 'effective' => '2026-03-01', 'reason' => 'Correction'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk();
        $layout = \App\RegistryView::get('staff', $unit);
        $d = ['action' => 'presentation', 'unit' => $unit, 'title' => 'Campus overview', 'period' => 15, 'widgets' => array_values($layout['widgets']), 'columns' => ['Name'], 'chart' => 'bars'];
        $this->post('/registry/staff', $d)->assertSessionHasNoErrors();
        $this->get('/registry/staff?unit='.$unit)->assertSee('Campus overview');
        $this->post('/registry/staff', ['unit' => $this->id('DEV-B1')] + $d)->assertForbidden();
    }

    public function test_scoped_organisation_and_versions(): void
    {
        $this->loginAs('platform');
        $cfg = '/registry/configuration';
        foreach (['org' => 'field-office', 'classification' => 'practice-class', 'session' => 'practice-year', 'workflow' => 'staff-transfer'] as $type => $code) {
            $this->post($cfg, ['type' => $type, 'code' => $code, 'name' => 'Practice '.$type, 'position' => 4, 'active' => 1, 'eligible' => 1, 'days' => 14, 'review_role' => $this->id('subeb-administrator', 'roles')])->assertSessionHasNoErrors();
        }
        $this->post('/units', ['name' => 'Field office', 'code' => 'T-FIELD', 'kind' => 'unit', 'subtype_id' => $this->id('field-office', 'catalog'), 'parent_id' => $this->id('HQ')])->assertSessionHasNoErrors();
        $office = $this->id('T-FIELD');
        $this->post('/units/'.$office, ['name' => 'Cycle', 'parent_id' => $office, 'reason' => 'Test'])->assertSessionHasErrors();
        $this->post('/units/'.$office, ['name' => 'Field centre', 'parent_id' => $this->id('DEV-D'), 'reason' => 'Test'])->assertSessionHasNoErrors();
        $this->get('/units/'.$office)->assertSee('Field office')->assertSee('Field centre');
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $id = DB::table('people')->where('official', 'test-only')->value('id');
        $this->post('/registry/staff/'.$id, ['action' => 'transfer', 'reason' => 'reason-relocation', 'destination' => $office, 'effective' => '2026-04-01'])->assertSessionHasNoErrors();
        $move = DB::table('movements')->where('person_id', $id)->first();
        $this->assertSame('review', $move->stage);
        $this->post($cfg, ['type' => 'workflow', 'code' => 'staff-transfer', 'id' => $this->id('staff-transfer', 'catalog'), 'name' => 'Changed', 'position' => 4, 'active' => 0])->assertSessionHasNoErrors();
        $this->loginAs('hq');
        foreach (['review', 'approve', 'acknowledge'] as $stage) {
            $this->post('/movements/'.$move->id, ['stage' => $stage, 'decision' => 'advance', 'posting' => 'posting-transfer'])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('postings', ['person_id' => $id, 'unit_id' => $office, 'current' => 1]);
        $this->assertDatabaseHas('postings', ['person_id' => $id, 'unit_id' => $this->id('DEV-A1'), 'ends' => '2026-04-01']);
    }

    private function staff()
    {
        return ['unit' => $this->id('DEV-A1'), 'first_name' => 'Synthetic', 'surname' => 'Test', 'birth' => '1990-01-01', 'gender' => 'gender-female', 'official' => 'test-only', 'starts' => '2026-01-01', 'appointed' => '2025-12-01', 'posting' => 'posting-initial', 'appointment' => 'appointment-regular', 'category' => 'category-permanent-teaching', 'employment' => 'employment-active', 'work' => 'work-teaching', 'designation' => 'designation-class-teacher'];
    }

    private function loginAs($alias)
    {
        $this->flushSession()->actingAs($this->user($alias));
    }

    public function test_dynamic_staff_and_privacy(): void
    {
        $this->loginAs('platform');
        $url = '/registry/configuration';
        $group = ['type' => 'group', 'code' => 'pilot-group', 'name' => 'Pilot corps', 'position' => 1, 'active' => 1];
        $this->post($url, $group)->assertSessionHasNoErrors();
        $cat = ['type' => 'category', 'code' => 'pilot-cat', 'name' => 'Visiting coach', 'position' => 2, 'active' => 1, 'parent_id' => $this->id('pilot-group', 'catalog'), 'days' => 365];
        $this->post($url, $cat)->assertSessionHasNoErrors();
        $this->post($url, ['type' => 'staff_field', 'code' => 'pilot-field', 'name' => 'Accreditation', 'position' => 1, 'active' => 1, 'format' => 'text', 'mandatory' => 1])->assertSessionHasNoErrors();
        $this->get('/registry/staff')->assertSee('Accreditation')->assertSee('Visiting coach');
        $data = ['category' => 'pilot-cat', 'x_pilot-field' => 'Private test'] + $this->staff();
        $this->post('/registry/staff', $data)->assertSessionHasErrors();
        $data['expires'] = '2026-12-31';
        $this->post('/registry/staff', $data)->assertSessionHasNoErrors();
        $p = DB::table('people')->where('official', 'test-only')->first();
        $this->assertStringStartsWith('STF/', $p->identifier);
        $path = '/registry/staff/'.$p->id;
        $this->get($path)->assertSee('Private test')->assertSee('Pilot corps');
        $this->post('/registry/staff', $data)->assertSessionHasErrors('official');
        $cid = $this->id('pilot-cat', 'catalog');
        $this->get('/registry/staff?category='.$cid)->assertSee($p->identifier);
        $this->get('/registry/staff?category='.$cid.'&export=pdf')->assertDownload('register.pdf');
        $this->post($url, ['id' => $cid, 'parent_id' => $cid] + $cat)->assertSessionHasErrors();
        $this->post($url, ['id' => $cid, 'name' => 'Renamed', 'active' => 0] + $cat)->assertSessionHasNoErrors();
        $this->get($path)->assertSee('Visiting coach');
        $this->post('/registry/staff', ['official' => 'test2'] + $data)->assertSessionHasErrors();
        Storage::fake('local');
        $this->post($path, ['action' => 'upload', 'document' => 'document-passport', 'file' => \Illuminate\Http\UploadedFile::fake()->image('qa.jpg')])->assertSessionHasNoErrors();
        $f = DB::table('registry_files')->where('person_id', $p->id)->first();
        $this->get('/registry-files/'.$f->id)->assertDownload();
        $this->loginAs('other');
        $this->get($path)->assertNotFound();
        $this->get('/registry-files/'.$f->id)->assertForbidden();
        $this->post($url, $group)->assertForbidden();
        $this->loginAs('teacher');
        $this->get('/registry/staff?export=xlsx')->assertForbidden();
    }

    public function test_enrolment_and_movement(): void
    {
        $this->loginAs('school');
        $a = $this->id('DEV-A1');
        $b = $this->id('DEV-B1');
        $d = ['first_name' => 'Child', 'surname' => 'Example', 'gender' => 'gender-male', 'birth' => '2017-01-01', 'starts' => '2025-10-01', 'unit' => $a, 'admission' => 'QA1', 'enrolment' => 'enrolment-enrolled'];
        $this->post('/registry/learner', $d)->assertSessionHasNoErrors();
        $this->post('/registry/learner', $d)->assertSessionHasErrors();
        $id = DB::table('enrolments')->where('admission', 'QA1')->value('person_id');
        $url = '/registry/learner/'.$id;
        $this->post($url, ['action' => 'guardian', 'name' => 'Adult', 'phone' => '000000000', 'relationship' => 'relationship-parent', 'primary_contact' => 1])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Adult');
        $this->post($url, ['action' => 'transfer', 'destination' => $b, 'reason' => 'reason-relocation', 'effective' => '2026-02-01'])->assertSessionHasNoErrors();
        $m = '/movements/'.DB::table('movements')->where('person_id', $id)->value('id');
        $decision = ['stage' => 'approve', 'decision' => 'advance'];
        $this->post($m, $decision)->assertForbidden();
        $this->loginAs('hq');
        $this->post($m, ['decision' => 'correct', 'comment' => 'Review date'] + $decision)->assertSessionHasNoErrors();
        $this->loginAs('school');
        $this->get('/registry/learner')->assertSee('Review date');
        $this->post($m, ['stage' => 'correct', 'effective' => '2026-02-01', 'comment' => 'Date confirmed'])->assertSessionHasNoErrors();
        $this->loginAs('hq');
        $this->post($m, $decision)->assertSessionHasNoErrors();
        $this->loginAs('other');
        $this->get($url)->assertNotFound();
        $this->post($m, ['stage' => 'acknowledge', 'enrolment' => 'enrolment-enrolled', 'admission' => 'QA2'] + $decision)->assertSessionHasNoErrors();
        // The parents' contact goes along with the learner (owner, 19 December 2026).
        $this->get($url)->assertOk()->assertSee('Adult');
        $this->assertDatabaseHas('enrolments', ['person_id' => $id, 'unit_id' => $a, 'ends' => '2026-02-01', 'current' => null]);
        $this->assertDatabaseHas('enrolments', ['person_id' => $id, 'unit_id' => $b, 'current' => 1]);
        $this->loginAs('school');
        $this->get($url)->assertNotFound();
    }

    private function previewSheet($kind, $rows)
    {
        $url = '/sheets/'.$kind;
        $file = tempnam(storage_path('framework'), 'book');
        try {
            file_put_contents($file, $this->get($url)->assertOk()->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
            $sheet = $book->getSheet(0);
            $columns = $sheet->toArray()[0];
            foreach ($rows as $i => $data) {
                $sheet->fromArray(array_map(fn ($c) => $data[$c] ?? null, $columns), null, 'A'.($i + 2));
            }
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
            $preview = $this->post($url, ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('input.xlsx', file_get_contents($file))]);
            $preview->assertOk()->assertSee('Confirm import');

            return $url.'/'.$preview->viewData('id');
        } finally {
            unlink($file);
        }
    }

    public function test_school_guardian_placement_and_updates(): void
    {
        $this->loginAs('platform');
        $this->post($this->previewSheet('school', [['unit_code' => 'DEV-A', 'name' => 'Practice Academy', 'code' => 'QA-TEST', 'classification' => 'primary', 'lga' => 'lafia']]))->assertSessionHasNoErrors();
        $this->post($this->previewSheet('school-update', [['unit_code' => 'QA-TEST', 'identifier' => 'QA-TEST', 'head' => 'Synthetic Head']]))->assertSessionHasNoErrors();
        $school = $this->id('QA-TEST');
        $this->assertDatabaseHas('school_profiles', ['unit_id' => $school, 'head' => 'Synthetic Head']);
        $this->post('/registry/configuration', ['type' => 'session', 'code' => 'sheet-year', 'name' => 'Sheet year', 'active' => 1, 'position' => 1, 'starts' => '2026-01-01', 'ends' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->post('/registry/school/'.$school, ['action' => 'class', 'session' => 'sheet-year', 'name' => 'Sheet class', 'level' => 'level-primary-1'])->assertSessionHasNoErrors();
        $class = DB::table('class_groups')->where('unit_id', $school)->value('id');
        $this->post($this->previewSheet('learner', [['unit_code' => 'QA-TEST', 'first_name' => 'Child', 'surname' => 'Workbook', 'birth' => '2018-01-01', 'gender' => 'gender-male', 'starts' => '2026-01-02', 'admission' => 'QAT', 'enrolment' => 'enrolment-enrolled']]))->assertSessionHasNoErrors();
        $child = DB::table('people')->find(DB::table('enrolments')->where('unit_id', $school)->value('person_id'));
        $keys = ['unit_code' => 'QA-TEST', 'identifier' => $child->identifier];
        $this->post($this->previewSheet('guardian', [$keys + ['name' => 'QA Guardian', 'phone' => '0000000000', 'relationship' => 'relationship-guardian']]))->assertSessionHasNoErrors();
        $this->post($this->previewSheet('placement', [$keys + ['class_id' => $class, 'starts' => '2026-02-01', 'reason' => 'New placement']]))->assertSessionHasNoErrors();
        $this->post($this->previewSheet('learner-update', [$keys + ['emergency' => 'Contact QA']]))->assertSessionHasNoErrors();
        $this->get('/registry/learner/'.$child->id)->assertSee('QA Guardian')->assertSee('Sheet class')->assertSee('Contact QA');
        $this->post('/registry/staff', $this->staff())->assertSessionHasNoErrors();
        $staff = DB::table('people')->where('official', 'test-only')->first();
        $confirm = $this->previewSheet('staff-update', [['identifier' => $staff->identifier, 'unit_code' => 'DEV-A1', 'phone' => '000000000']]);
        DB::table('people')->where('id', $staff->id)->update(['phone' => '1111111']);
        $this->post($confirm)->assertSessionHasErrors();
        $this->assertDatabaseHas('people', ['id' => $staff->id, 'phone' => '1111111']);
    }

    public function test_workbook(): void
    {
        $this->loginAs('school');
        $this->loginAs('platform');
        $cfg = '/registry/configuration';
        $this->post($cfg, ['type' => 'group', 'code' => 'new-parent', 'name' => 'External specialists', 'position' => 2, 'active' => 1])->assertSessionHasNoErrors();
        $this->post($cfg, ['type' => 'category', 'code' => 'new-child', 'name' => 'Visiting specialist', 'parent_id' => $this->id('new-parent', 'catalog'), 'position' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $this->loginAs('school');
        $url = '/sheets/staff';
        $template = $this->get($url)->assertDownload('staff-template.xlsx')->streamedContent();
        $file = tempnam(storage_path('framework'), 'qa');
        try {
            file_put_contents($file, $template);
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
            $sheet = $book->getSheet(0);
            $this->assertStringContainsString('new-child', json_encode($book->getSheet(1)->toArray()));
            $columns = $sheet->toArray()[0];
            $send = function ($unit) use ($sheet, $book, $columns, $file, $url) {
                $data = ['unit_code' => $unit, 'category' => 'new-child'] + $this->staff();
                $sheet->fromArray(array_map(fn ($c) => $data[$c] ?? null, $columns), null, 'A2');
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);

                return $this->post($url, ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('test.xlsx', file_get_contents($file))]);
            };
            $send('DEV-B1')->assertSee('Download errors');
            $response = $send('DEV-A1')->assertSee('Confirm import');
            $this->assertDatabaseMissing('people', ['official' => 'test-only']);
            $confirm = $url.'/'.$response->viewData('id');
            $this->get($confirm.'?review=1')->assertOk()->assertSee('Confirm import');
            $this->loginAs('other');
            $this->post($confirm)->assertNotFound();
            $this->loginAs('school');
            DB::table('catalog')->where('code', 'new-child')->update(['active' => false]);
            $this->post($confirm)->assertSessionHasErrors();
            $this->assertDatabaseMissing('people', ['official' => 'test-only']);
            DB::table('catalog')->where('code', 'new-child')->update(['active' => true]);
            $this->flushSession();
            $this->post($confirm)->assertSessionHasNoErrors();
            $this->assertDatabaseHas('people', ['official' => 'test-only']);
            $this->post($confirm)->assertStatus(409);
            $this->get('/registry/staff?q=test-only')->assertSee('External specialists')->assertSee('Visiting specialist');
            file_put_contents($file, $this->get('/registry/staff?q=test-only&export=xlsx')->streamedContent());
            $out = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0)->toArray();
            $this->assertContains('External specialists', $out[1]);
            $this->assertContains('Visiting specialist', $out[1]);
            $send('DEV-A1')->assertSee('Download errors');
        } finally {
            unlink($file);
        }
    }
}
