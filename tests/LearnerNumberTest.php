<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Education;
use App\LearnerNumber;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Learner IDs: STU / year of the session / school code / a number each school counts for itself. */
class LearnerNumberTest extends OperationsTestCase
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

    private function single(string $school, string $first, string $starts = '2026-09-20')
    {
        $this->post('/registry/learner', ['unit' => $this->id($school), 'first_name' => $first, 'surname' => 'Numbertest', 'gender' => 'gender-male', 'birth' => '2018-01-01', 'enrolment' => 'enrolment-enrolled', 'starts' => $starts])->assertSessionHasNoErrors();

        return DB::table('people as p')->join('enrolments as e', 'e.person_id', 'p.id')->where(['p.first_name' => $first, 'p.surname' => 'Numbertest'])->select('p.id', 'p.identifier', 'e.admission')->first();
    }

    public function test_each_school_counts_its_own_learners_and_never_starts_again(): void
    {
        $this->travelTo('2026-10-01 10:00:00');
        $this->login('hq.admin');
        $codes = DB::table('units')->where(['kind' => 'school', 'active' => 1])->pluck('id')->map(fn ($id) => LearnerNumber::code((int) $id));
        $this->assertSame($codes->count(), $codes->unique()->count());
        $this->assertSame([], $codes->reject(fn ($c) => preg_match('/^[A-Z]{3}$/D', $c))->all());
        $kha = $this->id('NS-KEF-001');
        // The sample learners of these schools hold 1 to 27 and 1 to 16.
        $one = $this->single('NS-KRU-001', 'First');
        $this->assertSame(['STU/2026/KRU-CPN/00028', null], [$one->identifier, $one->admission]);
        $this->assertSame('STU/2026/KRU-CPN/00029', $this->single('NS-KRU-001', 'Second')->identifier);
        $this->assertSame('STU/2026/KEF-KHA/00017', $this->single('NS-KEF-001', 'Third')->identifier);
        // The next year goes on counting, and past 99999.
        $this->assertSame('STU/2027/KEF-KHA/00018', LearnerNumber::next($kha, '2027-10-01'));
        DB::table('school_numbers')->where('unit_id', $kha)->update(['last' => 99999]);
        $this->assertSame('STU/2026/KEF-KHA/100000', LearnerNumber::next($kha, '2026-10-01'));
        // The form does not ask for a number.
        $this->get('/registry/learner')->assertOk()->assertDontSee('name="admission"', false);
        $this->get('/registry/school/'.$this->id('NS-KRU-001'))->assertOk()->assertSee('STU/2026/KRU-CPN/00030')->assertSee('Change the school code');
    }

    public function test_headquarters_changes_a_code_and_old_ids_stay(): void
    {
        $this->travelTo('2026-10-01 10:00:00');
        $school = $this->id('NS-KRU-001');
        $set = fn (string $code, ?int $unit = null) => $this->post('/schools/'.($unit ?? $school).'/code', ['code' => $code]);
        foreach (['cpk.head', 'cpk.emis', 'karu.admin'] as $refused) {
            $this->login($refused);
            $set('MYA')->assertForbidden();
        }
        $this->login('hq.admin');
        $one = $this->single('NS-KRU-001', 'Before');
        $set('KHA')->assertSessionHasErrors();
        $set('M/A')->assertSessionHasErrors();
        $set('mya')->assertSessionHasNoErrors();
        $this->assertSame('STU/2026/KRU-MYA/00029', $this->single('NS-KRU-001', 'After')->identifier);
        $this->assertSame('STU/2026/KRU-CPN/00028', DB::table('people')->where('id', $one->id)->value('identifier'));
        // CPN is part of an ID already given, so no other school may have it.
        $set('CPN', $this->id('NS-KEF-001'))->assertSessionHasErrors();
    }
}
