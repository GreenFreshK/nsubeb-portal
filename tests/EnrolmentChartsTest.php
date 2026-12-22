<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\Reports\EnrolmentCharts;
use App\Reports\EnrolmentReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Political wards of a local government, the charts that compare areas, and the printed poster. */
class EnrolmentChartsTest extends OperationsTestCase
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

    private function areas(array $query = []): array
    {
        $report = new EnrolmentReport;
        $f = $report->filters(Request::create('/enrolment/charts', 'GET', $query));

        return [$report->data($f)['by'], collect($report->areas($f))->keyBy('name'), $report->figures($f)];
    }

    public function test_an_lgea_names_its_zones_and_places_its_own_schools(): void
    {
        $lafia = $this->id('LGEA-LAFIA');
        $save = fn (array $d, ?int $lgea = null) => $this->from('/wards')->post('/wards', $d + ['lgea' => $lgea ?? $lafia]);
        foreach (['lep.head', 'lep.emis', 'lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/wards')->assertForbidden();
            $save(['action' => 'add', 'names' => 'X Ward'])->assertForbidden();
        }
        $this->login('lafia.emis');
        $this->get('/zones')->assertRedirect('/wards');
        $this->get('/wards')->assertOk()->assertSee('Adogi')->assertSee('Ombi Anzaku')->assertDontSee('Kofar Hausa');
        $save(['action' => 'add', 'names' => ''])->assertSessionHasErrors();
        $save(['action' => 'add', 'names' => '<b>'])->assertSessionHasErrors();
        $save(['action' => 'add', 'names' => 'River Ward, river ward, adogi'])->assertSessionHasNoErrors();
        $zone = DB::table('zones')->where(['unit_id' => $lafia, 'name' => 'River Ward'])->value('id');
        $this->assertSame(14, DB::table('zones')->where('unit_id', $lafia)->count());
        $school = $this->id('NS-LAF-001');
        $far = $this->id('NS-KEF-001');
        $farZone = DB::table('units')->where('id', $far)->value('zone_id');
        $save(['action' => 'assign', 'zone' => [$school => $farZone]])->assertSessionHasErrors();
        $save(['action' => 'assign', 'zone' => [$school => $zone, $far => $zone]])->assertSessionHasNoErrors();
        $this->assertSame([$zone, $farZone], [DB::table('units')->where('id', $school)->value('zone_id'), DB::table('units')->where('id', $far)->value('zone_id')]);
        $save(['action' => 'rename', 'id' => $zone, 'name' => 'Adogi'])->assertSessionHasErrors();
        $save(['action' => 'rename', 'id' => $zone, 'name' => 'Lake Ward'])->assertSessionHasNoErrors();
        $save(['action' => 'delete', 'id' => $farZone])->assertNotFound();
        $save(['action' => 'add', 'names' => 'X Ward'], $this->id('LGEA-KEFFI'))->assertForbidden();
        $save(['action' => 'delete', 'id' => $zone])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('units')->where('id', $school)->value('zone_id'));
        $this->login('hq.admin');
        $this->get('/wards')->assertOk()->assertSee('Choose a local government');
        $save(['action' => 'add', 'names' => 'Hill Ward'], $this->id('LGEA-DOMA'))->assertSessionHasNoErrors();
    }

    public function test_charts_compare_local_governments_then_zones_schools_and_classes(): void
    {
        foreach (['lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/enrolment/charts')->assertForbidden();
            $this->get('/enrolment/poster?size=a4')->assertForbidden();
        }
        $this->login('hq.admin');
        [$by, $rows, $n] = $this->areas();
        $this->assertSame(['local government', $n['total'], $n['repeaters'], $n['dropouts']], [$by, $rows->sum('total'), $rows->sum('repeaters'), $rows->sum('dropouts')]);
        $this->assertTrue($rows->has('Lafia') && $rows->has('Karu'));
        $this->get('/enrolment/charts')->assertOk()->assertSee('Share of learners by local government')->assertSee('Age and gender')->assertSee('Repeaters and dropouts by local government')->assertSee('A0, very large poster')
            ->assertSee(number_format($rows['Karu']['total'] * 100 / $n['total'], 1).'%');
        $lafia = $this->id('LGEA-LAFIA');
        [$by, $zones, $l] = $this->areas(['lgea' => $lafia]);
        $this->assertSame(['ward', $rows['Lafia']['total']], [$by, $zones->sum('total')]);
        $this->assertSame(['Adogi', 'Agyaragun Tofa', 'Bakin Rijiya / Akurba / Sarkin Pada'], $zones->keys()->all());
        $zone = DB::table('units')->where('code', 'NS-LAF-001')->value('zone_id');
        [$by, $schools] = $this->areas(['lgea' => $lafia, 'zone' => $zone]);
        $this->assertSame(['school', $zones['Adogi']['total']], [$by, $schools->sum('total')]);
        [$by, $classes, $s] = $this->areas(['school' => $this->id('NS-LAF-001')]);
        $this->assertSame(['class', $s['total'], 2, 1], [$by, $classes->sum('total'), $classes['Primary 3']['repeaters'], $classes['Primary 3']['dropouts']]);
        $this->get('/enrolment')->assertOk()->assertSee('Enrolment by local government')->assertSee('Charts and poster');
        $this->get("/enrolment?lgea=$lafia")->assertOk()->assertSee('Enrolment by ward');
        $this->get('/enrolment?table=area&export=xlsx')->assertOk();
        // Every way of comparing adds up to the same total, whatever is chosen.
        foreach ([['by' => 'lgea'], ['by' => 'zone'], ['by' => 'school']] as $query) {
            [$by, $all] = $this->areas($query);
            $this->assertSame([EnrolmentReport::COMPARE[$query['by']], $n['total']], [$by, $all->sum('total')]);
        }
        $this->assertTrue($this->areas(['by' => 'zone'])[1]->has('Adogi, Lafia'));
        $this->assertCount(13, $this->areas(['by' => 'school'])[1]);
        $this->assertSame(['school', 3], [$this->areas(['lgea' => $lafia, 'by' => 'school'])[0], $this->areas(['lgea' => $lafia, 'by' => 'school'])[1]->count()]);
        $this->assertSame('ward', $this->areas(['lgea' => $lafia, 'by' => 'lgea'])[0], 'One local government cannot be compared with the others.');
        $wards = 0;
        foreach (DB::table('units')->where(['kind' => 'lgea', 'active' => 1])->where('code', 'like', 'LGEA-%')->pluck('id') as $each) {
            $wards += DB::table('zones')->where('unit_id', $each)->count();
        }
        $this->assertSame(147, $wards, 'The wards INEC lists for the state.');
        $this->get('/enrolment/charts?by=school')->assertOk()->assertSee('Share of learners by school')->assertSee('Compare by')->assertSee('by=school&amp;session='.$this->id('2026-2027', 'catalog').'&size=a0', false);
        $this->get("/enrolment/trends?lgea=$lafia&by=school")->assertOk()->assertSee('2025/2026 and 2026/2027 by school');
        $this->get('/enrolment/staffing?by=zone')->assertOk()->assertSee('Learners per teacher by ward')->assertSee('Adogi, Lafia');
        $this->get('/enrolment/charts?by=moon')->assertSessionHasErrors();
        // An office sees its own wards only. Without wards it compares its schools.
        $this->login('lafia.admin');
        $this->get('/enrolment/charts')->assertOk()->assertSee('Share of learners by ward')->assertSee('Adogi')->assertDontSee('Karu');
        $this->get('/enrolment/charts?lgea='.$this->id('LGEA-KARU'))->assertForbidden();
        $this->get('/enrolment/charts?zone='.DB::table('units')->where('code', 'NS-KEF-001')->value('zone_id'))->assertForbidden();
        DB::table('units')->where('parent_id', $lafia)->update(['zone_id' => null]);
        $this->assertSame('school', $this->areas()[0]);
    }

    public function test_the_poster_is_one_page_at_every_size_and_carries_the_figures(): void
    {
        $this->login('hq.admin');
        $total = $this->areas()[2]['total'];
        foreach (EnrolmentCharts::SIZES as $size => [, $w, $h]) {
            $pdf = $this->get("/enrolment/poster?size=$size")->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
            $this->assertSame(1, substr_count($pdf, '/Type /Page') - substr_count($pdf, '/Type /Pages'), $size);
            preg_match('/MediaBox \[\s*[\d.]+ [\d.]+ ([\d.]+) ([\d.]+)/', $pdf, $m);
            $this->assertEqualsWithDelta([$w * 72 / 25.4, $h * 72 / 25.4], [(float) $m[1], (float) $m[2]], 0.1);
        }
        $text = $this->pdfText($this->get('/enrolment/poster?size=a3')->getContent(), 'poster-test');
        foreach (['SCHOOL ENROLMENT 2026/2027', 'Share of learners by local government', 'Repeaters and dropouts', 'SAMPLE DATA', number_format($total), 'LAFIA'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        // The office's own name is the largest text of its poster, in capitals; a school's name is whole too.
        $c = ['session' => '2026/2027', 'by' => 'zone', 'areas' => [], 'ages' => [], 'sample' => false, 'source' => 'x', 'printed' => 'y', 'figures' => array_fill_keys(['total', 'male', 'female', 'orphans', 'repeaters', 'dropouts', 'noage'], 0)];
        foreach (['Akwanga LGEA' => 'AKWANGA LGEA', 'Sample North Zone, Nasarawa Eggon LGEA' => null, 'Central Pilot Primary School, New Karu, Karu LGEA' => 'CENTRAL PILOT PRIMARY SCHOOL, NEW KARU'] as $place => $shown) {
            preg_match_all('/font-size="([\d.]+)"[^>]*>([^<]+)</', EnrolmentCharts::poster(['place' => $place] + $c), $m);
            $sizes = array_filter(array_combine($m[2], array_map('floatval', $m[1])), fn ($t) => ! is_numeric($t), ARRAY_FILTER_USE_KEY);
            $this->assertStringContainsString(mb_strtoupper(explode(',', $place)[0]), array_search(max($sizes), $sizes));
            $shown && $this->assertSame($shown, array_search(max($sizes), $sizes));
        }
        $this->get('/enrolment/poster?size=a9')->assertSessionHasErrors();
        $this->assertSame(7, DB::table('audit_events')->where('action', 'report.poster')->count());
        // Names are data: nothing in them can become part of the drawing.
        $svg = EnrolmentCharts::share([['name' => '<script>x</script> "Zone"', 'male' => 1, 'female' => 1, 'total' => 2, 'repeaters' => 0, 'dropouts' => 0]], 400, 200);
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertNotFalse(simplexml_load_string(EnrolmentCharts::svg($svg, 400, 200, 'x')));
        // Many areas are cut to the biggest ones and the rest together; nothing is lost.
        $many = array_map(fn ($i) => ['name' => "S$i", 'male' => $i, 'female' => 0, 'total' => $i, 'repeaters' => 1, 'dropouts' => 0], range(1, 40));
        $cut = EnrolmentCharts::areas($many);
        $this->assertSame([EnrolmentCharts::MOST, 820, 40], [count($cut), array_sum(array_column($cut, 'total')), array_sum(array_column($cut, 'repeaters'))]);
        // Male and female of one age stand side by side on the same line; a gap stays for an age nobody has.
        $svg = EnrolmentCharts::ages([9 => [4, 6], 7 => [2, 0]], 1, 400, 200);
        preg_match_all('/<path d="M([\d.]+) ([\d.]+)V[^"]*" class="ch-mark ch-(male|female)"[^>]*data-tip="(\d+)\|(\d+) years/', $svg, $m, PREG_SET_ORDER);
        $this->assertSame([['male', '2', '7'], ['male', '4', '9'], ['female', '6', '9']], array_map(fn ($x) => [$x[3], $x[4], $x[5]], $m));
        $this->assertSame($m[1][2], $m[2][2]);
        $this->assertTrue((float) $m[1][1] < (float) $m[2][1] && (float) $m[0][1] < (float) $m[1][1]);
        $this->assertStringContainsString('>8</text>', $svg);
        // Names are in capitals; thirteen of them stand upright so that they stay large, and none is cut.
        $state = array_map(fn ($n) => ['name' => $n, 'male' => 5, 'female' => 5, 'total' => 10, 'repeaters' => 1, 'dropouts' => 1], ['Akwanga', 'Awe', 'Doma', 'Karu', 'Keana', 'Keffi', 'Kokona', 'Lafia', 'Nasarawa', 'Nasarawa Eggon', 'Obi', 'Toto', 'Wamba']);
        foreach ([EnrolmentCharts::share($state, 884, 314, 14), EnrolmentCharts::losses($state, 884, 264, 14)] as $svg) {
            $this->assertSame(14, substr_count($svg, 'rotate(-90)'));
            preg_match('/font-size="([\d.]+)"[^>]*>AKWANGA</', $svg, $big);
            $this->assertGreaterThan(17, (float) $big[1]);
            $this->assertStringContainsString('>EGGON<', $svg);
            $this->assertStringNotContainsString('...', $svg);
        }
        $this->assertStringNotContainsString('rotate', EnrolmentCharts::share(array_slice($state, 0, 5), 884, 314, 14));
        // Nobody yet: the charts say so.
        $this->assertStringContainsString('No learners to show yet', EnrolmentCharts::gender(0, 0, 100, 100).EnrolmentCharts::share([], 100, 100));
        $this->assertStringContainsString('No repeaters', EnrolmentCharts::losses([], 100, 100));
    }

    public function test_sessions_are_compared_with_the_same_figures_as_their_own_page(): void
    {
        foreach (['lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/enrolment/trends')->assertForbidden();
            $this->get('/enrolment/trends/poster?size=a4')->assertForbidden();
        }
        $this->login('hq.admin');
        $old = $this->areas(['session' => $this->id('2025-2026', 'catalog')])[2];
        $now = $this->areas()[2];
        $trend = new \App\Reports\EnrolmentTrend;
        $d = $trend->data($trend->filters(Request::create('/enrolment/trends', 'GET', ['last' => 'all'])));
        $this->assertSame([['2025/2026', $old['total'], null], ['2026/2027', $now['total'], $now['total'] - $old['total']]], array_map(fn ($r) => [$r['name'], $r['total'], $r['change']], $d['rows']));
        $this->assertSame([$old['total'], $now['total']], [array_sum(array_column($d['areas'], 'was')), array_sum(array_column($d['areas'], 'is'))]);
        $page = $this->get('/enrolment/trends')->assertOk()->assertSee('This session and the last')->assertSee('Last 5 sessions')->assertSee('Last 10 sessions')->assertSee('All sessions')->assertSee('The portal has 2 sessions so far')->assertSee('2025/2026 and 2026/2027 by local government');
        $page->assertSee(\App\Reports\EnrolmentTrend::percent($old['total'], $now['total']));
        foreach (['2', '10', 'all'] as $last) {
            $this->get("/enrolment/trends?last=$last")->assertOk();
        }
        $this->get('/enrolment/trends?last=7')->assertSessionHasErrors();
        $this->get('/enrolment/trends?session='.$this->id('2025-2026', 'catalog'))->assertOk()->assertSee('nothing to compare it with yet');
        $this->get('/enrolment/trends?table=areas&export=xlsx')->assertOk();
        $this->get('/enrolment/trends?table=sessions&export=pdf')->assertOk();
        $pdf = $this->get('/enrolment/trends/poster?last=all&size=a1')->assertOk()->getContent();
        $this->assertSame(1, substr_count($pdf, '/Type /Page') - substr_count($pdf, '/Type /Pages'));
        $text = $this->pdfText($pdf, 'trend-poster-test');
        foreach (['ENROLMENT 2025/2026 TO 2026/2027', 'Male and female', 'Repeaters and dropouts in each session', number_format($old['total'])] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        $this->login('lafia.admin');
        $this->get('/enrolment/trends')->assertOk()->assertSee('by ward')->assertDontSee('Karu');
        $this->get('/enrolment/trends?lgea='.$this->id('LGEA-KARU'))->assertForbidden();
        // Ups and downs are told plainly; a start from zero has no percentage.
        $this->assertSame(['+25.0%', '-50.0%', '+0.0%', '-', '+5', '-3'], [\App\Reports\EnrolmentTrend::percent(4, 5), \App\Reports\EnrolmentTrend::percent(4, 2), \App\Reports\EnrolmentTrend::percent(4, 4), \App\Reports\EnrolmentTrend::percent(0, 4), \App\Reports\EnrolmentTrend::signed(5), \App\Reports\EnrolmentTrend::signed(-3)]);
    }

    public function test_staff_are_compared_with_learners(): void
    {
        foreach (['lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/enrolment/staffing')->assertForbidden();
            $this->get('/enrolment/staffing/poster?size=a4')->assertForbidden();
        }
        $this->login('hq.admin');
        $read = function (array $query = []) {
            $report = new \App\Reports\StaffingReport;

            return $report->data($report->filters(Request::create('/enrolment/staffing', 'GET', $query)));
        };
        $d = $read();
        // 35 sample staff, of whom the school clerks do not teach.
        $clerks = DB::table('appointments as a')->join('catalog as w', 'w.id', 'a.work')->join('people as p', 'p.id', 'a.person_id')->where(['a.current' => 1, 'w.eligible' => 0])->where('p.extra', 'like', '%"sample":true%')->count();
        $this->assertGreaterThan(0, $clerks);
        $this->assertSame([35, 35 - $clerks, $clerks, 35, 13, $this->areas()[2]['total']], [$d['sum']['staff'], $d['sum']['teachers'], $d['sum']['others'], $d['sum']['male'] + $d['sum']['female'], $d['sum']['schools'], $d['sum']['learners']]);
        $this->assertSame(round($d['sum']['learners'] / $d['sum']['teachers'], 1), $d['sum']['ratio']);
        $this->assertEqualsWithDelta(100, array_sum(array_column($d['rows'], 'is')), 1);
        $this->get('/enrolment/staffing')->assertOk()->assertSee('Learners per teacher by local government')->assertSee('Share of teachers and share of learners')->assertSee('Staff by gender');
        $this->get('/enrolment/staffing?export=xlsx')->assertOk();
        $text = $this->pdfText($this->get('/enrolment/staffing/poster?size=a2')->assertOk()->getContent(), 'staff-poster-test');
        foreach (['STAFF AND LEARNERS 2026/2027', 'Learners per teacher', 'Staff by gender'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        // A school without a teacher is told as such, not as zero.
        $school = $this->id('NS-KRU-001');
        $this->assertSame(['school', 1, 'Central Pilot Primary School, New Karu'], [$read(['school' => $school])['by'], count($read(['school' => $school])['rows']), $read(['school' => $school])['rows'][0]['name']]);
        DB::table('postings')->where(['unit_id' => $school, 'current' => 1])->update(['current' => null, 'ends' => today()->toDateString()]);
        $this->assertNull($read(['school' => $school])['sum']['ratio']);
        $this->get("/enrolment/staffing?school=$school")->assertOk()->assertSee('No teacher');
        $this->login('lafia.admin');
        $this->get('/enrolment/staffing')->assertOk()->assertSee('by ward')->assertDontSee('Karu');
    }
}
