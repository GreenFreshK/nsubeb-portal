<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\LearnerLogin;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Learners get a user ID and password on registration and sign in with them; headquarters decides who changes passwords. */
class LearnerLoginTest extends OperationsTestCase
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

    private function learnerOf(string $school): object
    {
        return DB::table('people as p')->join('enrolments as e', 'e.person_id', 'p.id')->join('learner_logins as l', 'l.person_id', 'p.id')->where(['e.unit_id' => $this->id($school), 'e.current' => 1])->whereNull('e.closed_on')
            ->orderBy('p.id')->select('p.*', 'l.secret')->first();
    }

    private function signIn(string $id, string $password)
    {
        auth()->logout();

        return $this->flushSession()->from('/login')->post('/login', ['email' => $id, 'password' => $password]);
    }

    private function password(int $person): string
    {
        return LearnerLogin::reveal(DB::table('learner_logins')->where('person_id', $person)->value('secret'));
    }

    public function test_every_sample_learner_has_one_id_and_a_password_that_works(): void
    {
        $rows = DB::table('people as p')->join('enrolments as e', fn ($j) => $j->on('e.person_id', 'p.id')->where('e.current', 1))->join('users as u', 'u.id', 'p.user_id')->join('learner_logins as l', 'l.person_id', 'p.id')
            ->where('p.kind', 'learner')->where('p.extra', 'like', '%"sample":true%')->get(['p.identifier', 'u.username', 'u.active', 'e.closed_on', 'e.unit_id', 'e.admission', 'l.secret']);
        $this->assertCount(205, $rows);
        $this->assertCount(205, $rows->pluck('username')->unique());
        $this->assertTrue($rows->every(fn ($r) => $r->identifier === $r->username && (bool) $r->active === ! $r->closed_on && preg_match('#^STU/202[56]/[A-Z]{3}-[A-Z]{3}/\d{5}$#D', $r->username)));
        $this->assertTrue($rows->every(fn ($r) => preg_match('/^[a-hjkmnp-z2-9]{6}$/D', LearnerLogin::reveal($r->secret))));
        foreach ($rows->groupBy('unit_id') as $list) {
            $numbers = $list->map(fn ($r) => (int) substr($r->username, -5))->sort()->values()->all();
            $this->assertSame(range(1, count($numbers)), $numbers, 'Each school counts from 1 without gaps.');
        }
        $laf = $this->learnerOf('NS-LAF-001');
        $this->assertStringStartsWith('STU/2026/LAF-LEP/', $laf->identifier);
        // Nothing is made twice.
        $this->assertSame(0, LearnerLogin::backfill());
        // Small letters and stray spaces are fine in the ID, not in the password.
        $password = $this->password($laf->id);
        $this->signIn($laf->identifier, 'wrong')->assertSessionHasErrors();
        $this->assertGuest();
        $this->signIn(' '.strtolower($laf->identifier).' ', $password)->assertRedirect('/dashboard');
        $this->assertSame((int) $laf->user_id, auth()->id());
        // What a learner sees, and what stays closed.
        foreach (['/dashboard', '/account', '/results/mine', '/cards/mine', '/cbt', '/elearning', '/elibrary', '/library'] as $page) {
            $this->get($page)->assertOk();
        }
        // This learner has no class in the running session yet.
        foreach (['/learn', '/learn/practice', '/learn/lessons', '/learn/progress', '/cbt'] as $page) {
            $this->get($page)->assertOk()->assertSee('You are not in a class now');
        }
        $this->get('/library')->assertSee('Notices')->assertDontSee('Mute events')->assertDontSee('Issued documents');
        $this->get('/account')->assertSee($laf->identifier)->assertDontSee('current_password');
        $this->post('/account/password', ['current_password' => $password, 'password' => 'another password 1', 'password_confirmation' => 'another password 1'])->assertForbidden();
        foreach (['/learners', '/staff', '/learners/logins', '/learners/logins/cards', '/learners/bulk', '/class-arms', '/class-subjects', '/registry/learner', '/registry/learner/'.$laf->id, '/access', '/results', '/schools', '/attendance'] as $page) {
            $this->assertContains($this->get($page)->status(), [302, 403, 404], $page);
        }
    }

    public function test_headquarters_keeps_or_shares_password_changes_and_old_passwords_stop(): void
    {
        $p = $this->learnerOf('NS-KRU-001');
        $old = $this->password($p->id);
        $school = $this->id('NS-KRU-001');
        $change = fn (array $more = []) => $this->from('/learners/logins')->post('/learners/logins', ['action' => 'change', 'person' => $p->id] + $more);
        $this->login('cpk.teacher');
        $this->get('/learners/logins')->assertForbidden();
        $change()->assertForbidden();
        // At first only headquarters changes passwords. The school sees and prints them for its own learners.
        $this->login('cpk.emis');
        $this->get('/learners/logins')->assertOk()->assertSee($p->identifier)->assertSee($old)->assertDontSee('Who may change')->assertDontSee('New password');
        $this->get('/learners/logins?school='.$this->id('NS-KEF-001'))->assertForbidden();
        $change()->assertForbidden();
        $this->post('/learners/logins', ['action' => 'policy', 'open' => 1])->assertForbidden();
        $class = DB::table('class_groups')->where(['unit_id' => $school, 'name' => 'Primary 4A'])->value('id');
        $this->get("/learners/logins?class=$class")->assertOk()->assertSee('Primary 4A (12)')->assertSee('Showing 1 to 12 of 12');
        $this->get('/learners/logins?class=none')->assertOk()->assertSee('Not in a class');
        $this->get('/learners/logins?class=x')->assertSessionHasErrors();
        $this->get("/learners/logins/cards?class=$class")->assertOk()->assertHeader('content-type', 'application/pdf');
        $text = $this->pdfText($this->get('/learners/logins/cards?person='.$p->id)->assertOk()->getContent(), 'login-card-test');
        $this->assertStringContainsString($p->identifier, $text);
        $this->assertStringContainsString($old, $text);
        // The learner is signed in while headquarters changes the password: both the old password and that session end.
        $this->signIn($p->identifier, $old)->assertRedirect('/dashboard');
        $session = session()->all();
        $this->login('hq.admin');
        $change(['password' => 'ab 12'])->assertSessionHasErrors();
        $change()->assertSessionHasNoErrors();
        $new = $this->password($p->id);
        $this->assertNotSame($old, $new);
        $this->assertStringNotContainsString($new, (string) session('status'));
        $this->flushSession()->withSession($session)->actingAs(User::find($p->user_id))->get('/dashboard')->assertRedirect('/login');
        $this->signIn($p->identifier, $old)->assertSessionHasErrors();
        $this->signIn($p->identifier, $new)->assertRedirect('/dashboard');
        $this->assertSame($p->identifier, DB::table('people')->where('id', $p->id)->value('identifier'));
        // Headquarters lets schools change them, then takes it back. A retired headquarters on record changes nothing.
        DB::table('units')->insert(['code' => 'AAA-OLD-HQ', 'name' => 'Old headquarters', 'kind' => 'hq', 'active' => 0]);
        $this->login('hq.admin');
        $this->get("/learners/logins?school=$school")->assertOk()->assertSee('Only headquarters.')->assertSee('New password');
        $this->post('/learners/logins', ['action' => 'policy', 'open' => 1])->assertSessionHasNoErrors();
        $this->login('cpk.emis');
        $change(['password' => 'sunshine7'])->assertSessionHasNoErrors();
        $this->assertSame('sunshine7', $this->password($p->id));
        $this->post('/learners/logins', ['action' => 'class', 'class' => $class])->assertSessionHasNoErrors();
        $this->assertNotSame('sunshine7', $this->password($p->id));
        $this->login('keffi.admin');
        $change()->assertForbidden();
        $this->login('hq.admin');
        $this->post('/learners/logins', ['action' => 'policy', 'open' => 0]);
        $this->login('cpk.emis');
        $change()->assertForbidden();
        // No password is written to the audit.
        $this->assertFalse(DB::table('audit_events')->where('details', 'like', '%sunshine7%')->exists());
    }

    public function test_admission_number_is_the_schools_own_and_sign_in_follows_the_enrolment(): void
    {
        $p = $this->learnerOf('NS-KRU-001');
        $this->login('cpk.head');
        $names = ['first_name' => $p->first_name, 'surname' => $p->surname];
        $edit = fn ($number) => $this->post("/registry/learner/$p->id", ['action' => 'edit', 'admission' => $number] + $names);
        $edit('CPK/044')->assertSessionHasNoErrors();
        $this->get("/registry/learner/$p->id")->assertOk()->assertSee('CPK/044')->assertSee($p->identifier);
        $taken = DB::table('enrolments')->where('unit_id', $this->id('NS-KRU-001'))->where('person_id', '!=', $p->id)->whereNotNull('admission')->value('admission');
        $edit($taken)->assertSessionHasErrors();
        $edit('')->assertSessionHasNoErrors();
        $this->assertNull(DB::table('enrolments')->where(['person_id' => $p->id, 'current' => 1])->value('admission'));
        // A withdrawn learner cannot sign in. Enrolled again, the same ID and password work.
        $password = $this->password($p->id);
        $status = fn (string $s) => $this->post("/registry/learner/$p->id", ['action' => 'status', 'enrolment' => $s, 'effective' => today()->toDateString(), 'reason' => 'Test']);
        $this->login('hq.admin');
        $status('enrolment-withdrawn')->assertSessionHasNoErrors();
        $this->signIn($p->identifier, $password)->assertSessionHasErrors();
        $this->login('hq.admin');
        $status('enrolment-enrolled')->assertSessionHasNoErrors();
        $this->signIn($p->identifier, $password)->assertRedirect('/dashboard');
        // Learners are not offered as office users to enter, nor on the access page.
        $hq = User::where('email', 'hq.admin'.DemoSeed::DOMAIN)->first();
        auth()->setUser($hq);
        $this->assertSame([], \App\Impersonation::candidates($hq, $this->id('NS-KRU-001'))->pluck('id')->intersect(DB::table('people')->where('kind', 'learner')->whereNotNull('user_id')->pluck('user_id'))->all());
    }
}
