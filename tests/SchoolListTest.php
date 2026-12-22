<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Console\Commands\SchoolList;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** The NSUBEB list of public primary schools, its suggested wards, and the LGEA putting schools in wards in groups. */
class SchoolListTest extends OperationsTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        // The same layout as the owner's file: three title rows, the schools from row 6.
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Enrol by Class')->fromArray([
            ['NASARAWA STATE UNIVERSAL BASIC EDUCATION BOARD'], ['LIST OF PUBLIC PRIMARY SCHOOL'], ['S/NO.', 'LGEA', 'NAME OF SCHOOL'], [], [],
            [1, 'LAFIA', 'LGEA PRIAMRY SCHOOL, ANGWAN  BAKO'],
            [2, 'LAFIA', 'LGEA PRIMARY SCHOOL, KANTSAKUWA'],
            [3, 'LAFIA', 'LGEA PRIMARY SCHOOL, KANTSAKUWA '],
            [4, 'LAFIA', 'LGEA EARLY CHILD CARE CENTRE, MAKAMA'],
            [5, 'KEFFI', 'LGEA SCHOOL FOR THE DEAF, KEFFI'],
            [6, 'NASARAWA EGGON', 'RCM PRIMARY SCHIOOL, ST. JAMES'],
        ]);
        $this->file = storage_path('framework/testing-school-list.xlsx');
        (new Xlsx($book))->save($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    public function test_names_are_tidied_and_classes_follow_the_name(): void
    {
        $this->assertSame('LGEA Primary School, Angwan Bako', SchoolList::name('LGEA PRIAMRY SCHOOL , ANGWAN  BAKO'));
        $this->assertSame('LGEA School for the Deaf, Keffi', SchoolList::name('LGEA SCHOOL FOR THE DEAF, KEFFI'));
        $this->assertSame("RCM Nursery School, Loko Nursery II, Uka'a St. James A/Bawa", SchoolList::name("RCM NUSERY SCHIOOL, LOKO NURSERY II, UKA'A ST. JAMES A/BAWA"));
        $this->assertSame('early-childhood', SchoolList::kind('LGEA Early Child Care Centre, Makama')[0]);
        $this->assertSame('early-childhood', SchoolList::kind('LGEA Nursery School, Giza')[0]);
        $this->assertSame('primary-eccde', SchoolList::kind('LGEA Nursery / Primary School, Lafia')[0]);
        $this->assertSame('special-education', SchoolList::kind('LGEA School for the Deaf, Keffi')[0]);
    }

    public function test_the_list_is_loaded_once_and_the_sample_schools_close(): void
    {
        $lafia = $this->id('LGEA-LAFIA');
        $this->assertSame(0, Artisan::call('nsubeb:school-list', ['file' => $this->file, '--dry-run' => true]), Artisan::output());
        $this->assertSame(0, DB::table('units')->where('code', 'like', 'NSB-%')->count(), 'A dry run writes nothing.');
        $this->assertSame(0, Artisan::call('nsubeb:school-list', ['file' => $this->file, '--retire-samples' => true]), Artisan::output());
        $real = DB::table('units')->where('code', 'like', 'NSB-%')->orderBy('code')->pluck('name', 'code')->all();
        $this->assertSame(['NSB-KEF-0001' => 'LGEA School for the Deaf, Keffi', 'NSB-LAF-0001' => 'LGEA Primary School, Angwan Bako', 'NSB-LAF-0002' => 'LGEA Primary School, Kantsakuwa',
            'NSB-LAF-0003' => 'LGEA Early Child Care Centre, Makama', 'NSB-NEG-0001' => 'RCM Primary School, St. James'], $real, 'The name that came twice is one school.');
        $makama = $this->id('NSB-LAF-0003');
        $this->assertSame([$lafia, 'early-childhood'], [(int) DB::table('units')->where('id', $makama)->value('parent_id'), DB::table('classifications')->find(DB::table('units')->where('id', $makama)->value('classification_id'))->code]);
        $this->assertSame('Makama', DB::table('zones')->where('id', DB::table('units')->where('id', $makama)->value('zone_id'))->value('name'), 'The ward suggested from the INEC polling units.');
        $this->assertNotNull(DB::table('school_numbers')->where('unit_id', $makama)->value('code'));
        $this->assertSame(2, DB::table('school_levels')->where('unit_id', $this->id('NSB-KEF-0001'))->count());
        // Every sample school is closed, with its people; the LGEA and HQ logins stay.
        $this->assertSame(0, DB::table('units')->where('active', 1)->where(fn ($q) => $q->where('code', 'like', 'NS-%')->orWhere('code', 'like', 'SMP-%'))->count());
        $this->assertSame(0, DB::table('enrolments')->whereIn('unit_id', DB::table('units')->where('code', 'like', 'NS-%')->select('id'))->where('current', 1)->whereNull('closed_on')->count());
        foreach (['lep.head' => 0, 'cpk.teacher' => 0, 'hq.admin' => 1, 'lafia.emis' => 1] as $login => $active) {
            $this->assertSame($active, (int) User::where('email', $login.DemoSeed::DOMAIN)->value('active'), $login);
        }
        $this->assertSame(0, DB::table('staff_emails')->whereIn('person_id', DB::table('people')->whereNotNull('archived_at')->where('extra', 'like', '%"sample":true%')->select('id'))->count(), 'Addresses of closed sample staff go back.');
        $this->assertSame(0, Artisan::call('nsubeb:school-list', ['file' => $this->file]));
        $this->assertSame(5, DB::table('units')->where('code', 'like', 'NSB-%')->count(), 'Running it again adds nothing.');
        $this->assertTrue(DemoSeed::realSchools());
    }

    public function test_an_lgea_puts_ticked_schools_in_a_ward_and_confirms_suggestions(): void
    {
        Artisan::call('nsubeb:school-list', ['file' => $this->file]);
        $lafia = $this->id('LGEA-LAFIA');
        [$bako, $kants, $makama] = [$this->id('NSB-LAF-0001'), $this->id('NSB-LAF-0002'), $this->id('NSB-LAF-0003')];
        $chiroma = DB::table('zones')->where(['unit_id' => $lafia, 'name' => 'Chiroma'])->value('id');
        $save = fn (array $d) => $this->from('/wards')->post('/wards', $d + ['lgea' => $lafia]);
        $this->login('lep.head');
        $save(['action' => 'group', 'schools' => [$bako], 'zone' => $chiroma])->assertForbidden();
        $this->login('lafia.emis');
        $this->get("/wards?lgea=$lafia")->assertOk()->assertSee('Suggested, to check (2)')->assertSee('Suggested')->assertSee('Put them in');
        $save(['action' => 'group', 'schools' => [], 'zone' => $chiroma])->assertSessionHasErrors();
        $save(['action' => 'group', 'schools' => [$bako], 'zone' => DB::table('zones')->where('unit_id', $this->id('LGEA-KEFFI'))->value('id')])->assertSessionHasErrors();
        $save(['action' => 'group', 'schools' => [$bako, $this->id('NSB-KEF-0001')], 'zone' => $chiroma])->assertSessionHasErrors();
        $save(['action' => 'group', 'schools' => [$bako, $kants], 'zone' => $chiroma])->assertSessionHasNoErrors()->assertSessionHas('status', '2 schools now in Chiroma.');
        $this->assertSame([$chiroma, $chiroma], DB::table('units')->whereIn('id', [$bako, $kants])->pluck('zone_id')->map(fn ($z) => (int) $z)->all());
        $save(['action' => 'confirm', 'schools' => [$bako]])->assertSessionHasErrors();
        $save(['action' => 'confirm', 'schools' => [$makama, $bako]])->assertSessionHasNoErrors()->assertSessionHas('status', 'The ward of 1 school is confirmed.');
        $this->assertStringNotContainsString('ward_suggested', DB::table('school_profiles')->where('unit_id', $makama)->value('extra'));
        $this->get("/wards?lgea=$lafia")->assertOk()->assertDontSee('Suggested, to check');
        $save(['action' => 'group', 'schools' => [$kants], 'zone' => 'none'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('units')->where('id', $kants)->value('zone_id'));
    }
}
