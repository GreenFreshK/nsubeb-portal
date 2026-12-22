<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Menu;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class ShellTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'));
    }

    private function demo(string $login): User
    {
        return User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh();
    }

    private function login(string $login): User
    {
        $u = $this->demo($login);
        $this->flushSession()->actingAs($u);

        return $u;
    }

    private function unit(string $code): int
    {
        return (int) DB::table('units')->where('code', $code)->value('id');
    }

    public function test_menu_sections_follow_permissions_and_every_link_opens()
    {
        $expected = ['hq.admin' => ['hq', 'standards', 'content', 'support', 'website'], 'lafia.admin' => ['lgea'], 'cpk.head' => ['school', 'teacher', 'staff'], 'cpk.teacher' => ['teacher', 'staff'], 'cpk.learner1' => ['learner']];
        foreach ($expected as $login => $sections) {
            $u = $this->login($login);
            $menu = Menu::build($u, '/dashboard');
            $this->assertSame($sections, array_column($menu, 'key'), "Sections for $login");
            $links = collect(Menu::links($menu))->pluck('url')->unique();
            $this->assertNotEmpty($links);
            $page = $this->get('/dashboard')->assertOk();
            foreach ($links as $url) {
                $page->assertSee('href="'.$url.'"', false);
                $status = $this->get($url)->getStatusCode();
                $this->assertLessThan(400, $status, "$login: $url returned $status");
            }
        }
        // Planned items never render.
        $this->login('cpk.head');
        $this->get('/dashboard')->assertDontSee('Academic setup')->assertDontSee('Progression');
    }

    public function test_revoking_a_permission_hides_its_item_without_code_change()
    {
        $teacher = $this->login('cpk.teacher');
        $this->assertContains('/cbt', collect(Menu::links(Menu::build($teacher)))->pluck('url'));
        $this->get('/dashboard')->assertSee('href="/cbt"', false);
        DB::table('permission_role')->where('role_id', DB::table('roles')->where('code', 'teacher')->value('id'))
            ->where('permission_id', DB::table('permissions')->where('code', 'cbt.manage')->value('id'))->delete();
        $this->login('cpk.teacher');
        $this->assertNotContains('/cbt', collect(Menu::links(Menu::build($this->demo('cpk.teacher'))))->pluck('url'));
        $this->get('/dashboard')->assertDontSee('href="/cbt"', false);
    }

    public function test_unit_switcher_and_preferences_never_widen_scope()
    {
        $u = $this->login('cpk.head');
        $nmp = $this->unit('NS-KRU-002');
        $scp = $this->unit('NS-LAF-001');
        // Give cpk.head a second assignment so the switcher appears.
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('code', 'teacher')->value('id'), 'unit_id' => $nmp, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/dashboard')->assertOk()->assertSee('name="context_unit"', false);
        // A unit the user is not assigned to is refused and nothing is stored.
        $this->post('/preferences', ['context_unit' => $scp])->assertStatus(422);
        $this->assertNull($u->fresh()->preference('context_unit'));
        $this->post('/preferences', ['context_unit' => $nmp])->assertRedirect();
        $this->assertSame($nmp, $u->fresh()->preference('context_unit'));
        // Context changes what the dashboard shows, not what the server allows.
        $this->get('/units/'.$scp)->assertNotFound();
        $this->get('/registry/learner?unit='.$scp)->assertForbidden();
        $this->get('/registry/learner?unit='.$this->unit('NS-KRU-001'))->assertOk();
        $board = \App\Dashboard::figures($u->fresh());
        $this->assertSame($nmp, $board['context']);
    }

    public function test_theme_and_sidebar_preferences_persist_server_side()
    {
        $u = $this->login('hq.admin');
        $this->get('/dashboard')->assertSee('data-theme="system"', false);
        $this->post('/preferences', ['theme' => 'dark'])->assertRedirect();
        $this->post('/preferences', ['sidebar' => 'rail'], ['Accept' => 'application/json'])->assertNoContent();
        $this->post('/preferences', ['theme' => 'neon'])->assertSessionHasErrors('theme');
        $this->assertSame(['theme' => 'dark', 'sidebar' => 'rail'], array_intersect_key($u->fresh()->preferences, ['theme' => 1, 'sidebar' => 1]));
        // A fresh session renders the stored choice before any script runs.
        $this->login('hq.admin');
        $this->get('/dashboard')->assertSee('data-theme="dark"', false)->assertSee('class="app rail"', false);
        $this->post('/preferences', ['theme' => 'light']);
        $this->login('hq.admin');
        $this->get('/registry/school')->assertSee('data-theme="light"', false);
    }

    public function test_branding_change_appears_in_layout_login_and_css()
    {
        $this->login('hq.admin');
        $this->get('/configuration/branding')->assertOk()->assertSee('NSUBEB');
        // Low-contrast colours are refused.
        $this->post('/configuration/branding', ['state_name' => 'Demo State', 'board_name' => 'Board', 'short_name' => 'X', 'primary' => '#f0f0f0', 'accent' => '#9a6b14', 'effective' => today()->toDateString()])->assertSessionHasErrors();
        $this->post('/configuration/branding', ['state_name' => 'Demo State', 'board_name' => 'Demo Basic Education Board', 'short_name' => 'DSUBEB', 'primary' => '#1d4ed8', 'accent' => '#9a6b14',
            'report_header' => "Line one\nLine two", 'report_footer' => 'Footer', 'signatory' => 'Chair', 'effective' => today()->toDateString()])->assertSessionHasNoErrors();
        $draft = DB::table('definitions')->where(['family' => 'branding', 'state' => 'draft'])->orderByDesc('id')->first();
        $this->get('/dashboard')->assertDontSee('DSUBEB');
        $this->post('/configuration/branding', ['id' => $draft->id, 'action' => 'publish'])->assertSessionHasNoErrors();
        \App\Branding::forget();
        $this->get('/dashboard')->assertSee('DSUBEB');
        $this->get('/brand.css')->assertOk()->assertSee('--brand-primary:#1d4ed8', false);
        // Unknown brand assets are not served.
        $logo = json_decode($draft->body, true)['logo'];
        // Phase 4A: no official logo is stored yet, so the sidebar shows the text placeholder.
        $this->assertNull($logo);
        $this->get('/dashboard')->assertSee('class="crest"', false);
        $this->get('/brand/asset/'.\Illuminate\Support\Str::uuid())->assertNotFound();
        // Guests see the most recently published HQ branding on the sign-in page.
        auth()->logout();
        $this->flushSession();
        \App\Branding::forget();
        $this->get('/login')->assertOk()->assertSee('Demo Basic Education Board');
        // Branding is HQ-only.
        $this->login('lafia.admin');
        $this->get('/configuration/branding')->assertForbidden();
        $this->get('/ui-kit')->assertForbidden();
        $this->login('hq.admin');
        $this->get('/ui-kit')->assertOk()->assertSee('data-theme="light"', false)->assertSee('data-theme="dark"', false)->assertSee('Confirm action');
    }

    public function test_dashboard_figures_are_scoped_and_never_fabricated()
    {
        $hq = $this->login('hq.admin');
        app(\App\Education::class)->register('learner', $this->unit('NS-KRU-002'), ['first_name' => 'Karu', 'surname' => 'Only', 'gender' => 'gender-male', 'birth' => '2018-01-01', 'starts' => '2026-09-14', 'admission' => 'QA-KRU-1', 'enrolment' => 'enrolment-enrolled']);
        $this->login('lafia.admin');
        $board = collect(\App\Dashboard::figures($this->demo('lafia.admin'))['figures'])->keyBy('label');
        $this->assertSame(3, $board['Schools']['value']);
        // Phase 4A seed: open enrolments from docs/SAMPLE_DATA_EXPECTED.md (74 in Lafia, 51 in Karu, 200 in all), plus the learner added above in Karu.
        $this->assertSame(74, $board['Learners']['value']);
        $this->assertNull($board['Class arms']['value']);
        $this->get('/dashboard')->assertSee('Available after academic setup')->assertDontSee('LEA Primary School Nyanya-Gwandara');
        $south = collect(\App\Dashboard::figures($this->demo('karu.admin'))['figures'])->keyBy('label');
        $this->assertSame(3, $south['Schools']['value']);
        $this->assertSame(51 + 1, $south['Learners']['value']);
        $all = collect(\App\Dashboard::figures($this->demo('hq.admin'))['figures'])->keyBy('label');
        $this->assertSame(13, $all['Schools']['value']);
        $this->assertSame(200 + 1, $all['Learners']['value']);
        $this->assertSame(13, $all['Education authorities']['value']);
        $staff = collect(\App\Dashboard::figures($this->login('cpk.head'))['figures'])->keyBy('label');
        $this->assertSame(5, $staff['Staff strength']['value']);
        $this->assertSame('learner', \App\Dashboard::figures($this->login('cpk.learner1'))['role']);
    }

    public function test_impersonation_banner_on_every_admin_page()
    {
        $this->login('hq.admin');
        $head = $this->demo('cpk.head');
        $this->post('/impersonation', ['target' => $head->id, 'mode' => 'view'])->assertRedirect();
        foreach (collect(Menu::links(Menu::build($head)))->pluck('url')->unique() as $url) {
            $this->get($url)->assertOk()->assertSee('Impersonation mode:')->assertSee('Viewing as')->assertSee('Return to my account');
        }
        // Theme changes while impersonating stay in the session and do not alter the impersonated account.
        $this->post('/preferences', ['theme' => 'dark'], ['Accept' => 'application/json'])->assertNoContent();
        $this->get('/dashboard')->assertSee('data-theme="dark"', false);
        $this->assertNull($head->fresh()->preference('theme'));
    }
}
