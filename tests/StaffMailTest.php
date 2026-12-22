<?php

namespace Tests;

use App\Console\Commands\DemoSeed;
use App\Mailer;
use App\Models\User;
use App\StaffEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Board addresses, recovery by two emails, and messages to all staff, a group or chosen people. Brevo is never really asked. */
class StaffMailTest extends OperationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        Artisan::call('db:seed', ['--force' => true]);
        $this->assertSame(0, Artisan::call('nsubeb:demo-seed'), Artisan::output());
    }

    private function login(string $login)
    {
        return $this->flushSession()->actingAs(User::where('email', $login.DemoSeed::DOMAIN)->firstOrFail()->fresh());
    }

    private function brevo(): void
    {
        config(['brevo.key' => 'not-a-real-key']);
        DB::table('mail_settings')->updateOrInsert(['key' => 'sender_address'], ['value' => 'info@nsubeb.com']);
    }

    /** Adds somebody to the headquarters office and returns the person. */
    private function add(string $first, string $middle, string $surname): object
    {
        $this->login('hq.admin');
        $this->post('/office-staff/bulk', ['method' => 'typed', 'same_names' => 1, 'school' => $this->id('HQ'), 'department' => DB::table('catalog')->where(['type' => 'subeb_department', 'name' => 'Finance and Accounts'])->value('id'),
            'rows' => json_encode([['line' => 1, 'first_name' => $first, 'middle_name' => $middle, 'surname' => $surname, 'gender' => 'F', 'religion' => 'I', 'birth' => '05/11/1984', 'designation' => '']])])->assertSessionHasNoErrors();

        return DB::table('people')->where(['kind' => 'staff', 'surname' => $surname])->orderByDesc('id')->first();
    }

    public function test_every_new_member_of_staff_gets_an_address_nobody_else_has(): void
    {
        $made = array_map(fn ($x) => StaffEmail::board((int) $this->add(...$x)->id), [['Zubaida', 'Ladi', 'Qatest'], ['Zubaida', 'Ladi', 'Qatest'], ['Zubaida', '', 'Qatest'], ['Zúbaida', '', "Qa'test"], ['Qatest', 'Ladi', 'Qatest']]);
        $this->assertSame(['zubaida.qatest@nsubeb.com', 'zubaida.ladi.qatest@nsubeb.com', 'zubaida.qatest2@nsubeb.com', 'zubaida.qatest3@nsubeb.com', 'ladi.qatest@nsubeb.com'], $made);

        // Headquarters corrects one. The old address is never given again, and a taken one is refused.
        $p = DB::table('people')->where('surname', 'Qatest')->orderBy('id')->first();
        $this->post('/staff/logins', ['action' => 'address', 'person' => $p->id, 'address' => 'ladi.qatest'])->assertSessionHasErrors('record');
        $this->post('/staff/logins', ['action' => 'address', 'person' => $p->id, 'address' => 'z.qatest'])->assertSessionHasNoErrors();
        $this->assertSame('z.qatest@nsubeb.com', StaffEmail::board((int) $p->id));
        $this->assertSame('zubaida.qatest4@nsubeb.com', StaffEmail::board((int) $this->add('Zubaida', '', 'Qatest')->id));
        $this->login('lafia.admin')->post('/staff/logins', ['action' => 'address', 'person' => $p->id, 'address' => 'other.name'])->assertForbidden();

        // Those who were there before get theirs too.
        StaffEmail::backfill();
        $this->assertSame(0, StaffEmail::backfill());
    }

    public function test_either_address_signs_in_and_recovers_the_password(): void
    {
        $this->brevo();
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<1@brevo>'], 201)]);
        $p = $this->add('Zubaida', '', 'Qarecover');
        $other = $this->add('Musa', '', 'Qarecover');
        $first = \App\LearnerLogin::reveal(DB::table('staff_logins')->where('person_id', $p->id)->value('secret'));
        auth()->logout();
        $this->flushSession()->post('/login', ['email' => 'Zubaida.Qarecover@nsubeb.com', 'password' => $first])->assertRedirect('/dashboard');
        // Own address: not one of the Board, and not one somebody else has.
        $save = fn ($email) => $this->post('/my-profile', ['step' => 'personal', 'email' => $email]);
        $save('x@nsubeb.com')->assertSessionHasErrors('record');
        $save('Zubaida.QA@gmail.com')->assertSessionHasNoErrors();
        $this->assertSame('zubaida.qa@gmail.com', DB::table('people')->where('id', $p->id)->value('email'));
        Http::assertSent(fn ($r) => str_contains($r['htmlContent'], $p->identifier) && $r['messageVersions'][0]['to'][0]['email'] === 'zubaida.qa@gmail.com' && str_contains($r['htmlContent'], 'All rights reserved') && str_contains($r['htmlContent'], '/mail-media/logo-') === (Mailer::brand()['logo'] !== null));
        $this->flushSession()->actingAs(User::find($other->user_id))->post('/my-profile', ['step' => 'personal', 'email' => 'zubaida.qa@gmail.com'])->assertSessionHasErrors('record');

        // Asking with the Board address sends the link to the mailbox that works.
        foreach (['zubaida.qarecover@nsubeb.com', 'zubaida.qa@gmail.com', strtolower($p->identifier)] as $i => $typed) {
            $this->travel(2)->minutes();
            auth()->logout();
            Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<2@brevo>'], 201)]);
            $this->flushSession()->post('/forgot', ['email' => $typed])->assertSessionHas('status');
            $sent = collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn ($r) => $r['tags'] === ['reset'])->values();
            $this->assertCount($i + 1, $sent, "no link for $typed");
        }
        preg_match('~/reset/([0-9a-f]+)\?email=([^"\s<]+)~', $sent->last()['htmlContent'], $m);
        $new = 'abcd-9876';
        $this->get("/reset/$m[1]?email=$m[2]")->assertOk()->assertSee('zubaida.qa@gmail.com');
        $this->post('/reset', ['email' => urldecode($m[2]), 'token' => $m[1], 'password' => $new, 'password_confirmation' => $new])->assertRedirect('/login');
        $this->assertTrue(Hash::check($new, User::find($p->user_id)->password));
        $this->post('/reset', ['email' => urldecode($m[2]), 'token' => $m[1], 'password' => $new, 'password_confirmation' => $new])->assertSessionHasErrors('email');
        // The link is not kept anywhere, and an unknown address gets the same answer.
        $this->assertSame(0, DB::table('mail_sends')->where('reason', 'like', "%$m[1]%")->count() + DB::table('audit_events')->where('details', 'like', "%$m[1]%")->count());
        $this->post('/forgot', ['email' => 'nobody.here@gmail.com'])->assertSessionHas('status', session('status'));

        // The person chose a password, so an office can no longer put in another address and take the account over.
        $this->login('lafia.admin');
        $e = null;
        try {
            StaffEmail::own((int) $p->id, 'thief@gmail.com');
        } catch (\Illuminate\Validation\ValidationException $e) {
        }
        $this->assertNotNull($e);
        $this->assertSame('zubaida.qa@gmail.com', DB::table('people')->where('id', $p->id)->value('email'));
        // An officer needs the longer password.
        DB::table('assignments')->insert(['user_id' => $p->user_id, 'role_id' => $this->id('subeb-management-officer', 'roles'), 'unit_id' => $this->id('HQ'), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse(\App\StaffLogin::simple((int) $p->user_id));
    }

    public function test_a_message_reaches_all_staff_a_group_or_one_person(): void
    {
        $this->brevo();
        $p = $this->add('Zubaida', '', 'Qamail');
        $q = $this->add('Musa', '', 'Qamail');
        foreach ([[$p, 'zubaida.qamail@gmail.com'], [$q, 'musa.qamail@yahoo.com']] as [$who, $address]) {
            DB::table('staff_emails')->insert(['person_id' => $who->id, 'kind' => 'own', 'address' => $address, 'current' => 1]);
            DB::table('people')->where('id', $who->id)->update(['email' => $address]);
        }
        Http::fake(['api.brevo.com/*' => fn ($r) => Http::response(['messageIds' => array_map(fn ($i) => "<$i@brevo>", array_keys($r['messageVersions']))], 201)]);
        foreach (['cpk.head', 'cpk.teacher', 'cpk.learner1', 'lafia.admin'] as $refused) {
            $this->login($refused)->get('/mail')->assertForbidden();
            $this->post('/mail/write', ['subject' => 'x', 'body' => '<p>x</p>', 'to' => 'all'])->assertForbidden();
        }
        $this->login('hq.admin');
        $this->get('/mail/write')->assertOk()->assertSee('summernote-lite.min.js', false)->assertSee('Chosen staff');
        $this->getJson('/mail/people?q=zubaida+qamail')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $p->id);
        $picture = $this->postJson('/mail/image', ['image' => UploadedFile::fake()->image('a.png', 900, 400)])->assertOk()->json('url');
        $this->postJson('/mail/image', ['image' => UploadedFile::fake()->create('a.php', 3)])->assertUnprocessable();

        // One person, with a picture, colours and a trick that must not survive.
        $body = '<h2>Good news</h2><p style="text-align:center;color:#c00000;position:fixed">Dear {name}, your ID is {user_id}.</p><img src="'.$picture.'" style="width: 50%"><img src="https://evil.invalid/x.png"><script>alert(1)</script><p onclick="x()">{{ contact.EMAIL }}</p><p><a class="mail-btn" href="https://nsubeb.com/x">Open</a></p>';
        $url = $this->post('/mail/write', ['subject' => 'For {first_name}', 'body' => $body, 'to' => 'people', 'people' => [$p->id]])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Send to 1 staff')->assertSee('Zubaida Qamail');
        $seen = $this->get($url.'/view')->assertOk()->assertSee('Dear Zubaida Qamail')->assertSee($p->identifier)->assertSee('All rights reserved')->assertSee('Universal Basic Education Board')->assertDontSee('evil.invalid')->assertDontSee('alert(1)')->assertDontSee('onclick')->assertDontSee('position:fixed')->getContent();
        $this->assertStringContainsString('text-align:center', $seen);
        $this->assertStringContainsString(url($picture), $seen);
        $this->post($url, ['action' => 'test', 'address' => 'me@gmail.com'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'send'])->assertSessionHasNoErrors();
        $sent = collect(Http::recorded())->map(fn ($x) => $x[0])->last(fn ($r) => str_starts_with($r['tags'][0], 'message'));
        $this->assertSame([['email' => 'zubaida.qamail@gmail.com', 'name' => 'Zubaida Qamail']], $sent['messageVersions'][0]['to']);
        $this->assertSame('Zubaida', $sent['messageVersions'][0]['params']['first_name']);
        $this->assertSame('For {{params.first_name}}', $sent['subject']);
        $this->assertStringContainsString('{{params.name}}', $sent['htmlContent']);
        $this->assertStringNotContainsString('{{ contact', $sent['htmlContent']);
        $this->post($url, ['action' => 'send'])->assertSessionHasErrors('record'); // never twice
        $this->assertSame(1, DB::table('mail_receipts')->count());

        // A group, where one address is refused by Brevo: the others still go out.
        $finance = ['subject' => 'Group', 'body' => '<p>Hello</p>', 'to' => 'group', 'place' => 'hq', 'department' => 'Finance and Accounts'];
        $this->post('/mail/write', ['place' => '', 'department' => '', 'work' => ''] + $finance)->assertSessionHasErrors('record');
        $url = $this->post('/mail/write', $finance)->assertSessionHasNoErrors()->headers->get('Location');
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.brevo.com/*' => fn ($r) => str_contains(json_encode($r['messageVersions']), 'yahoo') ? Http::response(['code' => 'invalid_parameter', 'message' => 'email is not valid'], 400) : Http::response(['messageIds' => ['<g@brevo>']], 201)]);
        $this->post($url, ['action' => 'send'])->assertSessionHasNoErrors();
        $id = (int) basename($url);
        $this->assertSame(['failed' => 1, 'sent' => 1], DB::table('mail_sends')->where('mail_id', $id)->orderBy('state')->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->map(fn ($n) => (int) $n)->all());
        $this->get($url)->assertOk()->assertSee('email is not valid');

        // All staff: everybody finds it in the portal; no plan left at Brevo means waiting, not losing.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.brevo.com/*' => Http::response(['code' => 'not_enough_credits'], 402)]);
        $url = $this->post('/mail/write', ['subject' => 'Everybody', 'body' => '<p>Hello {name}</p>', 'to' => 'all'])->headers->get('Location');
        $this->post($url, ['action' => 'send'])->assertSessionHas('why');
        $id = (int) basename($url);
        $staff = DB::table('people as x')->join('postings as h', fn ($j) => $j->on('h.person_id', 'x.id')->where('h.current', 1))->join('units as u', 'u.id', 'h.unit_id')->where(['x.kind' => 'staff', 'u.active' => 1])->whereNull('x.archived_at')->whereIn('u.id', app(\App\Registry::class)->units(auth()->user(), 'mail.send')->pluck('units.id'))->count();
        $this->assertSame($staff, DB::table('mail_receipts')->where('mail_id', $id)->count());
        $this->assertSame(2, DB::table('mail_sends')->where(['mail_id' => $id, 'state' => 'waiting'])->count());
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.brevo.com/*' => Http::response(['messageIds' => ['<a@brevo>', '<b@brevo>']], 201)]);
        Artisan::call('nsubeb:mail-send');
        $this->assertSame(2, DB::table('mail_sends')->where(['mail_id' => $id, 'state' => 'sent'])->count());

        // The staff's own inbox: only what was sent to them.
        $this->flushSession()->actingAs(User::find($q->user_id));
        $this->get('/messages')->assertOk()->assertSee('Everybody')->assertDontSee('For {first_name}');
        $this->get("/messages/$id")->assertOk();
        $this->get("/messages/$id/view")->assertOk()->assertSee('Hello Musa Qamail');
        $this->assertNotNull(DB::table('mail_receipts')->where(['mail_id' => $id, 'person_id' => $q->id])->value('read_at'));
        $this->get('/messages/'.DB::table('mails')->where('subject', 'For {first_name}')->value('id'))->assertNotFound();
        $this->get('/mail')->assertForbidden();
    }

    public function test_settings_belong_to_headquarters_and_nothing_goes_out_without_brevo(): void
    {
        Http::fake();
        $this->login('lafia.admin')->get('/mail/settings')->assertForbidden();
        $this->login('hq.admin')->get('/mail/settings')->assertOk()->assertSee('There is no Brevo key yet');
        $d = ['sender_name' => 'NSUBEB', 'sender_address' => 'info@nsubeb.com', 'reply_to' => '', 'domain' => 'nsubeb.com', 'rights' => '© {year} QA rights', 'live' => 1];
        foreach (array_keys(Mailer::AUTO) as $code) {
            $d += [$code.'_subject' => "QA $code", $code.'_body' => "Dear {name},\n\nQA text", $code.'_on' => 1];
        }
        $this->post('/mail/settings', ['domain' => 'bad domain'] + $d)->assertSessionHasErrors('domain');
        $this->post('/mail/settings', $d)->assertSessionHasNoErrors();
        $this->assertTrue(Mailer::live());
        $this->get('/mail/settings/reset')->assertOk()->assertSee('QA text')->assertSee('© '.now()->year.' QA rights')->assertSee('Choose a new password');
        $url = $this->post('/mail/write', ['subject' => 'Quiet', 'body' => '<p>Hello</p>', 'to' => 'all'])->headers->get('Location');
        $this->post($url, ['action' => 'send'])->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, DB::table('mail_receipts')->count());
        Http::assertNothingSent();
    }
}
