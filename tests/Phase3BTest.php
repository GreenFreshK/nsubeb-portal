<?php

namespace Tests;

use App\Impersonation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Phase 3B acceptance: one-click entry from the directories with every Phase 2 safeguard, live scoped directory
 * counts that match docs/SAMPLE_DATA_EXPECTED.md, and exports whose cells and fingerprints equal the screen.
 * Runs on the Nasarawa sample data inside nsubebtest (nsubeb:demo-seed), rolled back after each test.
 */
class Phase3BTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The Demo State is seeded inside the test transaction and rolled back, like ShellTest and DemoStateTest.
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('nsubeb:demo-seed'));
    }

    private function demo(string $login): User
    {
        return User::whereEmail($login.'@demo.nsubeb.invalid')->firstOrFail();
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs($this->demo($login));
    }

    /** The per-school table in docs/SAMPLE_DATA_EXPECTED.md: code => [learners, open, withdrawn, staff, lgea]. */
    private function expected(): array
    {
        $rows = [];
        foreach (file(base_path('docs/SAMPLE_DATA_EXPECTED.md')) as $line) {
            if (preg_match('/^\|\s*(NS-[A-Z]+-\d+)\s*\|(.+)\|\s*$/', trim($line), $m)) {
                $cells = array_map('trim', explode('|', $m[2]));
                preg_match('/^(?:(\d+) with logins \+ )?(\d+)\/(\d+), (\d+)$/', $cells[3], $l);
                $learners = (int) $l[1] + (int) $l[2] + (int) $l[3];
                $rows[$m[1]] = [$learners, $learners - (int) $l[4], (int) $l[4], (int) $cells[4], $cells[1]];
            }
        }
        $this->assertNotEmpty($rows, 'Expected table missing');

        return $rows;
    }

    private function fingerprint(string $html): string
    {
        $this->assertSame(1, preg_match('/Fingerprint ([0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4})/', $html, $m));

        return $m[1];
    }

    public function test_hq_enters_a_school_in_one_request_and_returns_to_the_directory()
    {
        $hq = $this->demo('hq.admin');
        $dps = $this->id('NS-KRU-001');
        $this->login('hq.admin');
        $page = $this->get('/schools')->assertOk()->assertSee('Central Pilot Primary School, New Karu')->assertSee('data-open="enter-'.$dps.'"', false)
            ->assertDontSee('name="reason', false)->assertSee('Office user');
        // The target is the eligible office user with the widest permission breadth at the unit, computed independently.
        $breadth = DB::table('assignments as a')->join('roles as r', 'r.id', 'a.role_id')->join('permission_role as pr', 'pr.role_id', 'a.role_id')->join('users as u', 'u.id', 'a.user_id')
            ->where(['a.unit_id' => $dps, 'r.active' => 1, 'u.active' => 1])->whereNull('a.revoked_at')->groupBy('a.user_id')->selectRaw('a.user_id, count(distinct pr.permission_id) n')
            ->orderByDesc('n')->orderBy('a.user_id')->get()->first(fn ($row) => Impersonation::refusal($hq, User::find($row->user_id), 'act') === null);
        $target = Impersonation::candidates($hq, $dps)->first();
        $this->assertSame((int) $breadth->user_id, (int) $target->id);
        $this->assertSame($this->demo('cpk.head')->id, (int) $target->id);
        // One request without a reason: default mode from policy, landing on the target's dashboard.
        $this->post('/impersonation', ['target' => $target->id, 'return_to' => '/schools?status=active'])->assertRedirect('/dashboard');
        $this->assertSame((int) $target->id, auth()->id());
        $row = DB::table('impersonation_sessions')->where('actor_id', $hq->id)->latest('id')->first();
        $this->assertSame('act', $row->mode);
        $audit = DB::table('audit_events')->where(['action' => 'impersonation.start', 'actor_id' => $hq->id, 'on_behalf_of' => $target->id])->latest('id')->first();
        $this->assertNotNull($audit);
        $this->get('/dashboard')->assertOk()->assertSee('Impersonation mode:')->assertSee('Exit & Return to NSUBEB')->assertSee('Central Pilot Primary School, New Karu')->assertSee('Total enrolment');
        // Exit returns to the originating directory page, with both identities in the audit trail.
        $this->post('/impersonation/stop')->assertRedirect('/schools?status=active');
        $this->assertSame($hq->id, auth()->id());
        $this->assertSame(1, DB::table('audit_events')->where(['action' => 'impersonation.stop', 'actor_id' => $hq->id, 'on_behalf_of' => $target->id])->count());
    }

    public function test_lgea_admin_enters_own_school_only_and_direct_post_is_refused()
    {
        $dps = $this->id('NS-KRU-001');
        $scp = $this->id('NS-LAF-001');
        $this->login('karu.admin');
        $this->get('/schools')->assertOk()->assertSee('Central Pilot Primary School, New Karu')->assertDontSee('Lafia East Pilot Primary School')
            ->assertSee('data-open="enter-'.$dps.'"', false)->assertDontSee('data-open="enter-'.$scp.'"', false)->assertDontSee('Office user');
        $this->get('/lgeas')->assertOk()->assertSee('Karu LGEA')->assertDontSee('Lafia LGEA');
        $this->get('/schools?lgea='.$this->id('LGEA-LAFIA'))->assertForbidden();
        $this->get('/learners?unit='.$scp)->assertForbidden();
        // A crafted POST for a school outside the LGEA is refused by the unchanged Phase 2 rule, and audited.
        $this->post('/impersonation', ['target' => $this->demo('lep.head')->id])->assertForbidden();
        $this->assertSame(1, DB::table('audit_events')->where(['action' => 'impersonation.refused', 'actor_id' => $this->demo('karu.admin')->id])->count());
        $this->post('/impersonation', ['target' => $this->demo('cpk.head')->id])->assertRedirect('/dashboard');
        $this->assertSame($this->demo('cpk.head')->id, auth()->id());
    }

    public function test_default_mode_follows_the_policy_and_act_mode_still_blocks_protected_actions()
    {
        $dps = $this->id('NS-KRU-001');
        $ac = $this->academic($dps, 'p3b');
        $this->login('hq.emis');
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'code' => 'qa-p3b-scheme', 'title' => 'QA', 'effective' => today()->subYear()->toDateString(), 'pass_mark' => 40, 'behaviour_scale' => 0,
            'components' => "ca1, Test, 40\nexam, Exam, 60", 'bands' => "50, P, Pass\n0, F, Fail"])->assertSessionHasNoErrors();
        // Phase 4A: a second HQ officer publishes.
        $this->login('hq.admin');
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'id' => DB::table('definitions')->where('code', 'qa-p3b-scheme')->value('id'), 'action' => 'publish']);
        $sheet = DB::transaction(fn () => app(\App\Results::class)->sheet($ac['class'], $ac['term'], true));
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'approved']);

        $hq = $this->demo('hq.admin');
        $this->assertSame('act', Impersonation::defaultMode($hq));
        $this->login('hq.admin');
        $this->post('/impersonation', ['target' => $this->demo('cpk.head')->id])->assertRedirect('/dashboard');
        $this->assertSame('act', DB::table('impersonation_sessions')->latest('id')->value('mode'));
        $this->post('/account/password', ['current_password' => 'x', 'password' => str_repeat('n', 16), 'password_confirmation' => str_repeat('n', 16)])->assertForbidden();
        $this->post('/results', ['action' => 'release', 'class' => $ac['class'], 'term' => $ac['term']])->assertForbidden();
        $this->assertSame('approved', DB::table('result_sheets')->find($sheet->id)->state);
        $this->post('/impersonation/stop')->assertRedirect('/dashboard');

        // Policy set to view at the HQ unit: the default follows it.
        DB::table('scope_rules')->insert(['unit_id' => $this->id('HQ'), 'policy' => 'impersonation_default_mode', 'amount' => 0, 'locked' => 0, 'effective' => today()->toDateString(), 'officer' => $hq->id, 'created_at' => now()]);
        $this->assertSame('view', Impersonation::defaultMode($hq));
        $this->login('hq.admin');
        $this->get('/schools')->assertOk()->assertSee('value="view" checked', false);
        $this->post('/impersonation', ['target' => $this->demo('cpk.head')->id])->assertRedirect('/dashboard');
        $this->assertSame('view', DB::table('impersonation_sessions')->latest('id')->value('mode'));
    }

    public function test_directory_counts_equal_the_expected_demo_state()
    {
        $exp = $this->expected();
        $this->login('hq.admin');
        $html = $this->get('/schools')->assertOk()->getContent();
        $open = array_sum(array_column($exp, 1));
        $this->assertSame(13, count($exp));
        $this->assertSame(200, $open);
        // Stat cards: total, active, inactive or closed, learners with an open enrolment. Retired fixtures are not counted.
        $this->assertMatchesRegularExpression('/Total schools<\/span>\s*<strong>13<\/strong>/', $html);
        $this->assertMatchesRegularExpression('/Inactive or closed<\/span>\s*<strong>0<\/strong>/', $html);
        $this->assertMatchesRegularExpression('/Total learners<\/span>\s*<strong>'.$open.'<\/strong>/', $html);
        $rows = collect((new \App\Reports\SchoolsReport)->rows([]))->keyBy('code');
        foreach ($exp as $code => [$learners, $openCount, $withdrawn, $staff]) {
            $this->assertSame($openCount, $rows[$code]['learners'], "$code learners");
            $this->assertSame($staff, $rows[$code]['staff'], "$code staff");
        }
        // LGEA summary on the HQ dashboard and the LGEA directory; empty LGEAs still appear.
        $lgeas = collect((new \App\Reports\LgeasReport)->rows([]))->keyBy('code');
        $karu = collect($exp)->where(4, 'Karu');
        $this->assertSame(3, $lgeas['LGEA-KARU']['schools']);
        $this->assertSame($karu->sum(1), $lgeas['LGEA-KARU']['learners']);
        $this->assertSame(0, $lgeas['LGEA-AWE']['schools']);
        $this->get('/dashboard')->assertOk()->assertSee('Schools by LGEA')->assertSee('Awe LGEA');

        // The school learner and staff directories, as the head teacher (own school only).
        [$learners, $openCount, $withdrawn, $staff] = $exp['NS-KRU-001'];
        $this->login('cpk.head');
        $html = $this->get('/learners')->assertOk()->assertSee('Admit learner')->assertSee('Bulk admission')->assertDontSee('LEA Primary School Nyanya-Gwandara')->getContent();
        foreach (['Total' => $learners, 'Active' => $openCount, 'Inactive' => $withdrawn] as $label => $n) {
            $this->assertMatchesRegularExpression('/<span>'.$label.'<\/span><strong>'.$n.'<\/strong>/', $html, "learner tile $label");
        }
        $html = $this->get('/staff')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<span>Total<\/span><strong>'.$staff.'<\/strong>/', $html);
        $this->assertMatchesRegularExpression('/<span>Inactive<\/span><strong>0<\/strong>/', $html);
        $this->get('/staff?work=non-teaching')->assertOk()->assertSee('of 1');
        $split = DB::table("enrolments as e")->join("people as p", "p.id", "e.person_id")->join("catalog as g", "g.id", "p.gender")->where(["e.unit_id" => $this->id("NS-KRU-001"), "e.current" => 1])->whereNull("e.closed_on")->groupBy("g.code")->pluck(DB::raw("count(*)"), "g.code");
        $this->assertSame($openCount, (int) $split->sum());
        $this->get("/dashboard")->assertOk()->assertSee("Male ".$split["gender-male"]." · Female ".$split["gender-female"])->assertSee('Non-teaching 1');
    }

    public function test_exports_match_the_screen_and_need_the_export_permission()
    {
        $this->login('hq.admin');
        $screen = $this->fingerprint($this->get('/schools?status=active')->assertOk()->getContent());
        $result = (new \App\Reports\SchoolsReport)->result(\Illuminate\Http\Request::create('/schools', 'GET', ['status' => 'active']));
        $this->assertSame($screen, $result->fingerprint);

        $xlsx = $this->get('/schools?status=active&export=xlsx')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = storage_path('app/private/p3b-test.xlsx');
        file_put_contents($path, $xlsx->getContent());
        $sheet = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false, false);
        unlink($path);
        $head = collect($sheet)->search(fn ($line) => $line[0] === 'Code');
        $this->assertNotFalse($head);
        $this->assertContains($screen, array_column($sheet, 1));
        foreach ($result->matrix() as $i => $row) {
            $this->assertSame($row, array_slice($sheet[$head + 1 + $i], 0, count($row)), "Excel row $i");
        }
        $this->assertSame(['Total', $result->totals['learners'], $result->totals['staff']], [$sheet[$head + 1 + count($result->rows)][0], $sheet[$head + 1 + count($result->rows)][6], $sheet[$head + 1 + count($result->rows)][7]]);

        $pdf = $this->get('/schools?status=active&export=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $text = $this->pdfText($pdf->getContent(), 'p3b-test');
        $this->assertStringContainsString('Fingerprint '.$screen, $text);
        $this->assertStringContainsString('Page 1 of 1', $text);
        $this->assertStringContainsString('Akwanga Pilot Primary School', $text);

        $csv = $this->get('/schools?status=active&export=csv')->assertOk()->getContent();
        $this->assertStringContainsString('Fingerprint,'.$screen, $csv);
        $this->assertSame(3, DB::table('audit_events')->where(['action' => 'report.export', 'actor_id' => $this->demo('hq.admin')->id])->where('details', 'like', '%'.$screen.'%')->count());

        // A monitoring officer can view learners but holds no reports.export: the page shows no buttons and exports are refused.
        $officer = User::create(['name' => 'Karu Monitoring Officer', 'email' => 'qa-karu-monitor@example.invalid', 'password' => bin2hex(random_bytes(8))])->fresh();
        DB::table('assignments')->insert(['user_id' => $officer->id, 'role_id' => $this->id('lgea-monitoring-officer', 'roles'), 'unit_id' => $this->id('LGEA-KARU'), 'created_at' => now(), 'updated_at' => now()]);
        $this->flushSession()->actingAs($officer);
        $this->get('/learners')->assertOk()->assertDontSee('export=xlsx');
        $this->get('/learners?export=xlsx')->assertForbidden();
        $this->get('/schools?export=pdf')->assertForbidden();
    }
}
