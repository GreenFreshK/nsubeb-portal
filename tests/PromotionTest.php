<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use App\Promotion;
use App\Reports\EnrolmentReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Promotion, repeating, dropout, double promotion and finishing a school, and the enrolment figures that come from them. */
class PromotionTest extends OperationsTestCase
{
    private int $school;

    private int $old;

    private int $new;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->school = $this->id('NS-LAF-001');
        $this->old = $this->id('2025-2026', 'catalog');
        $this->new = $this->id('2026-2027', 'catalog');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function classId(string $name, ?int $session = null): ?int
    {
        return DB::table('class_groups')->where(['unit_id' => $this->school, 'session' => $session ?? $this->old, 'name' => $name])->value('id');
    }

    private function pupils(string $name, ?int $session = null): array
    {
        return DB::table('placements')->where(['class_id' => $this->classId($name, $session), 'current' => 1])->orderBy('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all();
    }

    private function arm(string $level, string $arm): int
    {
        return (int) DB::table('school_arms')->where(['unit_id' => $this->school, 'level' => $this->id($level, 'catalog'), 'arm' => $arm])->value('id');
    }

    private function decide(string $action, string $class, array $people, array $more = [], ?int $session = null)
    {
        return $this->from('/promotions')->post('/promotions', ['action' => $action, 'school' => $this->school, 'class' => $this->classId($class, $session), 'people' => $people] + $more);
    }

    private function undo(int $person)
    {
        return $this->from('/promotions')->post('/promotions', ['action' => 'undo', 'school' => $this->school, 'id' => DB::table('promotions')->where(['person_id' => $person, 'live' => 1])->value('id')]);
    }

    private function figures(array $query = []): array
    {
        $report = new EnrolmentReport;
        $r = Request::create('/enrolment', 'GET', $query);
        $f = $report->filters($r);

        return $report->figures($f) + ['tables' => collect(EnrolmentReport::TABLES)->map(fn ($t, $k) => collect($report->only($k)->result($r)->rows)->keyBy('name')->all())->all()];
    }

    public function test_each_learner_is_promoted_repeats_or_drops_out(): void
    {
        foreach (['lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/promotions')->assertForbidden();
            $this->decide('promoted', 'Primary 1A', $this->pupils('Primary 1A'))->assertForbidden();
        }
        $this->login('cpk.head');
        $this->get('/promotions?school='.$this->school)->assertForbidden();
        $this->login('lep.emis');
        $this->get('/promotions')->assertOk()->assertSee('Primary 1A')->assertSee('30 still to decide')->assertSee('Complete');
        $page = $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertOk()->assertSee('6 learners to decide')->assertSee('Promote to Primary 2')->assertSee('Repeating')->assertSee('Dropped out');
        $page->assertSee('selected>Primary 2A</option>', false);
        [$a, $b, $c, $d, $e, $g] = $this->pupils('Primary 1A');
        $two = ['arm' => ['promoted' => $this->arm('level-primary-2', 'B'), 'repeated' => $this->arm('level-primary-1', 'A')]];
        // The arm and the reason are asked for; learners of another class are refused.
        $this->decide('promoted', 'Primary 1A', [$a])->assertSessionHasErrors();
        $this->decide('promoted', 'Primary 1A', [])->assertSessionHasErrors();
        $this->decide('promoted', 'Primary 1A', [$this->pupils('Primary 1B')[0]], $two)->assertSessionHasErrors();
        $this->decide('dropout', 'Primary 1A', [$a])->assertSessionHasErrors();
        // The reason comes from the list: nothing is typed, and "Other" is not offered.
        $page->assertSee('Choose the reason')->assertSee('Not known')->assertDontSee('>Other</option>', false)->assertDontSee('note[dropout]', false);
        $this->decide('dropout', 'Primary 1A', [$a], ['note' => ['dropout' => 'Typed']])->assertSessionHasErrors();
        $this->decide('completed', 'Primary 1A', [$a])->assertSessionHasErrors();
        $this->decide('double', 'Primary 1A', [$a], ['level' => $this->id('level-primary-2', 'catalog'), 'note' => ['double' => 'Bright']])->assertSessionHasErrors();
        $this->assertCount(6, $this->pupils('Primary 1A'));

        $id = DB::table('people')->where('id', $a)->value('identifier');
        $this->decide('promoted', 'Primary 1A', [$a, $b, $c], $two)->assertSessionHasNoErrors();
        $this->assertSame([$a, $b, $c], $this->pupils('Primary 2B', $this->new));
        $this->assertSame($id, DB::table('people')->where('id', $a)->value('identifier'));
        $this->decide('promoted', 'Primary 1A', [$a], $two)->assertSessionHasErrors();
        $this->decide('repeated', 'Primary 1A', [$d], $two)->assertSessionHasNoErrors();
        $this->assertSame([$d], $this->pupils('Primary 1A', $this->new));
        $this->decide('dropout', 'Primary 1A', [$e], ['reason' => $this->id('dropout_reason-early-marriage', 'catalog'), 'note' => ['dropout' => 'Typed']])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('promotions')->where(['person_id' => $e, 'live' => 1])->value('note'));
        $state = DB::table('enrolments as e')->join('catalog as c', 'c.id', 'e.enrolment')->where(['e.person_id' => $e, 'e.current' => 1])->first(['c.code', 'e.closed_on']);
        $this->assertSame(['enrolment-dropped-out', today()->toDateString()], [$state->code, $state->closed_on]);
        $user = DB::table('people')->where('id', $e)->value('user_id');
        $this->assertSame(0, (int) DB::table('users')->where('id', $user)->value('active'));
        $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertOk()->assertSee('1 learner to decide')->assertSee('Decided (5)')->assertSee('Early marriage');
        // The old class keeps its history: last session's list is unchanged.
        $sheet = (object) ['id' => 0, 'class_id' => $this->classId('Primary 1A'), 'term_id' => $this->id('2025-2026-t3', 'catalog')];
        $this->assertCount(6, \App\Results::learners($sheet));
        // A dropout cannot be recorded on the profile, where no reason is asked.
        $this->login('lep.head');
        $this->post("/registry/learner/$g", ['action' => 'status', 'enrolment' => 'enrolment-dropped-out', 'effective' => today()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors();

        // Decisions can be taken back until something is recorded in the new class.
        $this->undo($e)->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('users')->where('id', $user)->value('active'));
        $this->undo($a)->assertSessionHasNoErrors();
        $this->assertSame([$a, $e, $g], $this->pupils('Primary 1A'));
        $register = DB::table('attendance_registers')->insertGetId(['unit_id' => $this->school, 'class_id' => $this->classId('Primary 2B', $this->new), 'kind' => 'learner', 'day' => today()->toDateString(), 'class_key' => $this->classId('Primary 2B', $this->new), 'submitted_by' => auth()->id(), 'created_at' => now()]);
        DB::table('attendance_marks')->insert(['register_id' => $register, 'person_id' => $b, 'status' => DB::table('catalog')->where('type', 'attendance_status')->value('id'), 'source' => 'manual']);
        $this->undo($b)->assertSessionHasErrors();
        // A dropout comes back with the same ID.
        $this->decide('dropout', 'Primary 1A', [$e], ['reason' => $this->id('dropout_reason-insecurity', 'catalog')])->assertSessionHasNoErrors();
        $this->post('/promotions', ['action' => 'accept', 'school' => $this->school, 'identifier' => strtolower(DB::table('people')->where('id', $e)->value('identifier')), 'to_level' => $this->id('level-primary-2', 'catalog'), 'to_arm' => $this->arm('level-primary-2', 'A')])->assertSessionHasNoErrors();
        $this->assertSame([$e], $this->pupils('Primary 2A', $this->new));
        $this->assertSame(1, (int) DB::table('users')->where('id', $user)->value('active'));
        $this->undo($e)->assertSessionHasErrors();
        // Another arm in the same session is not a promotion.
        $this->decide('arm', 'Primary 2A', [$e], ['arm' => ['arm' => $this->arm('level-primary-2', 'B')]], $this->new)->assertSessionHasNoErrors();
        $this->assertContains($e, $this->pupils('Primary 2B', $this->new));
    }

    public function test_double_promotion_waits_for_headquarters(): void
    {
        [$a, $b] = $this->pupils('Primary 1B');
        $double = ['level' => $this->id('level-primary-3', 'catalog'), 'note' => ['double' => 'Reads and counts at Primary 3 level']];
        $this->login('lep.head');
        $this->decide('double', 'Primary 1B', [$a, $b], ['note' => []] + $double)->assertSessionHasErrors();
        $this->decide('double', 'Primary 1B', [$a, $b], $double)->assertSessionHasNoErrors();
        $this->assertCount(6, $this->pupils('Primary 1B'));
        [$one, $two] = DB::table('promotions')->where('state', 'pending')->orderBy('person_id')->pluck('id')->all();
        $this->post('/promotions', ['action' => 'approve', 'id' => $one])->assertForbidden();
        $this->login('lafia.admin');
        $this->post('/promotions', ['action' => 'approve', 'id' => $one])->assertForbidden();
        $this->login('hq.admin');
        $this->get('/promotions')->assertOk()->assertSee('Double promotions to decide (2)')->assertSee('Reads and counts');
        $this->post('/promotions', ['action' => 'approve', 'id' => $one])->assertSessionHasNoErrors();
        $this->post('/promotions', ['action' => 'refuse', 'id' => $two])->assertSessionHasNoErrors();
        $this->assertContains($a, $this->pupils('Primary 3', $this->new));
        $this->assertContains($b, $this->pupils('Primary 1B'));
        // After a refusal the school promotes to the next class.
        $this->login('lep.head');
        $this->get('/promotions?class='.$this->classId('Primary 1B'))->assertSee('Double promotion refused');
        $this->decide('promoted', 'Primary 1B', [$b], ['arm' => ['promoted' => $this->arm('level-primary-2', 'A')]])->assertSessionHasNoErrors();
        // Headquarters decides its own at once.
        $this->login('hq.admin');
        $c = $this->pupils('Primary 2A')[0];
        $this->decide('double', 'Primary 2A', [$c], ['level' => $this->id('level-primary-5', 'catalog'), 'note' => ['double' => 'Exceptional']])->assertSessionHasNoErrors();
        $this->assertSame([$c], $this->pupils('Primary 5', $this->new));
    }

    public function test_primary_six_goes_to_a_junior_school_with_the_same_id_and_decisions_wait_for_the_session(): void
    {
        $all = $this->pupils('Primary 6');
        $junior = $this->id('NS-KRU-003');
        $this->login('lep.head');
        $this->get('/promotions?class='.$this->classId('Primary 6'))->assertOk()->assertSee('Graduate learners')->assertSee('Koroduma')->assertDontSee('Promote to');
        $this->decide('promoted', 'Primary 6', $all)->assertSessionHasErrors();
        $this->decide('completed', 'Primary 6', $all, ['next_school' => $junior])->assertSessionHasNoErrors();
        $id = DB::table('people')->where('id', $all[0])->first();
        $this->login('gjk.emis');
        $this->get('/promotions')->assertOk()->assertSee('Lafia East')->assertSee($id->identifier);
        $take = fn (array $d) => $this->from('/promotions')->post('/promotions', ['action' => 'accept', 'school' => $junior, 'to_level' => $this->id('level-junior-secondary-1', 'catalog')] + $d);
        $take(['people' => [$this->pupils('Primary 1A')[0]]])->assertSessionHasErrors();
        $take(['people' => array_slice($all, 0, 9)])->assertSessionHasNoErrors();
        $now = DB::table('enrolments')->where(['person_id' => $all[0], 'current' => 1])->first();
        $this->assertSame([$junior, null, null], [(int) $now->unit_id, $now->closed_on, $now->admission]);
        $this->assertSame($id->identifier, DB::table('people')->where('id', $all[0])->value('identifier'));
        $this->assertTrue(DB::table('assignments')->where(['user_id' => $id->user_id, 'unit_id' => $junior])->whereNull('revoked_at')->exists());
        $take(['identifier' => $id->identifier])->assertSessionHasErrors();

        // A decision made before the next session begins waits, and is carried out when it has begun.
        $this->login('lep.head');
        $three = $this->pupils('Primary 3', $this->new);
        $this->decide('promoted', 'Primary 3', [$three[0]], [], $this->new)->assertSessionHasErrors();
        $next = DB::table('catalog')->insertGetId(['type' => 'session', 'code' => '2027-2028', 'name' => '2027/2028', 'starts' => '2027-09-13', 'ends' => '2028-07-21', 'status' => 'planned', 'active' => 1]);
        $this->decide('promoted', 'Primary 3', [$three[0]], [], $this->new)->assertSessionHasNoErrors();
        $this->assertContains($three[0], $this->pupils('Primary 3', $this->new));
        $this->get('/promotions?class='.$this->classId('Primary 3', $this->new))->assertSee('Moves when 2027/2028 begins');
        $this->assertSame(0, Promotion::due());
        $this->travelTo('2027-09-14 09:00:00');
        $this->get('/promotions')->assertOk();
        $this->assertSame([$three[0]], $this->pupils('Primary 4', $next));
    }

    public function test_each_dropout_has_a_reason_of_its_own(): void
    {
        $this->login('lep.head');
        [$a, $b, $c] = $this->pupils('Primary 1A');
        [$far, $moved] = [$this->id('dropout_reason-school-too-far', 'catalog'), $this->id('dropout_reason-family-moved-away', 'catalog')];
        $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertOk()->assertSee('name="reasons[dropout]['.$a.']"', false)->assertSee('name="reasons[dropout]['.$b.']"', false);
        // One without a reason, or with something that is not a dropout reason, stops them all, and the rest is remembered.
        $this->decide('dropout', 'Primary 1A', [$a, $b, $c], ['reasons' => ['dropout' => [$a => $far, $b => $moved, $c => '']]])->assertSessionHasErrors();
        $this->assertStringContainsString(DB::table('people')->where('id', $c)->value('first_name'), session('errors')->first());
        $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertSee('aria-invalid="true"', false);
        $this->decide('dropout', 'Primary 1A', [$a, $b], ['reasons' => ['dropout' => [$a => $far, $b => $this->id('level-primary-1', 'catalog')]]])->assertSessionHasErrors();
        $this->assertCount(6, $this->pupils('Primary 1A'));
        $this->decide('dropout', 'Primary 1A', [$a, $b, $c], ['reasons' => ['dropout' => [$a => $far, $b => $moved, $c => $far]]])->assertSessionHasNoErrors();
        $this->assertEquals([$a => $far, $b => $moved, $c => $far], DB::table('promotions')->whereIn('person_id', [$a, $b, $c])->where('live', 1)->pluck('reason_id', 'person_id')->all());
        $n = $this->figures()['tables']['dropout'];
        $this->assertSame([2, 1], [$n['School too far']['total'], $n['Family moved away']['total']]);
        // Repeating has its own list. A reason is optional, but it has to be one of them.
        [$d, $e, $g] = $this->pupils('Primary 1A');
        $low = $this->id('repeat_reason-poor-attendance', 'catalog');
        $again = fn (array $why) => $this->decide('repeated', 'Primary 1A', [$d, $e], ['arm' => ['repeated' => $this->arm('level-primary-1', 'A')], 'reasons' => ['repeated' => $why], 'note' => ['repeated' => 'Typed']]);
        $again([$d => $far, $e => ''])->assertSessionHasErrors();
        $again([$d => $low, $e => ''])->assertSessionHasNoErrors();
        $this->assertEquals([$d => $low, $e => null], DB::table('promotions')->whereIn('person_id', [$d, $e])->where('live', 1)->pluck('reason_id', 'person_id')->all());
        $this->assertSame(0, DB::table('promotions')->where('outcome', 'repeated')->whereNotNull('note')->count());
        $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertOk()->assertSee('Poor attendance');
        $n = $this->figures()['tables']['repeat'];
        $this->assertSame([1, 1, 2], [$n['Poor attendance']['total'], $n['Not recorded']['total'], $n['Low results']['total']]);
        $this->get('/enrolment')->assertOk()->assertSee('Why learners are repeating');
        $this->get('/enrolment?table=repeat&export=xlsx')->assertOk();
        // A promotion sent with reasons left over from another window keeps none.
        $this->decide('promoted', 'Primary 1A', [$g], ['arm' => ['promoted' => $this->arm('level-primary-2', 'A')], 'reasons' => ['dropout' => [$g => $far]]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('promotions')->where(['person_id' => $g, 'live' => 1])->value('reason_id'));
    }

    public function test_headquarters_keeps_the_lists_of_reasons(): void
    {
        $save = fn (array $d) => $this->from('/promotion-reasons')->post('/promotion-reasons', $d);
        foreach (['lep.head', 'lafia.admin', 'lep.teacher'] as $refused) {
            $this->login($refused);
            $this->get('/promotion-reasons')->assertForbidden();
            $save(['action' => 'add', 'list' => 'dropout', 'names' => 'Flooding'])->assertForbidden();
        }
        $this->login('hq.admin');
        $this->get('/promotion-reasons')->assertOk()->assertSee('Financial hardship')->assertSee('Low results');
        $save(['action' => 'add', 'list' => 'dropout', 'names' => 'flooding, Lost a parent, Insecurity'])->assertSessionHasNoErrors();
        $save(['action' => 'add', 'list' => 'dropout', 'names' => 'Flooding'])->assertSessionHasErrors();
        $save(['action' => 'add', 'list' => 'dropout', 'names' => '<b>'])->assertSessionHasErrors();
        $save(['action' => 'add', 'list' => 'repeated', 'names' => 'Changed school late'])->assertSessionHasNoErrors();
        $flood = $this->id('dropout_reason-flooding', 'catalog');
        $save(['action' => 'rename', 'list' => 'dropout', 'id' => $flood, 'name' => 'Insecurity'])->assertSessionHasErrors();
        $save(['action' => 'rename', 'list' => 'repeated', 'id' => $flood, 'name' => 'Flood'])->assertNotFound();
        $save(['action' => 'rename', 'list' => 'dropout', 'id' => $flood, 'name' => 'Flood at home'])->assertSessionHasNoErrors();
        // Schools see it at once and can use it; "Not known" stays last.
        $this->assertSame('Not known', \App\PromotionReasons::of('dropout')->last()->name);
        $this->login('lep.head');
        [$a, $b] = $this->pupils('Primary 1A');
        $this->get('/promotions?class='.$this->classId('Primary 1A'))->assertSee('Flood at home')->assertSee('Changed school late');
        $this->decide('dropout', 'Primary 1A', [$a], ['reasons' => ['dropout' => [$a => $flood]]])->assertSessionHasNoErrors();
        // Removed: no longer offered, but the record and the figures keep it. It can come back.
        $this->login('hq.admin');
        $save(['action' => 'remove', 'list' => 'dropout', 'id' => $flood])->assertSessionHasNoErrors();
        $this->get('/promotion-reasons')->assertOk()->assertSee('Bring back');
        $this->login('lep.head');
        $this->get('/promotions?class='.$this->classId('Primary 1B'))->assertDontSee('Flood at home');
        $this->decide('dropout', 'Primary 1A', [$b], ['reasons' => ['dropout' => [$b => $flood]]])->assertSessionHasErrors();
        $this->assertSame(1, $this->figures()['tables']['dropout']['Flood at home']['total']);
        $this->login('hq.admin');
        $save(['action' => 'restore', 'list' => 'dropout', 'id' => $flood])->assertSessionHasNoErrors();
        $this->assertTrue(\App\PromotionReasons::of('dropout')->contains('id', $flood));
        $this->assertSame(4, DB::table('definition_versions')->where('field_id', $flood)->count());
    }

    public function test_learners_can_be_promoted_before_the_next_session_is_made_current(): void
    {
        // 2025/2026 is still the current session and 2026/2027 was only just added.
        DB::table('catalog')->where('id', $this->new)->update(['status' => 'planned', 'eligible' => 0]);
        DB::table('catalog')->where('id', $this->old)->update(['status' => 'open', 'eligible' => 1]);
        $this->login('lep.head');
        $before = $this->figures();
        $this->assertSame('2025/2026', DB::table('catalog')->where('eligible', 1)->where('type', 'session')->value('name'));
        $later = fn () => $this->figures(['session' => $this->new]);
        $this->assertSame([30, 0], [$later()['waiting'], $before['waiting']]);
        $this->get('/promotions')->assertOk()->assertSee('2026/2027')->assertSee('30 still to decide');
        [$a, $b, $c, $d] = $this->pupils('Primary 1A');
        $two = ['arm' => ['promoted' => $this->arm('level-primary-2', 'A'), 'repeated' => $this->arm('level-primary-1', 'A')]];
        $this->decide('promoted', 'Primary 1A', [$a, $b], $two)->assertSessionHasNoErrors();
        $this->decide('repeated', 'Primary 1A', [$c], $two)->assertSessionHasNoErrors();
        $this->assertSame([[$a, $b], [$c]], [$this->pupils('Primary 2A', $this->new), $this->pupils('Primary 1A', $this->new)]);
        $six = $this->pupils('Primary 6');
        $junior = $this->id('NS-KRU-003');
        $this->decide('completed', 'Primary 6', $six, ['next_school' => $junior])->assertSessionHasNoErrors();
        // They still belong to the current session; its figures do not shrink.
        $now = $this->figures();
        $this->assertSame([$before['total'], $before['male'], $before['female'], $before['dropouts']], [$now['total'], $now['male'], $now['female'], $now['dropouts']]);
        $this->assertSame(27 - count($six), $later()['waiting']);
        // Someone who leaves now leaves the current session.
        $this->decide('dropout', 'Primary 1A', [$d], ['reason' => $this->id('dropout_reason-not-known', 'catalog')])->assertSessionHasNoErrors();
        $now = $this->figures();
        $this->assertSame([$before['total'] - 1, $before['dropouts'] + 1, 1], [$now['total'], $now['dropouts'], $now['tables']['dropout']['Not known']['total']]);
        // A promoted learner cannot be transferred yet, and the school is told why.
        $this->from('/transfers')->post('/transfers', ['action' => 'send', 'school' => $this->school, 'people' => [$a], 'to' => $this->id('NS-LAF-002'), 'reason' => DB::table('catalog')->where(['type' => 'reason', 'active' => 1])->value('id')])->assertSessionHasErrors();
        $this->assertStringContainsString('already promoted into 2026/2027', session('errors')->first());
        // The junior school takes the finishers into the session they were promoted for, not the one that is ending.
        $this->login('gjk.emis');
        $this->from('/promotions')->post('/promotions', ['action' => 'accept', 'school' => $junior, 'people' => $six, 'to_level' => $this->id('level-junior-secondary-1', 'catalog')])->assertSessionHasNoErrors();
        $this->assertSame([$this->new], DB::table('placements as p')->join('class_groups as c', 'c.id', 'p.class_id')->whereIn('p.person_id', $six)->where('p.current', 1)->distinct()->pluck('c.session')->map(fn ($s) => (int) $s)->all());
        // Headquarters moves on: everybody promoted is counted in the new session.
        $this->login('hq.admin');
        \App\AcademicCalendar::makeCurrent($this->new);
        $this->login('lep.head');
        $this->assertSame(2, $this->figures()['tables']['class']['Primary 2A']['total']);
        $this->assertSame([$a, $b], $this->pupils('Primary 2A', $this->new));
    }

    public function test_enrolment_figures_agree_with_the_records(): void
    {
        foreach (['lep.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/enrolment')->assertForbidden();
            $this->get('/enrolment/details')->assertForbidden();
        }
        $this->login('lep.head');
        $n = $this->figures();
        // 15 without a class, 7 in Primary 4 and 2 repeating Primary 3. 30 wait for a decision.
        $this->assertSame([24, 24, 2, 1, 30, 15], [$n['total'], $n['male'] + $n['female'], $n['repeaters'], $n['dropouts'], $n['waiting'], $n['unplaced']]);
        $this->assertSame([7, 2, 15], [$n['tables']['class']['Primary 4']['total'], $n['tables']['class']['Primary 3']['repeaters'], $n['tables']['class']['Not in a class yet']['total']]);
        $this->assertSame(1, $n['tables']['dropout']['Financial hardship']['total']);
        $this->assertSame([7, 2, 1], [$n['tables']['outcome']['Primary 3']['promoted'], $n['tables']['outcome']['Primary 3']['repeated'], $n['tables']['outcome']['Primary 3']['dropout']]);
        foreach (['class', 'age', 'ageclass', 'orphan'] as $t) {
            $this->assertSame(24, array_sum(array_column($n['tables'][$t], 'total')), "$t adds up to the total");
        }
        // Ages come from the dates of birth on the first day of the session.
        $ages = DB::table('people as p')->join('placements as pl', 'pl.person_id', 'p.id')->where(['pl.class_id' => $this->classId('Primary 4', $this->new), 'pl.current' => 1])->pluck('p.birth')->map(fn ($b) => (int) \Carbon\Carbon::parse($b)->diffInYears('2026-09-14'))->countBy();
        foreach ($ages as $age => $count) {
            $this->assertSame($count, $n['tables']['ageclass']['Primary 4']["a$age"]);
        }
        // Last session counts everybody who was in class then, also those who moved on or left.
        $this->assertSame(40, $this->figures(['session' => $this->old])['total']);
        $this->get('/enrolment')->assertOk()->assertSee('Age distribution')->assertSee('Why learners dropped out')->assertSee('30 learners from an earlier session')->assertDontSee('Enrolment by school');
        $this->get('/enrolment?school='.$this->id('NS-KRU-001'))->assertForbidden();
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get("/enrolment?table=ageclass&export=$format")->assertOk();
        }
        // Dates of birth and parents for a class at once; no age is typed and none is refused.
        $person = DB::table('people as p')->join('enrolments as e', 'e.person_id', 'p.id')->where(['e.unit_id' => $this->school, 'e.current' => 1])->whereNull('e.closed_on')->whereNull('p.orphan')->orderBy('p.id')->value('p.id');
        $save = fn ($birth, $orphan = null) => $this->from('/enrolment/details')->post('/enrolment/details', ['school' => $this->school, 'birth' => [$person => $birth], 'orphan' => [$person => $orphan]]);
        $this->get('/enrolment/details?class=none')->assertOk()->assertSee('The portal works out the age');
        $save(today()->addDay()->toDateString())->assertSessionHasErrors();
        $save('2004-02-29', $this->id('orphan-both-parents-died', 'catalog'))->assertSessionHasNoErrors();
        $after = $this->figures();
        $this->assertSame([$n['orphans'] + 1, $n['noorphan'] - 1], [$after['orphans'], $after['noorphan']]);
        $this->assertSame(1, $after['tables']['age']['22 years']['total']);
        $other = DB::table('enrolments')->where(['unit_id' => $this->id('NS-KRU-001'), 'current' => 1])->value('person_id');
        $this->post('/enrolment/details', ['school' => $this->school, 'birth' => [$other => '2001-01-01']])->assertSessionHasNoErrors();
        $this->assertNotSame('2001-01-01', DB::table('people')->where('id', $other)->value('birth'));
        // Offices see their schools; the school table adds up to the state.
        $this->login('lafia.admin');
        $this->get('/enrolment')->assertOk()->assertSee('Enrolment by school')->assertSee('Ombi Anzaku')->assertDontSee('Kofar Hausa');
        $this->login('hq.admin');
        $state = $this->figures();
        $this->assertSame($state['total'], array_sum(array_column($state['tables']['school'], 'total')));
        $this->assertSame(170, $state['total']);
        $this->get('/enrolment')->assertOk()->assertSee('Kofar Hausa');
        $this->get('/standards/calendar?check='.$this->old)->assertOk()->assertSee('Learners without a promotion decision')->assertSee('30 learner(s) without a decision');
        $this->get('/standards/levels')->assertOk()->assertDontSee('Minimum age')->assertDontSee('Age range');
    }
}
