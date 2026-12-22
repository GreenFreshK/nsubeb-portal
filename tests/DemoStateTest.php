<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Impersonation;
use App\Models\User;
use App\Registry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Phase 4A: the seeded Nasarawa sample data (brief section 45, revised). Counts are in docs/SAMPLE_DATA_EXPECTED.md.
class DemoStateTest extends OperationsTestCase
{
    private function demo(string $login): User
    {
        return User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail();
    }

    private function schools(User $u): array
    {
        return app(Registry::class)->units($u)->where('kind', 'school')->orderBy('code')->pluck('code')->all();
    }

    public function test_demo_seed_creates_expected_state_idempotently()
    {
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
        $first = DemoSeed::counts();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
        $this->assertSame($first, DemoSeed::counts(), 'A second run must not create or change any record.');

        // Organisation: 13 LGEAs under HQ, each linked to its LGA; schools under their LGEA.
        $lgeas = DB::table('units as u')->join('units as p', 'p.id', 'u.parent_id')->join('lgas as l', 'l.id', 'u.lga_id')->where(['u.kind' => 'lgea', 'u.active' => 1])->where('u.code', 'like', 'LGEA-%')
            ->orderBy('u.code')->get(['u.code', 'u.name', 'p.code as parent', 'l.code as lga', 'u.responsibility']);
        $this->assertCount(13, $lgeas);
        $this->assertSame(['HQ'], $lgeas->pluck('parent')->unique()->values()->all());
        $this->assertSame('Karu LGEA', $lgeas->firstWhere('code', 'LGEA-KARU')->name);
        $this->assertSame('Headquarters: New Karu', $lgeas->firstWhere('code', 'LGEA-KARU')->responsibility);
        $this->assertSame('Headquarters: Garaku', $lgeas->firstWhere('code', 'LGEA-KOKONA')->responsibility);
        $this->assertSame(DB::table('lgas')->orderBy('code')->pluck('code')->all(), $lgeas->pluck('lga')->sort()->values()->all());
        $levels = fn ($code) => DB::table('school_levels as s')->join('catalog as c', 'c.id', 's.education')->join('units as u', 'u.id', 's.unit_id')->where('u.code', $code)->orderBy('c.code')->pluck('c.code')->all();
        $this->assertSame(['education-early-childhood', 'education-primary'], $levels('NS-KRU-001'));
        $this->assertSame(['education-junior-secondary'], $levels('NS-KRU-003'));
        $this->assertSame(['education-early-childhood', 'education-primary'], $levels('NS-LAF-001'), 'Every primary school has ECCE.');
        $this->assertSame('To be confirmed by NSUBEB', json_decode(DB::table('school_profiles')->where('unit_id', $this->id('NS-KEF-001'))->value('extra'), true)['verification']);

        // Scopes through the normal RBAC.
        $this->assertSame(['NS-LAF-001', 'NS-LAF-002', 'NS-LAF-003'], $this->schools($this->demo('lafia.admin')));
        $this->assertSame(['NS-KRU-001', 'NS-KRU-002', 'NS-KRU-003'], $this->schools($this->demo('karu.admin')));
        $this->assertCount(13, $this->schools($this->demo('hq.admin')));
        $this->assertSame(['NS-KRU-001'], $this->schools($this->demo('cpk.head')));
        $this->assertTrue(app(Registry::class)->root($this->demo('hq.emis'), 'references.manage'));
        $this->assertTrue(app(Registry::class)->root($this->demo('hq.officer2'), 'grading.manage'));
        $this->assertFalse(app(Registry::class)->root($this->demo('hq.officer2'), 'calendar.reopen'));

        // Staff and learners go through the registry and are sample-tagged; logins are linked.
        $staff = DB::table('people as p')->join('postings as h', 'h.person_id', 'p.id')->join('units as u', 'u.id', 'h.unit_id')->where(['p.kind' => 'staff', 'h.current' => 1])->where('p.extra', 'like', '%"sample":true%')->pluck('u.code', 'p.official');
        $this->assertSame('NS-KRU-001', $staff['NS-CPK-TEACHER']);
        $this->assertSame('NS-KRU-003', $staff['NS-GJK-HEAD']);
        $this->assertCount(35, $staff);
        $learners = DB::table('people as p')->join('enrolments as e', 'e.person_id', 'p.id')->join('units as u', 'u.id', 'e.unit_id')->where('e.admission', 'like', 'NS-KRU-001-L%')->whereNotNull('p.user_id')->pluck('u.code');
        $this->assertCount(27, $learners, 'Every sample learner has an account.');
        $this->assertSame(['NS-KRU-001'], $learners->unique()->values()->all());
        $this->assertSame(0, DB::table('people')->where('extra', 'like', '%"sample":true%')->where(fn ($q) => $q->where('first_name', 'like', '%Demo%')->orWhere('surname', 'like', '%Demo%'))->count());
        // Accounts exist with unusable random passwords until nsubeb:demo-passwords runs.
        $this->assertFalse(\Illuminate\Support\Facades\Auth::validate(['email' => 'hq.admin'.DemoSeed::DOMAIN, 'password' => '']));

        // Impersonation over the sample tree follows brief section 44.
        $hq = $this->demo('hq.admin');
        $lafia = $this->demo('lafia.admin');
        $this->assertNull(Impersonation::refusal($hq, $lafia, 'view'));
        $this->assertNull(Impersonation::refusal($lafia, $this->demo('lep.head'), 'act'));
        $this->assertNotNull(Impersonation::refusal($lafia, $this->demo('cpk.head'), 'view'));
        $this->assertNotNull(Impersonation::refusal($this->demo('cpk.head'), $this->demo('cpk.teacher'), 'view'));
        $this->assertNull(Impersonation::refusal($hq, $this->demo('cpk.learner1'), 'view'));

        // Earlier fixtures are retired, not deleted.
        $this->assertGreaterThan(0, DB::table('units')->where('code', 'like', 'DEV-%')->count());
        $this->assertSame(0, DB::table('units')->where('active', 1)->where(fn ($q) => $q->where('code', 'like', 'DEV-%')->orWhere('code', 'like', 'DEMO-%'))->count());
    }

    public function test_demo_passwords_refuses_outside_local_dev()
    {
        $this->assertSame(1, Artisan::call('nsubeb:demo-passwords'));
        $this->assertStringContainsString('Refusing', Artisan::output());
    }
}
