<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\Reports\EnrolmentReport;
use App\Reports\StaffingReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** The fuller demo data gives the first wards of a local government schools, staff and two sessions of learners, once. */
class DemoFillTest extends OperationsTestCase
{
    public function test_a_local_government_is_filled_once_and_its_figures_agree(): void
    {
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(1, Artisan::call('nsubeb:demo-fill'), 'It needs the sample data first.');
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->assertSame(0, Artisan::call('nsubeb:demo-fill', ['--lgea' => 'LGEA-AWE', '--zones' => 3]), Artisan::output());
        $awe = $this->id('LGEA-AWE');
        $this->assertSame(10, DB::table('zones')->where('unit_id', $awe)->count());
        $schools = DB::table('units')->where(['parent_id' => $awe, 'kind' => 'school'])->get();
        $this->assertCount(6, $schools);
        $this->assertTrue($schools->every(fn ($s) => str_starts_with($s->code, 'SMP-') && str_starts_with($s->name, 'Sample ') && $s->zone_id));
        $people = DB::table('people')->where('extra', 'like', '%"sample":true%')->count();
        $this->assertSame(0, Artisan::call('nsubeb:demo-fill', ['--lgea' => 'LGEA-AWE', '--zones' => 3]));
        $this->assertSame($people, DB::table('people')->where('extra', 'like', '%"sample":true%')->count(), 'A second run adds nobody.');
        $this->assertSame('closed', DB::table('catalog')->where('code', '2025-2026')->value('status'));
        // Everybody from last session has a decision, and the wards add up.
        $this->flushSession()->actingAs(User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->firstOrFail()->fresh());
        foreach (['2025-2026', '2026-2027'] as $session) {
            $report = new EnrolmentReport;
            $f = $report->filters(Request::create('/', 'GET', ['lgea' => $awe, 'session' => $this->id($session, 'catalog')]));
            $n = $report->figures($f);
            $zones = collect($report->areas($f));
            $this->assertSame([3, $n['total'], 0, 0], [$zones->count(), $zones->sum('total'), $n['waiting'], $n['unplaced']]);
            $this->assertTrue($zones->every(fn ($z) => $z['total'] > 20));
        }
        $staffing = new StaffingReport;
        $d = $staffing->data($staffing->filters(Request::create('/', 'GET', ['lgea' => $awe])));
        $this->assertTrue(collect($d['rows'])->every(fn ($r) => $r['ratio'] > 0));
        $this->get("/enrolment/charts?lgea=$awe")->assertOk()->assertSee('Share of learners by ward')->assertSee('Makwangiji');
        $this->assertSame(0, DB::table('people as p')->join('enrolments as e', 'e.person_id', 'p.id')->join('units as u', 'u.id', 'e.unit_id')->where('u.code', 'like', 'SMP-%')->where('p.kind', 'learner')->whereNull('p.user_id')->count(), 'Each learner has a login.');
    }
}
