<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Intelligence;
use App\Models\User;
use App\Reports\CompareReport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Owner request of 18 December 2026: compare data across terms and sessions. Figures must equal the Educational
// intelligence figures for the same period. Runs on nsubebtest inside the transaction.
class CompareTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function period(string $code): object
    {
        return DB::table('catalog')->where('code', $code)->first();
    }

    public function test_trend_reads_the_direction_of_each_indicator(): void
    {
        $this->assertSame(['+20 (+25%)', 'Better'], CompareReport::trend(80, 100, 1));
        $this->assertSame(['-5.5 (-11%)', 'Worse'], CompareReport::trend(50, 44.5, 1));
        $this->assertSame(['-10 (-25%)', 'Better'], CompareReport::trend(40, 30, -1), 'Fewer learners per teacher is better.');
        $this->assertSame(['+3', 'Up'], CompareReport::trend(0, 3, 0));
        $this->assertSame(['0', 'No change'], CompareReport::trend(7, 7, 1));
        $this->assertSame(['', ''], CompareReport::trend(null, 7, 1));
    }

    public function test_hq_compares_first_term_across_sessions_with_intelligence_figures(): void
    {
        $this->login('hq.admin');
        $a = $this->period('2025-2026-t1');
        $b = $this->period('2026-2027-t1');
        $hq = (int) DB::table('units')->where('kind', 'hq')->value('id');
        $page = $this->get("/compare?unit=$hq&periods[]=$b->id&periods[]=$a->id")->assertOk()
            ->assertSee('Compare terms and sessions')->assertSee('First Term, 2025/2026')->assertSee('First Term, 2026/2027')
            ->assertSee('Learners enrolled (end of period)')->assertSee('Subject pass rate %')->assertSee('By area')->assertSee('export=pdf', false);
        $result = $page->viewData('result');
        $periods = $page->viewData('periods');
        $this->assertSame([$a->id, $b->id], array_map(fn ($p) => (int) $p->id, $periods), 'Oldest period first.');
        // The state-wide row equals Intelligence::measure over the same schools and dates.
        $schools = array_merge(...array_map(fn ($g) => $g['schools'], Intelligence::groups($hq, [])));
        $expect = Intelligence::measure($schools, ['day' => min($b->ends, today()->toDateString()), 'from' => $b->starts, 'term' => $b], ['enrolment', 'staff']);
        $row = collect($result->rows)->first(fn ($r) => $r['_total'] && $r['_measure'] === 'enrolment');
        $this->assertSame(number_format($expect['enrolment']['value']), $row['p1']);
        $this->assertGreaterThan(0, $expect['enrolment']['value']);
        $staff = collect($result->rows)->first(fn ($r) => $r['_total'] && $r['_measure'] === 'staff');
        $this->assertSame(number_format($expect['staff']['value']), $staff['p1']);
        // Each LGEA gets its own rows.
        $this->assertGreaterThan(1, collect($result->rows)->where('_total', false)->pluck('area')->unique()->count());
        // Downloads.
        $pdf = $this->get("/compare?unit=$hq&periods[]=$a->id&periods[]=$b->id&export=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('PK', $this->get("/compare?unit=$hq&periods[]=$a->id&periods[]=$b->id&export=xlsx")->assertOk()->getContent());
        $this->assertTrue(DB::table('audit_events')->where('action', 'report.export')->where('details', 'like', '%period-comparison%')->exists());
    }

    public function test_sessions_compare_on_dates_and_term_figures_say_terms_only(): void
    {
        $this->login('hq.admin');
        $s1 = $this->period('2025-2026');
        $s2 = $this->period('2026-2027');
        $result = $this->get("/compare?periods[]=$s1->id&periods[]=$s2->id&measures[]=enrolment&measures[]=performance")->assertOk()->viewData('result');
        $perf = collect($result->rows)->first(fn ($r) => $r['_total'] && $r['_measure'] === 'performance');
        $this->assertSame(['Terms only', 'Terms only'], [$perf['p0'], $perf['p1']]);
        $this->assertSame(2, collect($result->rows)->where('_total', true)->count(), 'Only the chosen indicators.');
        $this->get("/compare?periods[]=$s1->id")->assertSessionHasErrors();
    }

    public function test_lgea_sees_its_own_area_and_schools_cannot_open_it(): void
    {
        $hq = (int) DB::table('units')->where('kind', 'hq')->value('id');
        $karu = (int) DB::table('units')->where('code', 'LGEA-KARU')->value('id');
        $this->login('karu.admin');
        $this->get('/compare')->assertOk()->assertSee('Karu');
        $this->get("/compare?unit=$hq")->assertForbidden();
        $this->get('/dashboard')->assertSee('Compare terms');
        $this->login('cpk.teacher');
        $this->get('/compare')->assertForbidden();
    }
}
