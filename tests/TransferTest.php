<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Learners move between schools with their records: the learner and the new school open the old report cards. */
class TransferTest extends OperationsTestCase
{
    private int $from;

    private int $to;

    private int $class;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
        $this->from = $this->id('NS-KRU-001');
        $this->to = $this->id('NS-KEF-001');
        $this->class = (int) DB::table('class_groups')->where(['unit_id' => $this->from, 'name' => 'Primary 4A'])->value('id');
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function asLearner(int $person)
    {
        return $this->flushSession()->actingAs(User::findOrFail(DB::table('people')->where('id', $person)->value('user_id')));
    }

    private function pupils(): array
    {
        return DB::table('placements')->where(['class_id' => $this->class, 'current' => 1])->orderBy('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all();
    }

    private function act(string $action, int $school, array $d = [])
    {
        return $this->from('/transfers')->post('/transfers', ['action' => $action, 'school' => $school] + $d);
    }

    private function send(array $people, ?int $to = null)
    {
        return $this->act('send', $this->from, ['people' => $people, 'to' => $to ?? $this->to, 'reason' => $this->id('reason-relocation', 'catalog')]);
    }

    private function moves(array $people): array
    {
        return DB::table('movements')->where('pending', 1)->whereIn('person_id', $people)->orderBy('person_id')->pluck('id')->all();
    }

    /** A released first-term sheet of Primary 4A with a score for a learner. */
    private function releasedSheet(int $person): int
    {
        $this->login('cpk.head');
        $sheet = DB::transaction(fn () => app(\App\Results::class)->sheet($this->class, $this->id('2026-2027-t1', 'catalog'), true));
        $subject = DB::table('level_subjects')->where(['unit_id' => $this->from, 'level' => $this->id('level-primary-4', 'catalog')])->value('subject');
        DB::table('scores')->insert(['sheet_id' => $sheet->id, 'person_id' => $person, 'subject' => $subject, 'component' => \App\Results::scheme($sheet)['components'][0]['code'], 'score' => 10, 'entered_by' => User::where('email', 'cpk.head'.DemoSeed::DOMAIN)->value('id'), 'source' => 'manual', 'updated_at' => now()]);
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'released']);

        return (int) $sheet->id;
    }

    public function test_a_learner_moves_and_the_records_stay_open(): void
    {
        [$a, $b, $c] = $this->pupils();
        $sheet = $this->releasedSheet($a);
        $before = DB::table('people')->where('id', $a)->first();
        $secret = DB::table('learner_logins')->where('person_id', $a)->value('secret');
        foreach (['cpk.teacher', 'cpk.learner1'] as $refused) {
            $this->login($refused);
            $this->get('/transfers')->assertForbidden();
            $this->send([$a])->assertForbidden();
        }
        // The new school sees nothing of the learner before the transfer.
        $this->login('khp.head');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertForbidden();
        $this->get("/learners/$a/record")->assertNotFound();
        $this->login('cpk.emis');
        $this->get('/transfers?class='.$this->class)->assertOk()->assertSee($before->identifier);
        $this->send([])->assertSessionHasErrors();
        $this->send([$a], $this->from)->assertSessionHasErrors();
        $this->send([$a], $this->id('NS-KRU-003'))->assertSessionHasErrors(); // a junior school has no Primary 4
        $this->send([$a, $b, $c])->assertSessionHasNoErrors()->assertRedirect("/transfers?school=$this->from");
        $this->send([$a])->assertSessionHasErrors();
        $this->get('/transfers')->assertOk()->assertSee('On the way to another school (3)');
        $this->act('accept', $this->from, ['moves' => $this->moves([$a])])->assertSessionHasErrors();
        $this->act('cancel', $this->from, ['moves' => $this->moves([$c])])->assertSessionHasNoErrors();
        $this->assertContains($a, $this->pupils(), 'The learner stays until the new school takes them in.');
        // The new school refuses one and takes the other in.
        $this->login('khp.emis');
        $this->get('/transfers')->assertOk()->assertSee('Coming to this school (2)')->assertSee('Central Pilot');
        $this->act('refuse', $this->to, ['moves' => $this->moves([$b])])->assertSessionHasNoErrors();
        $this->act('accept', $this->to, ['moves' => $this->moves([$a])])->assertSessionHasNoErrors();
        $this->assertSame([$b, $c], array_values(array_intersect($this->pupils(), [$a, $b, $c])));
        $now = DB::table('placements as p')->join('class_groups as g', 'g.id', 'p.class_id')->where(['p.person_id' => $a, 'p.current' => 1])->first(['g.unit_id', 'g.name']);
        $this->assertSame([$this->to, 'Primary 4'], [(int) $now->unit_id, $now->name]);
        $after = DB::table('people')->where('id', $a)->first();
        $this->assertSame([$before->identifier, $before->user_id, $secret], [$after->identifier, $after->user_id, DB::table('learner_logins')->where('person_id', $a)->value('secret')]);
        // The old report card: the new school's head and the learner open it; another school and the new school's other learners do not matter.
        $this->login('khp.head');
        $this->get("/learners/$a/record")->assertOk()->assertSee('Central Pilot')->assertSee('First Term report card')->assertSee('Kofar Hausa')->assertSee('Relocation');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertOk()->assertSee('Central Pilot');
        $this->get("/results/card?sheet=$sheet&person=$b&format=html")->assertForbidden();
        $this->get("/results/card?sheet=$sheet&format=html")->assertForbidden();
        $this->get("/registry/learner/$a")->assertOk()->assertSee('School record and report cards');
        $this->login('lep.head');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertForbidden();
        $this->get("/learners/$a/record")->assertNotFound();
        $this->login('cpk.head');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertOk();
        $this->asLearner($a);
        $this->get('/my-record')->assertOk()->assertSee('Central Pilot')->assertSee('Kofar Hausa')->assertSee('First Term report card');
        $this->get('/results/mine')->assertOk()->assertDontSee('No released results');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertOk();
        $this->get("/results/card?sheet=$sheet&person=$b&format=html")->assertForbidden();
        // A card that is not released stays with the school that writes it.
        DB::table('result_sheets')->where('id', $sheet)->update(['state' => 'approved']);
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertForbidden();
        $this->login('khp.head');
        $this->get("/results/card?sheet=$sheet&person=$a&format=html")->assertForbidden();
    }

    public function test_parents_images_arms_and_office_transfers(): void
    {
        [$a, $b] = $this->pupils();
        $guardian = DB::table('guardians')->insertGetId(['unit_id' => $this->from, 'name' => 'Mama Transfertest', 'phone' => '08000000001']);
        DB::table('guardian_links')->insert(['person_id' => $a, 'guardian_id' => $guardian, 'relationship' => $this->id('relationship-parent', 'catalog'), 'primary_contact' => 1]);
        DB::table('registry_files')->insert(['id' => $file = (string) \Illuminate\Support\Str::uuid(), 'unit_id' => $this->from, 'person_id' => $a, 'document' => DB::table('catalog')->where('type', 'document')->value('id'), 'created_at' => now()]);
        $arm = DB::table('school_arms')->insertGetId(['unit_id' => $this->to, 'level' => $this->id('level-primary-4', 'catalog'), 'arm' => 'B']);
        // Headquarters oversees both schools: it sends and goes straight to the new school.
        $this->login('hq.admin');
        $this->send([$a, $b])->assertSessionHasNoErrors()->assertRedirect("/transfers?school=$this->to#incoming");
        $this->act('accept', $this->to, ['moves' => $this->moves([$a, $b])])->assertSessionHasErrors();
        $this->act('accept', $this->to, ['moves' => $this->moves([$a, $b]), 'arm' => $arm])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('placements as p')->join('class_groups as g', 'g.id', 'p.class_id')->where(['g.arm' => $arm, 'g.name' => 'Primary 4B', 'p.current' => 1])->whereIn('p.person_id', [$a, $b])->count());
        $this->assertSame($this->to, (int) DB::table('registry_files')->where('id', $file)->value('unit_id'));
        $this->login('khp.head');
        $this->get("/registry/learner/$a")->assertOk()->assertSee('Mama Transfertest');
        // A learner who still waits for a promotion decision is decided first.
        $late = (int) DB::table('placements as p')->join('class_groups as g', 'g.id', 'p.class_id')->where(['g.unit_id' => $this->id('NS-LAF-001'), 'g.name' => 'Primary 1A', 'p.current' => 1])->value('p.person_id');
        $this->login('lep.emis');
        $this->act('send', $this->id('NS-LAF-001'), ['people' => [$late], 'to' => $this->to, 'reason' => $this->id('reason-relocation', 'catalog')])->assertSessionHasErrors();
    }

    public function test_headquarters_can_ask_to_approve_first(): void
    {
        [$a, $b] = $this->pupils();
        DB::table('scope_rules')->insert(['unit_id' => $this->id('HQ'), 'policy' => 'transfer_approval', 'amount' => 1, 'locked' => 0, 'effective' => today()->toDateString(), 'officer' => User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->value('id'), 'created_at' => now()]);
        $this->login('cpk.head');
        $this->send([$a, $b])->assertSessionHasNoErrors();
        $this->act('approve', $this->from, ['moves' => $this->moves([$a])])->assertForbidden();
        $this->login('khp.head');
        $this->act('accept', $this->to, ['moves' => $this->moves([$a])])->assertSessionHasErrors();
        $this->get('/transfers')->assertOk()->assertSee('Waiting for headquarters');
        $this->login('hq.admin');
        $this->get('/transfers')->assertOk()->assertSee('Transfers to approve (2)');
        $this->from('/transfers')->post('/transfers', ['action' => 'approve', 'moves' => $this->moves([$a])])->assertSessionHasNoErrors();
        $this->from('/transfers')->post('/transfers', ['action' => 'refuse', 'office' => 1, 'moves' => $this->moves([$b])])->assertSessionHasNoErrors();
        $this->login('khp.head');
        $this->act('accept', $this->to, ['moves' => $this->moves([$a])])->assertSessionHasNoErrors();
        $this->assertSame([$this->to, $this->from], [(int) DB::table('enrolments')->where(['person_id' => $a, 'current' => 1])->value('unit_id'), (int) DB::table('enrolments')->where(['person_id' => $b, 'current' => 1])->value('unit_id')]);
    }
}
