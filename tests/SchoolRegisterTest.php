<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Console\Commands\SchoolRegister;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** NSUBEB's school register with official codes and wards (owner, 21 December 2026), replacing every other school. */
class SchoolRegisterTest extends OperationsTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        // The layout of the owner's file: a blank row, the headings, then "na " before most values.
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            [],
            ['State', 'Local Government', 'Political Ward', 'School name (School Code)'],
            ['na Nasarawa State', 'na Lafia LGA', 'na Makama Ward', 'na PRY LGEA Primary School Makama (25089991)'],
            ['na Nasarawa State', 'na Lafia LGA', 'Unknown Ward', 'na JSS Police Secondary School Lafia(2508000988)'],
            ['na Nasarawa State', 'na Keffi LGA', 'na Iya 1 Ward', 'na JSS Government Secondary School Keffi (25069992)'],
            ['na Nasarawa State', 'na Karu LGA', 'na Gitata Ward', 'na JSS Government Secondary School Dauro (25049993)'],
            ['na Nasarawa State', 'na Karu LGA', 'Unknown Ward', 'na JSS Government Secondary School Dauro (25049994)'],
            ['na Nasarawa State', 'na Lafia LGA', 'na Gayam Ward', 'na JSS Special Needs Education Secondary School Lafia (25089995)'],
            ['na Nasarawa State', 'na Lafia LGA', 'na Gayam Ward', 'na PRY LGEA Early Child Care Centre Gayam (25089996)'],
        ]);
        $this->file = storage_path('framework/testing-school-register.xlsx');
        (new Xlsx($book))->save($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_the_parts_of_a_row_are_read(): void
    {
        $this->assertSame('Lafia LGA', SchoolRegister::clean('na Lafia  LGA'));
        $this->assertSame(['JSS', 'Police Secondary School Lafia', '2508000988'], SchoolRegister::school('na JSS Police Secondary School Lafia(2508000988)'));
        $this->assertNull(SchoolRegister::school('na LGEA Primary School Makama'));
        $this->assertSame('RCM Transferred Primary School Doma', SchoolRegister::tidy('Rcm Transferred Primary School Doma'));
        $this->assertSame('LGEA School for the Deaf Keffi', SchoolRegister::tidy('Lgea School For The Deaf  Keffi'));
        $this->assertSame('Inter-Faith IDP Camp Primary School', SchoolRegister::tidy('Inter- Faith Idp Camp Primary School'));
        $this->assertSame('LGEA Primary School Takalafiya II', SchoolRegister::tidy('LGEA Primary School Takalafiya Il'));
        $this->assertSame('LGEA Model Nursery/Primary School Panda', SchoolRegister::tidy('Lgea Model Nurseryprimary School Panda'));
        $this->assertSame(['junior-secondary', ['education-junior-secondary']], SchoolRegister::kind('JSS', 'Government College Keffi'));
        $this->assertSame('special-education', SchoolRegister::kind('JSS', 'Special Needs Education Secondary School')[0]);
        $this->assertSame('early-childhood', SchoolRegister::kind('PRY', 'LGEA Early Child Care Centre Gayam')[0]);
        $this->assertSame('primary-eccde', SchoolRegister::kind('PRY', 'LGEA Primary School Makama')[0]);
    }

    public function test_the_register_replaces_the_other_schools_once(): void
    {
        $sampleSchools = DB::table('units')->where(['kind' => 'school', 'active' => 1])->count();
        $this->assertGreaterThan(0, $sampleSchools);
        $code = Artisan::call('nsubeb:school-register', ['file' => $this->file, '--dry-run' => true]);
        $out = Artisan::output();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('7 schools read', $out);
        $this->assertSame(0, DB::table('units')->where('code', '25089991')->count(), 'A dry run writes nothing.');

        $code = Artisan::call('nsubeb:school-register', ['file' => $this->file, '--retire-others' => true]);
        $out = Artisan::output();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('7 school(s) added', $out);

        $makama = DB::table('units')->where('code', '25089991')->first();
        $this->assertSame('LGEA Primary School Makama', $makama->name);
        $this->assertSame('Makama', DB::table('zones')->where('id', $makama->zone_id)->value('name'));
        $this->assertSame(DB::table('units')->where('code', 'LGEA-LAFIA')->value('id'), $makama->parent_id);
        $this->assertSame('primary-eccde', DB::table('classifications')->where('id', $makama->classification_id)->value('code'));
        $this->assertEqualsCanonicalizing(['education-early-childhood', 'education-primary'], DB::table('school_levels as l')->join('catalog as c', 'c.id', 'l.education')->where('l.unit_id', $makama->id)->pluck('c.code')->all());
        $this->assertNotNull(DB::table('school_numbers')->where('unit_id', $makama->id)->value('code'));
        // Spelling of the register mapped to the ward of the portal; "Unknown" leaves the school without one.
        $this->assertSame('Angwan Iya I', DB::table('zones')->where('id', DB::table('units')->where('code', '25069992')->value('zone_id'))->value('name'));
        $this->assertNull(DB::table('units')->where('code', '2508000988')->value('zone_id'));
        // Two schools with one name keep their own codes.
        $this->assertSame(2, DB::table('units')->where('name', 'Government Secondary School Dauro')->count());

        // Every other school closed, its people archived; demonstration logins of the offices still work.
        $this->assertSame(7, DB::table('units')->where(['kind' => 'school', 'active' => 1])->count());
        $this->assertSame(0, DB::table('people')->whereNull('archived_at')->where('extra', 'like', '%"sample":true%')
            ->whereNotIn('user_id', DB::table('users')->where('email', 'like', '%'.DemoSeed::DOMAIN)->select('id'))->count());
        $this->assertTrue((bool) User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->value('active'));
        $this->assertTrue((bool) User::where('email', 'lafia.emis'.DemoSeed::DOMAIN)->value('active'));
        $this->assertFalse((bool) User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('active'));

        $code = Artisan::call('nsubeb:school-register', ['file' => $this->file]);
        $out = Artisan::output();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 school(s) added', $out);
    }
}
