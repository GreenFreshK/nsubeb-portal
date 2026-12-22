<?php

namespace Tests;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class FoundationTest extends \Illuminate\Foundation\Testing\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::selectOne('SELECT DATABASE() AS db, @@port AS port, @@datadir AS dir');
        if ($db->db !== 'nsubebtest' || (int) $db->port !== 3387 || realpath($db->dir) !== realpath(storage_path('phase5-db'))) {
            throw new \RuntimeException('Tests run only on nsubebtest. Refusing to run against '.$db->db.'.');
        }
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());

    }

    private function user($alias)
    {
        return User::whereEmail($alias.'@example.invalid')->firstOrFail();
    }

    private function id($code, $table = 'units')
    {
        return DB::table($table)->where('code', $code)->firstOrFail()->id;
    }

    public function test_registry_and_guests(): void
    {
        $this->assertDatabaseCount('lgas', 13);
        $this->assertDatabaseCount('roles', 15);
        foreach (['/dashboard', '/access', '/units/'.$this->id('HQ')] as $route) {
            $this->get($route)->assertRedirect('/login');
        }
        $this->get('/payments/results')->assertNotFound();
        $this->get('/register')->assertNotFound();
        $this->get('/storage/demo.json')->assertNotFound();
    }

    public function test_login_hash_and_logout(): void
    {
        $user = $this->user('hq');
        $password = bin2hex(random_bytes(18));
        $user->password = $password;
        $user->save();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk()->assertSee('Demo School A1')->assertSee('Demo School B1');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_lgea_and_school_scope(): void
    {
        $this->flushSession()->actingAs($this->user('area'))->get('/dashboard')->assertOk()->assertSee('Demo School A2')->assertDontSee('Demo School B1');
        $this->get('/units/'.$this->id('DEV-B1'))->assertNotFound();
        $this->get('/units/'.$this->id('DEV-B'))->assertNotFound();
        $this->get('/units/'.$this->id('DEV-A'))->assertOk()->assertSee('Demo School A1');
        $this->flushSession()->actingAs($this->user('school'))->get('/units/'.$this->id('DEV-A2'))->assertNotFound();
        $this->get('/units/'.$this->id('DEV-A1'))->assertOk();
        $this->get('/access')->assertForbidden();
    }

    public function test_teacher_cannot_administer(): void
    {
        $this->flushSession()->actingAs($this->user('teacher'))->get('/dashboard')->assertOk()->assertDontSee('Register an organisation');
        $this->post('/units', [])->assertForbidden();
        $this->post('/access/permission', [])->assertForbidden();
        $this->post('/access/assignment', [])->assertForbidden();
        $this->get('/access')->assertForbidden();
    }

    public function test_school_registration_and_duplicate(): void
    {
        $input = ['name' => 'Synthetic Cross Boundary', 'code' => 'QA-SCHOOL', 'kind' => 'school', 'parent_id' => $this->id('DEV-A'),
            'classification_id' => $this->id('primary', 'classifications'), 'lga_id' => $this->id('keffi', 'lgas')];
        $this->flushSession()->actingAs($this->user('hq'))->post('/units', $input)->assertRedirect('/dashboard');
        $this->assertDatabaseHas('units', $input);
        $this->post('/units', $input)->assertSessionHasErrors('code');
        $this->post('/units', array_replace($input, ['code' => 'BAD', 'parent_id' => $this->id('HQ')]))->assertStatus(422);
        $this->flushSession()->actingAs($this->user('area'))->get('/units/'.$this->id('QA-SCHOOL'))->assertOk();
        $this->flushSession()->actingAs($this->user('other'))->get('/units/'.$this->id('QA-SCHOOL'))->assertNotFound();
    }

    public function test_assignment_grant_revocation_and_permission(): void
    {
        $admin = $this->user('platform');
        $teacher = $this->user('teacher');
        $this->flushSession()->actingAs($admin)->get('/access')->assertOk();
        $grant = ['user_id' => $teacher->id, 'unit_id' => $this->id('DEV-B'), 'role_id' => $this->id('lgea-administrator', 'roles')];
        $this->post('/access/assignment', $grant + ['operation' => 'grant'])->assertRedirect('/access');
        $this->flushSession()->actingAs($teacher)->get('/units/'.$this->id('DEV-B1'))->assertOk();
        $this->flushSession()->actingAs($admin)->post('/access/assignment', $grant + ['operation' => 'revoke'])->assertRedirect('/access');
        $this->flushSession()->actingAs($teacher)->get('/units/'.$this->id('DEV-B1'))->assertNotFound();
        $policy = ['role_id' => $this->id('teacher', 'roles'), 'permission_id' => $this->id('directory-read', 'permissions')];
        $this->flushSession()->actingAs($admin)->post('/access/permission', $policy + ['operation' => 'revoke'])->assertRedirect('/access');
        $this->flushSession()->actingAs($teacher)->get('/dashboard')->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['action' => 'assignment.revoke']);
    }

    public function test_recovery_and_token_replay(): void
    {
        Storage::fake('local');
        $email = $this->user('teacher')->email;
        $this->post('/forgot', compact('email'))->assertSessionHas('status');
        $url = Storage::get('recovery/'.hash('sha256', $email).'.txt');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $password = bin2hex(random_bytes(16));
        $request = compact('email', 'token', 'password') + ['password_confirmation' => $password];
        $this->post('/reset', $request)->assertRedirect('/login');
        $this->assertTrue(Hash::check($password, $this->user('teacher')->password));
        $this->post('/reset', $request)->assertSessionHasErrors('email');
    }

    public function test_login_throttling(): void
    {
        $input = ['email' => bin2hex(random_bytes(6)).'@example.invalid', 'password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $input)->assertSessionHasErrors();
        }
        $this->post('/login', $input)->assertStatus(429);
    }

    public function test_private_image_gate(): void
    {
        Storage::fake('local');
        $uri = '/units/'.$this->id('DEV-B1').'/images';
        $this->actingAs($this->user('platform'))->post($uri, ['image' => \Illuminate\Http\UploadedFile::fake()->createWithContent('fake.jpg', 'not an image')])->assertSessionHasErrors('image');
        $id = $this->post($uri, ['image' => \Illuminate\Http\UploadedFile::fake()->image('test.png')])->assertCreated()->json('id');
        $this->get('/images/'.$id)->assertOk()->assertDownload('image.jpg');
        $this->flushSession()->actingAs($this->user('teacher'))->get('/images/'.$id)->assertNotFound();
        $this->post($uri, [])->assertNotFound();
    }

    public function test_disabled_and_unassigned_accounts(): void
    {
        $person = User::factory()->create()->refresh();
        $this->actingAs($person)->get('/dashboard')->assertForbidden();
        $person->active = false;
        $person->save();
        $this->get('/dashboard')->assertForbidden();
        $this->assertGuest();
    }

    public function test_cannot_elevate_privileged_access(): void
    {
        $this->actingAs($this->user('platform'))->post('/access/permission', [
            'permission_id' => $this->id('access-manage', 'permissions'), 'role_id' => $this->id('teacher', 'roles'), 'operation' => 'grant',
        ])->assertForbidden();
        $this->post('/access/assignment', [
            'unit_id' => $this->id('HQ'), 'role_id' => $this->id('platform-super-administrator','roles'),
            'user_id' => $this->user('teacher')->id, 'operation' => 'grant',
        ])->assertForbidden();
    }
}
