<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Console\Commands\StaffLogins;
use App\LearnerLogin;
use App\Models\User;
use App\OfficeStaff;
use App\Seeding\OfficeSeed;
use App\StaffRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Management staff: added by department at headquarters and at an LGEA, kept apart from school staff, moved and counted. */
class OfficeStaffTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function department(string $name, string $type = 'subeb_department'): int
    {
        return (int) DB::table('catalog')->where(['type' => $type, 'name' => $name])->value('id');
    }

    private function add(string $office, int $department, string $surname, string $designation = '', array $more = [])
    {
        return $this->from('/office-staff/bulk')->post('/office-staff/bulk', $more + ['method' => 'typed', 'school' => $this->id($office), 'department' => $department,
            'rows' => json_encode([['line' => 1, 'first_name' => 'Zubaida', 'middle_name' => '', 'surname' => $surname, 'gender' => 'F', 'religion' => 'I', 'birth' => '05/11/1984', 'designation' => $designation]])]);
    }

    private function person(string $surname): object
    {
        return StaffRecord::load((int) DB::table('people')->where(['kind' => 'staff', 'surname' => $surname])->orderByDesc('id')->value('id'));
    }

    public function test_headquarters_and_lgeas_add_their_own_staff_by_department_and_schools_cannot(): void
    {
        $finance = $this->department('Finance and Accounts');
        $lgea = $this->department('Academic Services', 'lgea_department');
        foreach (['cpk.head', 'cpk.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            foreach (['/office-staff', '/office-staff/departments', '/office-staff/bulk', '/office-staff/bulk/template', '/office-staff/bulk/sheet'] as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->add('HQ', $finance, 'Testoffice')->assertForbidden();
        }
        $this->login('lafia.admin');
        $this->get('/office-staff')->assertOk()->assertSee('Departments of Lafia LGEA')->assertDontSee('Teacher Professional Development');
        $this->get('/office-staff?office='.$this->id('HQ'))->assertForbidden();
        $this->get('/office-staff?office='.$this->id('LGEA-KEFFI'))->assertForbidden();
        $this->add('HQ', $finance, 'Testoffice')->assertForbidden();
        $this->add('LGEA-KEFFI', $lgea, 'Testoffice')->assertForbidden();
        // A department of headquarters is not one of an LGEA.
        $this->add('LGEA-LAFIA', $finance, 'Testoffice')->assertSessionHasErrors('record');
        $this->add('LGEA-LAFIA', $lgea, 'Testoffice', 'School Supervisor')->assertSessionHasNoErrors();
        $p = $this->person('Testoffice');
        $this->assertSame(['lgea', 'Academic Services', true], [$p->unit_kind, $p->department, $p->office]);
        $this->assertMatchesRegularExpression('~^STF/\d{4}/LAF-LGEA/\d{5}$~', $p->identifier);
        $this->assertSame('School Supervisor', $p->names[$p->designation]->name);
        // The same basic record as a teacher, and a password that works.
        $secret = LearnerLogin::reveal(DB::table('staff_logins')->where('person_id', $p->id)->value('secret'));
        auth()->logout();
        $this->flushSession()->post('/login', ['email' => $p->identifier, 'password' => $secret])->assertRedirect();
        $this->assertAuthenticatedAs(User::find($p->user_id));
        $this->get('/my-profile')->assertOk()->assertSee('Work in the office')->assertSee('Academic Services')->assertDontSee('Subjects taught');

        $this->login('hq.admin');
        $this->get('/office-staff/bulk')->assertOk()->assertSee('Which office?');
        $this->get('/office-staff/bulk?school='.$this->id('HQ'))->assertOk()->assertSee('Planning, Research and Statistics')->assertSee('Designation')->assertSee('STF/'.date('Y').'/HQ/');
        $this->add('HQ', $finance, 'Testmoney', 'Deputy director')->assertSessionHasNoErrors();
        $this->add('HQ', $finance, 'Testwrong', 'Astronaut')->assertSessionHasErrors('line.1');
        $this->add('HQ', $finance, 'Testmoney')->assertSessionHasErrors('same_names');
        $this->assertSame(1, DB::table('people')->where('surname', 'Testmoney')->count());
    }

    public function test_office_staff_and_school_staff_are_kept_apart(): void
    {
        $this->login('hq.admin');
        $count = fn () => count((new \App\Reports\PeopleReport('staff'))->rows([]));
        $before = $count();
        $this->add('HQ', $this->department('Internal Audit'), 'Testaudit', 'Internal Auditor')->assertSessionHasNoErrors();
        $this->assertSame($before, $count());
        $this->get('/staff?q=Testaudit')->assertOk()->assertDontSee('Testaudit, Zubaida');
        $this->get('/office-staff')->assertOk()->assertSee('Testaudit, Zubaida')->assertSee('Internal Audit');
        $this->get('/office-staff?q=cpk')->assertOk()->assertSee('Nobody here yet');
        $this->get('/dashboard')->assertOk()->assertSee('Management staff')->assertSee('School staff');
        $this->get('/staff/logins?school='.$this->id('HQ'))->assertOk()->assertSee('Testaudit');
        $this->get('/office-staff/bulk?school='.$this->id('NS-KRU-001'))->assertForbidden();
        $this->get('/staff/bulk?school='.$this->id('HQ'))->assertForbidden();
        $this->login('lafia.admin');
        $this->get('/office-staff')->assertOk()->assertDontSee('Testaudit');
        $this->get('/staff/'.$this->person('Testaudit')->id)->assertForbidden();
    }

    public function test_a_move_keeps_the_history_and_only_the_office_names_a_head(): void
    {
        $this->login('lafia.admin');
        $this->add('LGEA-LAFIA', $this->department('Academic Services', 'lgea_department'), 'Testmove')->assertSessionHasNoErrors();
        $p = $this->person('Testmove');
        $finance = $this->department('Finance and Accounts', 'lgea_department');
        $hq = $this->id('HQ').':'.$this->department('Procurement');
        $this->get("/staff/$p->id")->assertOk()->assertSee('Move to another department')->assertDontSee('value="'.$hq.'"', false);
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => $hq])->assertForbidden();
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => $this->id('NS-LAF-001').':'.$finance])->assertForbidden();
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => "$p->unit_id:$finance", 'reason' => 'Needed there'])->assertSessionHasNoErrors();
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => "$p->unit_id:$finance"])->assertSessionHasErrors('record');
        $this->assertSame('Finance and Accounts', $this->person('Testmove')->department);
        $this->assertSame(['Needed there', 2], [DB::table('postings')->where(['person_id' => $p->id, 'current' => 1])->value('reason'), DB::table('postings')->where('person_id', $p->id)->count()]);
        // A school teacher is not moved here.
        $teacher = DB::table('people as p')->join('postings as h', 'h.person_id', 'p.id')->where(['h.current' => 1, 'h.unit_id' => $this->id('NS-LAF-001')])->value('p.id');
        $this->post('/office-staff/move', ['person' => $teacher, 'place' => "$p->unit_id:$finance"])->assertForbidden();

        $this->login('hq.admin');
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => $hq])->assertSessionHasNoErrors();
        $p = $this->person('Testmove');
        $this->assertSame([$this->id('HQ'), 'Procurement'], [(int) $p->unit_id, $p->department]);
        $this->assertSame([$this->id('HQ')], DB::table('assignments')->where('user_id', $p->user_id)->whereNull('revoked_at')->pluck('unit_id')->map(fn ($v) => (int) $v)->all());

        $director = (int) DB::table('catalog')->where(['type' => 'office_designation', 'name' => 'Director'])->value('id');
        $officer = (int) DB::table('catalog')->where(['type' => 'office_designation', 'name' => 'Procurement Officer'])->value('id');
        $this->flushSession()->actingAs(User::find($p->user_id));
        $this->get('/my-profile')->assertOk()->assertSee('Procurement Officer')->assertDontSee('value="'.$director.'"', false)->assertDontSee('Move to another department');
        $this->post('/my-profile', ['step' => 'work', 'designation' => $director])->assertSessionHasErrors('record');
        $this->post('/my-profile', ['step' => 'work', 'designation' => $officer])->assertSessionHasNoErrors();
        $this->post('/office-staff/move', ['person' => $p->id, 'place' => $this->id('HQ').':'.$this->department('Internal Audit')])->assertForbidden();
        $this->login('hq.admin');
        $this->post("/staff/$p->id", ['step' => 'work', 'designation' => $director])->assertSessionHasNoErrors();
        $this->get('/office-staff/departments?office='.$this->id('HQ'))->assertOk()->assertSee('Zubaida Testmove, Director');
    }

    public function test_excel_template_lists_and_reports(): void
    {
        $this->login('hq.admin');
        $audit = $this->department('Internal Audit');
        $file = tempnam(sys_get_temp_dir(), 'os').'.xlsx';
        file_put_contents($file, $this->get('/office-staff/bulk/template?school='.$this->id('HQ')."&department=$audit")->assertOk()->streamedContent());
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
        $s = $book->getSheetByName('Staff');
        $this->assertStringContainsString('Internal Audit', (string) $s->getCell('A3')->getValue());
        $this->assertStringStartsWith('About!', $s->getCell('H7')->getDataValidation()->getFormula1());
        $this->assertSame('Executive Chairman', $book->getSheetByName('About')->getCell('H4')->getValue());
        foreach (['B' => 'HASSANA', 'D' => 'TESTSHEET', 'E' => 'Female', 'F' => 'Islam', 'G' => '05/11/1984', 'H' => 'Internal Auditor'] as $col => $v) {
            $s->setCellValueExplicit($col.'7', $v, 's');
        }
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
        $send = fn (string $office) => $this->from('/office-staff/bulk')->post('/office-staff/bulk', ['method' => 'excel', 'school' => $this->id($office), 'department' => $office === 'HQ' ? $audit : $this->department('Finance and Accounts', 'lgea_department'), 'file' => new UploadedFile($file, 'list.xlsx', null, null, true)]);
        $send('LGEA-KEFFI')->assertSessionHasErrors('record');
        $send('HQ')->assertSessionHasNoErrors();
        $p = $this->person('Testsheet');
        $this->assertSame(['Hassana', 'Internal Audit', 'Internal Auditor'], [$p->first_name, $p->department, $p->names[$p->designation]->name]);
        unlink($file);
        $this->assertStringStartsWith('%PDF', $this->get('/office-staff/bulk/sheet?school='.$this->id('HQ')."&department=$audit")->assertOk()->getContent());

        // Headquarters keeps the departments; one department may have a comma in its name.
        $this->post('/staff-lists', ['action' => 'add', 'list' => 'subeb-department', 'names' => 'Legal, Ethics and Compliance; Library Services'])->assertSessionHasNoErrors();
        $this->assertTrue(OfficeStaff::departments('hq')->pluck('name')->contains('Legal, Ethics and Compliance'));
        $this->assertFalse(OfficeStaff::departments('lgea')->pluck('name')->contains('Library Services'));
        $this->get('/staff-lists')->assertOk()->assertSee('LGEA departments')->assertSee('Management designations');
        foreach (['/office-staff', '/office-staff/departments'] as $url) {
            foreach (['pdf', 'xlsx', 'csv'] as $format) {
                $this->get("$url?export=$format")->assertOk();
            }
        }
    }

    public function test_sample_management_staff_are_invented_marked_and_made_once(): void
    {
        $seed = new OfficeSeed(function ($u) {
            auth()->setUser($u->fresh());
            app(\App\Education::class)->beginChunk();
        }, User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first());
        $seed->run(1);
        $n = OfficeSeed::count();
        $this->assertSame(33 + 9, $n);
        $seed->run(1);
        $this->assertSame($n, OfficeSeed::count());
        $this->assertGreaterThan(0, StaffLogins::sample());
        $this->login('hq.admin');
        $this->get('/office-staff?office='.$this->id('HQ'))->assertOk()->assertSee('Sample data')->assertSee('Head not named yet')->assertSee('Deputy Director');
        $this->get('/office-staff/departments')->assertOk()->assertSee('Education Secretary');
    }
}
