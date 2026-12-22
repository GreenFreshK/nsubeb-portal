<?php

namespace Tests;

use App\Impersonation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ImpersonationTest extends OperationsTestCase
{
    private function account(string $email, string $role, string $unit): User
    {
        $u = User::create(['name' => 'QA '.$email, 'email' => $email, 'password' => bin2hex(random_bytes(12))])->fresh();
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => $this->id($role, 'roles'), 'unit_id' => $this->id($unit), 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function learnerAccount(): User
    {
        $person = $this->learner($this->id('DEV-A1'), 'ImpLearner', 'QAImp1');
        $u = $this->account('qa-imp-learner@example.invalid', 'learner', 'DEV-A1');
        DB::table('people')->where('id', $person)->update(['user_id' => $u->id]);

        return $u;
    }

    private function start(User $target, string $mode = 'view')
    {
        return $this->post('/impersonation', ['target' => $target->id, 'mode' => $mode]);
    }

    private function blocked(string $action): int
    {
        return DB::table('audit_events')->where('action', 'impersonation.blocked')->where('details', 'like', '%"action":"'.$action.'"%')->count();
    }

    public function test_eligibility_follows_jurisdiction_not_role_names()
    {
        $hq = $this->user('hq');
        $area = $this->user('area');
        $school = $this->user('school');
        $teacher = $this->user('teacher');
        $other = $this->user('other');
        $areaB = $this->account('qa-imp-areab@example.invalid', 'lgea-administrator', 'DEV-B');
        $peer = $this->account('qa-imp-peer@example.invalid', 'lgea-administrator', 'DEV-A');
        $learner = $this->learnerAccount();
        // HQ reaches everything below it: an LGEA officer, school staff, a learner.
        $this->assertNull(Impersonation::refusal($hq, $area, 'view'));
        $this->assertNull(Impersonation::refusal($hq, $school, 'act'));
        $this->assertNull(Impersonation::refusal($hq, $learner, 'view'));
        // LGEA A reaches its own schools only.
        $this->assertNull(Impersonation::refusal($area, $school, 'view'));
        $this->assertNull(Impersonation::refusal($area, $teacher, 'act'));
        $this->assertNotNull(Impersonation::refusal($area, $other, 'view'));
        $this->assertNotNull(Impersonation::refusal($area, $areaB, 'view'));
        $this->assertNotNull(Impersonation::refusal($area, $hq, 'view'));
        $this->assertNotNull(Impersonation::refusal($area, $peer, 'view'));
        // School staff and learners hold no impersonation permission.
        $this->assertNotNull(Impersonation::refusal($school, $teacher, 'view'));
        $this->assertNotNull(Impersonation::refusal($learner, $school, 'view'));
        // Never the platform administrator, never yourself, never an inactive account.
        $this->assertNotNull(Impersonation::refusal($hq, $this->user('platform'), 'view'));
        $this->assertNotNull(Impersonation::refusal($hq, $hq, 'view'));
        DB::table('users')->where('id', $teacher->id)->update(['active' => 0]);
        $this->assertNotNull(Impersonation::refusal($hq, $teacher->fresh(), 'view'));
        // The permission is dynamic: revoking it from the LGEA role removes eligibility.
        DB::table('permission_role')->where('role_id', $this->id('lgea-administrator', 'roles'))->where('permission_id', $this->id('impersonate.view', 'permissions'))->delete();
        $this->assertNotNull(Impersonation::refusal($area, $school, 'view'));
        $this->assertNull(Impersonation::refusal($area, $school, 'act'));
    }

    public function test_view_mode_start_banner_scope_block_stop_and_log()
    {
        $hq = $this->user('hq');
        $area = $this->user('area');
        $this->as('hq');
        // GET never starts a session; an unknown mode is refused.
        $this->get('/impersonation?target='.$area->id.'&mode=view')->assertOk();
        $this->get('/impersonation/stop')->assertStatus(405);
        $this->start($area, 'other')->assertSessionHasErrors('mode');
        $this->assertSame(0, DB::table('impersonation_sessions')->where('actor_id', $hq->id)->count());
        $this->assertSame($hq->id, auth()->id());

        $before = session()->getId();
        $this->start($area)->assertRedirect('/dashboard');
        $this->assertNotSame($before, session()->getId());
        $this->assertSame($area->id, auth()->id());
        $row = DB::table('impersonation_sessions')->where(['actor_id' => $hq->id, 'target_id' => $area->id])->first();
        $this->assertSame('view', $row->mode);
        $this->assertSame(60, (int) round(\Carbon\Carbon::parse($row->started_at)->diffInMinutes($row->expires_at)));
        $this->assertSame(1, DB::table('audit_events')->where(['action' => 'impersonation.start', 'actor_id' => $hq->id, 'on_behalf_of' => $area->id])->count());
        $this->get('/dashboard')->assertOk()->assertSee('Impersonation mode:')->assertSee('Viewing as')->assertSee($area->name)->assertSee('Return to my account');
        // The impersonated LGEA officer sees Authority A only.
        $this->get('/units/'.$this->id('DEV-A1'))->assertOk();
        $this->get('/units/'.$this->id('DEV-B1'))->assertNotFound();
        // View mode refuses every change and records the attempt with both identities.
        $muted = DB::table('muted_events')->count();
        $this->post('/library', ['action' => 'preferences', 'unit' => $this->id('DEV-A'), 'mute' => ['import.failed']])->assertRedirect()->assertSessionHasErrors('impersonation');
        $this->assertSame($muted, DB::table('muted_events')->count());
        $this->assertSame(1, DB::table('audit_events')->where(['action' => 'impersonation.blocked', 'actor_id' => $hq->id, 'on_behalf_of' => $area->id])->count());
        // Stop restores the real user and closes the row.
        $this->post('/impersonation/stop')->assertRedirect('/dashboard');
        $this->assertSame($hq->id, auth()->id());
        $this->assertSame('stop', DB::table('impersonation_sessions')->find($row->id)->end_reason);
        $this->get('/dashboard')->assertDontSee('Impersonation mode:');
        // The HQ log lists the session with its actions.
        $this->get('/impersonation')->assertOk()->assertSee($area->name);
        $this->get('/impersonation?session='.$row->id)->assertOk()->assertSee('impersonation.blocked');
        // The LGEA officer cannot read the HQ log.
        $this->as('area');
        $this->get('/impersonation')->assertForbidden();
    }

    public function test_act_mode_allows_edits_but_blocks_protected_actions()
    {
        $hq = $this->user('hq');
        $school = $this->user('school');
        $a = $this->id('DEV-A1');
        // A sheet ready for release, prepared before impersonating.
        $ac = $this->academic($a, 'imp');
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'code' => 'qa-imp-scheme', 'title' => 'QA', 'effective' => today()->subYear()->toDateString(), 'pass_mark' => 40, 'behaviour_scale' => 0,
            'components' => "ca1, Test, 40\nexam, Exam, 60", 'bands' => "50, P, Pass\n0, F, Fail"])->assertSessionHasNoErrors();
        // Phase 4A: a second HQ officer publishes (policy standards_second_officer).
        $this->as('hq');
        $this->post('/results/schemes', ['unit' => $this->id('HQ'), 'id' => DB::table('definitions')->where('code', 'qa-imp-scheme')->value('id'), 'action' => 'publish']);
        $this->as('platform');
        $sheet = DB::transaction(fn () => app(\App\Results::class)->sheet($ac['class'], $ac['term'], true));
        DB::table('result_sheets')->where('id', $sheet->id)->update(['state' => 'approved']);

        $this->as('hq');
        $this->start($school, 'act')->assertRedirect('/dashboard');
        $this->assertSame($school->id, auth()->id());
        // A normal edit is allowed and audited with both identities.
        $this->post('/registry/learner', ['unit' => $a, 'first_name' => 'Test', 'surname' => 'ImpActEdit', 'gender' => 'gender-male', 'birth' => '2018-01-01', 'enrolment' => 'enrolment-enrolled', 'starts' => '2026-01-01', 'admission' => 'QAImpAct'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $person = DB::table('people')->where('surname', 'ImpActEdit')->value('id');
        $this->assertNotNull($person);
        $this->assertGreaterThan(0, DB::table('audit_events')->where(['actor_id' => $hq->id, 'on_behalf_of' => $school->id])->where('action', 'like', 'registry.%')->count());
        // Always blocked in act mode.
        $this->post('/account/password', ['current_password' => 'x', 'password' => str_repeat('n', 16), 'password_confirmation' => str_repeat('n', 16)])->assertForbidden();
        $this->assertSame(1, $this->blocked('credentials.change'));
        $this->post('/access/assignment', ['operation' => 'grant', 'role_id' => $this->id('teacher', 'roles'), 'user_id' => $hq->id, 'unit_id' => $a])->assertForbidden();
        $this->assertSame(1, $this->blocked('access.change'));
        $this->post('/impersonation', ['target' => $this->user('teacher')->id, 'mode' => 'view'])->assertForbidden();
        $this->assertSame(1, $this->blocked('impersonation.start'));
        $this->post('/results', ['action' => 'release', 'class' => $ac['class'], 'term' => $ac['term']])->assertForbidden();
        $this->assertSame(1, $this->blocked('results.release'));
        $this->assertSame('approved', DB::table('result_sheets')->find($sheet->id)->state);
        $this->assertSame(1, DB::table('impersonation_sessions')->where('actor_id', $hq->id)->count());
        // Data outside the impersonated user's own scope stays invisible.
        $this->get('/units/'.$this->id('DEV-B1'))->assertNotFound();
        $this->get('/registry/learner?unit='.$this->id('DEV-B1'))->assertForbidden();
        $this->get('/access')->assertForbidden();
    }

    public function test_expiry_lgea_limits_and_learner_target()
    {
        $hq = $this->user('hq');
        $area = $this->user('area');
        $school = $this->user('school');
        $learner = $this->learnerAccount();
        // Expiry ends the session on the next request and returns to the real user.
        $this->as('hq');
        $this->start($learner)->assertRedirect();
        $this->get('/results/mine')->assertOk();
        $this->get('/registry/learner')->assertForbidden();
        $row = DB::table('impersonation_sessions')->where('target_id', $learner->id)->first();
        DB::table('impersonation_sessions')->where('id', $row->id)->update(['expires_at' => now()->subMinute()]);
        $this->get('/dashboard')->assertRedirect('/dashboard');
        $this->assertSame($hq->id, auth()->id());
        $this->assertSame('expired', DB::table('impersonation_sessions')->find($row->id)->end_reason);
        $this->assertSame(1, DB::table('audit_events')->where(['action' => 'impersonation.expired', 'actor_id' => $hq->id, 'on_behalf_of' => $learner->id])->count());
        // Expiry time follows the configurable policy.
        $this->as('platform');
        $this->post('/operations/settings', ['unit' => $this->id('HQ'), 'policy' => 'impersonation_minutes', 'amount' => 15, 'effective' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->as('area');
        $this->start($school)->assertRedirect('/dashboard');
        $session = DB::table('impersonation_sessions')->where(['actor_id' => $area->id, 'target_id' => $school->id])->first();
        $this->assertLessThanOrEqual(15, \Carbon\Carbon::parse($session->started_at)->diffInMinutes($session->expires_at));
        $this->post('/impersonation/stop');
        // LGEA A cannot reach a school in B or an HQ officer; staff and learners cannot impersonate anyone.
        $this->start($this->user('other'))->assertForbidden();
        $this->start($hq)->assertForbidden();
        $this->as('school');
        $this->start($this->user('teacher'))->assertForbidden();
        $this->get('/units/'.$this->id('DEV-A1'))->assertOk()->assertDontSee('View as');
        $this->flushSession()->actingAs($learner);
        $this->start($school)->assertForbidden();
        $this->assertSame(4, DB::table('audit_events')->where('action', 'impersonation.refused')->count());
        // Buttons appear only where the service says the officer is eligible.
        $this->as('area');
        $this->get('/units/'.$this->id('DEV-A1'))->assertOk()->assertSee('View as');
        $this->get('/units/'.$this->id('DEV-A'))->assertOk();
    }
}
