<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Arms are registered by the school; admission offers them only for a class that has them; offices act through impersonation. */
class ClassArmsTest extends OperationsTestCase
{
    private int $school;

    private int $session;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->school = $this->id('NS-KRU-001');
        $this->session = $this->id('2026-2027', 'catalog');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function add(array $levels, array $arms, string $other = '')
    {
        return $this->from('/class-arms')->post('/class-arms', ['action' => 'add', 'school' => $this->school, 'levels' => array_map(fn ($l) => $this->id($l, 'catalog'), $levels), 'arms' => $arms, 'other' => $other]);
    }

    private function arms(string $level): array
    {
        return DB::table('school_arms')->where(['unit_id' => $this->school, 'level' => $this->id($level, 'catalog')])->orderBy('arm')->pluck('id', 'arm')->all();
    }

    private function admit(string $level, ?int $arm, string $first)
    {
        return $this->from('/learners/bulk')->post('/learners/bulk', ['method' => 'typed', 'school' => $this->school, 'session' => $this->session, 'class' => 'l:'.$this->id($level, 'catalog'), 'arm' => $arm,
            'rows' => json_encode([['line' => 1, 'first_name' => $first, 'middle_name' => '', 'surname' => 'Armtest', 'gender' => 'gender-female', 'religion' => '']])]);
    }

    private function learners(string $class): int
    {
        return DB::table('placements as p')->join('class_groups as c', 'c.id', 'p.class_id')->where(['c.unit_id' => $this->school, 'c.session' => $this->session, 'c.name' => $class, 'p.current' => 1])->count();
    }

    public function test_the_school_registers_arms_and_admission_offers_only_those(): void
    {
        $this->login('cpk.emis');
        $this->get('/class-arms')->assertOk()->assertSee('You can register arms')->assertSee('Primary 4A');
        $this->get('/learners/bulk')->assertOk()->assertSee('Classes and arms');
        // A class without arms takes learners directly and refuses an arm.
        $this->admit('level-primary-1', null, 'Before')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->learners('Primary 1'));
        $this->admit('level-primary-2', $this->arms('level-primary-4')['A'], 'Wrong')->assertSessionHasErrors();
        // Nothing chosen, a bad name, and a class of another school type are refused.
        $this->add([], ['A'])->assertSessionHasErrors();
        $this->add(['level-primary-1'], [])->assertSessionHasErrors();
        $this->add(['level-primary-1'], [], 'A/B')->assertSessionHasErrors();
        $this->add(['level-junior-secondary-1'], ['A'])->assertSessionHasErrors();
        // Many classes and arms at once. Learners of the class without arms go into its first arm.
        $this->add(['level-primary-1', 'level-primary-2'], ['A', 'B'], 'gold, b')->assertSessionHasNoErrors();
        $this->assertStringContainsString('1 learner from Primary 1, now in Primary 1A', session('status'));
        $this->assertSame(['A', 'B', 'Gold'], array_keys($this->arms('level-primary-1')));
        $this->assertSame([0, 1], [$this->learners('Primary 1'), $this->learners('Primary 1A')]);
        $this->assertTrue(DB::table('class_groups')->where(['unit_id' => $this->school, 'session' => $this->session, 'name' => 'Primary 2 Gold'])->exists(), 'Ready for teachers before anyone is admitted.');
        // Now the arm must be chosen, from that class.
        $this->admit('level-primary-1', null, 'None')->assertSessionHasErrors();
        $this->admit('level-primary-1', $this->arms('level-primary-2')['A'], 'Other')->assertSessionHasErrors();
        $this->admit('level-primary-1', $this->arms('level-primary-1')['B'], 'Right')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->learners('Primary 1B'));
        $this->get('/learners/bulk')->assertSee('Primary 1 (3 arms)')->assertSee('Primary 1 Gold');
    }

    public function test_arms_are_renamed_and_only_unused_ones_deleted_and_old_sessions_stay(): void
    {
        $this->login('cpk.head');
        $this->add(['level-primary-3'], ['A', 'B'])->assertSessionHasNoErrors();
        $arms = $this->arms('level-primary-3');
        $old = DB::table('class_groups')->insertGetId(['unit_id' => $this->school, 'session' => $this->id('2025-2026', 'catalog'), 'level' => $this->id('level-primary-3', 'catalog'), 'name' => 'Primary 3A', 'arm' => $arms['A']]);
        DB::table('catalog')->where('code', '2025-2026')->update(['status' => 'closed']);
        $this->admit('level-primary-3', $arms['A'], 'Stays')->assertSessionHasNoErrors();
        $post = fn (string $action, int $arm, array $more = []) => $this->from('/class-arms')->post('/class-arms', ['action' => $action, 'school' => $this->school, 'arm_id' => $arm] + $more);
        $post('rename', $arms['A'], ['name' => 'B'])->assertSessionHasErrors();
        $post('rename', $arms['A'], ['name' => 'diamond'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->learners('Primary 3 Diamond'));
        $this->assertSame('Primary 3A', DB::table('class_groups')->where('id', $old)->value('name'));
        $post('delete', $arms['A'])->assertSessionHasErrors();
        $post('delete', $arms['B'])->assertSessionHasNoErrors();
        $this->assertSame(['Diamond'], array_keys($this->arms('level-primary-3')));
        $this->assertFalse(DB::table('class_groups')->where(['unit_id' => $this->school, 'session' => $this->session, 'name' => 'Primary 3B'])->exists());
        // The arm of another school is out of reach.
        $other = DB::table('school_arms')->insertGetId(['unit_id' => $this->id('NS-KEF-001'), 'level' => $this->id('level-primary-3', 'catalog'), 'arm' => 'A']);
        $post('delete', $other)->assertNotFound();
        // Arms carry into the next session by themselves.
        DB::table('catalog')->where('type', 'session')->update(['eligible' => 0]);
        $next = DB::table('catalog')->insertGetId(['type' => 'session', 'code' => 'arm-next', 'name' => '2030/2031', 'active' => 1, 'eligible' => 1]);
        $this->get('/class-arms')->assertOk()->assertSee('Primary 3 Diamond');
        $this->assertTrue(DB::table('class_groups')->where(['unit_id' => $this->school, 'session' => $next, 'name' => 'Primary 3 Diamond'])->exists());
    }

    public function test_headquarters_and_the_lgea_office_add_arms_and_admit_in_their_own_schools(): void
    {
        $this->login('cpk.teacher');
        $this->add(['level-primary-5'], ['A'])->assertForbidden();
        $this->login('keffi.admin');
        $this->get('/class-arms?school='.$this->school)->assertNotFound();
        $this->add(['level-primary-5'], ['A'])->assertForbidden();
        foreach (['hq.admin' => 'A', 'karu.admin' => 'B', 'hq.emis' => 'C'] as $login => $arm) {
            $this->login($login);
            $this->get('/class-arms')->assertOk()->assertSee('Choose a school');
            $this->get('/class-arms?school='.$this->school)->assertOk()->assertSee('You can register arms');
            $this->add(['level-primary-5'], [$arm])->assertSessionHasNoErrors();
            $this->admit('level-primary-5', $this->arms('level-primary-5')[$arm], 'Office'.$arm)->assertSessionHasNoErrors();
            $this->assertSame(1, $this->learners("Primary 5$arm"));
        }
    }
}
