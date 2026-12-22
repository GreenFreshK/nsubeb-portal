<?php

namespace Tests;

use App\Support;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Customer service chat: guests and signed-in visitors on one side, the KEMIS team on the other. */
class SupportTest extends OperationsTestCase
{
    /** These tests are about people; the assistant has its own tests in SupportBotTest. */
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('definitions')->insert(['family' => Support::FAMILY, 'code' => 'chat', 'unit_id' => \App\Standards::hq(), 'version' => 1, 'title' => 'Customer service chat', 'body' => json_encode(['bot' => false]), 'state' => 'published', 'effective' => today(), 'officer' => $this->user('platform')->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agent(string $name = 'Ruth Gyang', string $role = 'kemis-support'): \App\Models\User
    {
        $u = \App\Models\User::create(['name' => $name, 'email' => Str::random(8).'@example.invalid', 'password' => Str::random(20)]);
        DB::table('assignments')->insert(['user_id' => $u->id, 'role_id' => $this->id($role, 'roles'), 'unit_id' => \App\Standards::hq(), 'created_at' => now(), 'updated_at' => now()]);

        return $u->fresh();
    }

    private function be2(\App\Models\User $u): static
    {
        return $this->flushSession()->actingAs($u);
    }

    private function guest(?string $token = null): static
    {
        auth()->forgetGuards();
        $this->flushSession();
        $this->withCredentials();
        $this->defaultCookies = $token ? [Support::COOKIE => $token] : [];

        return $this;
    }

    private function text(string $t, array $more = []): array
    {
        return ['kind' => 'text', 'key' => (string) Str::uuid(), 'text' => $t] + $more;
    }

    /** A guest's first message; gives the code from the cookie. */
    private function begin(string $name = 'Comfort Audu'): string
    {
        $r = $this->guest()->postJson('/chat/send', $this->text('Hello, I need help', ['name' => $name, 'contact' => '0800 000 0000', 'topic' => 'Admission']))->assertOk();

        return $r->getCookie(Support::COOKIE)->getValue();
    }

    public function test_a_guest_and_the_team_talk_with_ticks_typing_closing_and_stars()
    {
        $this->guest()->get('/')->assertOk()->assertSee('data-chat="button"', false);
        $this->get('/login')->assertOk()->assertSee('data-chat="button"', false);
        $this->get('/chat')->assertOk()->assertSee('data-chat="page"', false);
        $this->get('/kemis')->assertOk()->assertSee('KEMIS team sign in')->assertSee('action="/login"', false);
        $this->getJson('/chat/boot')->assertOk()->assertJsonPath('guest', true)->assertJsonPath('chat', null);
        $this->postJson('/chat/send', $this->text('No name'))->assertStatus(422);
        // Somebody is at the desk, so no away answer is added, at whatever hour the test runs.
        $agent = $this->agent();
        DB::table('support_presence')->insert(['user_id' => $agent->id, 'seen_at' => now()]);
        $token = $this->begin();
        $chat = DB::table('support_chats')->where('name', 'Comfort Audu')->first();
        $this->assertSame(hash('sha256', $token), $chat->guest);
        $this->assertSame('waiting', $chat->state);

        $this->be2($agent)->get('/dashboard')->assertRedirect('/support');
        $this->get('/support')->assertOk()->assertSee('data-desk', false)->assertDontSee('data-chat=', false);
        $d = $this->postJson('/support/sync', ['tab' => 'waiting', 'chat' => $chat->id, 'read' => true])->assertOk()->json();
        $this->assertSame(1, collect($d['list'])->firstWhere('id', $chat->id)['unread']);
        $this->assertSame('Hello, I need help', $d['chat']['messages'][0]['text']);
        $this->assertSame('0800 000 0000', $d['chat']['about']['rows']['Phone or email']);
        $this->assertSame('Admission', $d['chat']['about']['rows']['Topic']);
        $this->postJson('/support/sync', ['tab' => 'mine', 'chat' => $chat->id, 'after' => $d['chat']['messages'][0]['id'], 'typing' => true])->assertOk();

        $s = $this->guest($token)->postJson('/chat/sync', ['after' => $d['chat']['messages'][0]['id'], 'read' => true])->assertOk()->json();
        $this->assertTrue($s['online']);
        $this->assertTrue($s['chat']['typing']);
        $this->assertSame($d['chat']['messages'][0]['id'], $s['chat']['read']);

        $again = $this->text('Good day. How old is the child?');
        $one = $this->be2($agent)->postJson("/support/$chat->id/send", $again)->assertOk()->json('message.id');
        $this->assertSame($one, $this->postJson("/support/$chat->id/send", $again)->assertOk()->json('message.id'));
        $s = $this->guest($token)->postJson('/chat/sync', ['after' => $d['chat']['messages'][0]['id'], 'read' => false])->assertOk()->json();
        $this->assertSame(['Ruth is helping you now.', 'Good day. How old is the child?'], array_column($s['messages'], 'text'));
        $this->assertSame('Ruth', $s['messages'][1]['by']);
        $this->assertSame(2, $s['unread']);
        $this->assertSame($one, (int) DB::table('support_chats')->where('id', $chat->id)->value('visitor_got'));
        $this->assertLessThan($one, (int) DB::table('support_chats')->where('id', $chat->id)->value('visitor_read'));
        $this->postJson('/chat/sync', ['after' => $one, 'read' => true])->assertOk()->assertJsonPath('unread', 0);
        $this->postJson('/chat/rate', ['stars' => 5])->assertForbidden();

        $this->be2($agent)->postJson("/support/$chat->id/finish")->assertOk();
        $this->postJson("/support/$chat->id/send", $this->text('Late'))->assertStatus(422);
        $this->guest($token)->postJson('/chat/sync', ['after' => $one])->assertOk()->assertJsonPath('chat.rate', true);
        $this->postJson('/chat/rate', ['stars' => 6])->assertStatus(422);
        $this->postJson('/chat/rate', ['stars' => 4])->assertOk();
        $case = DB::table('support_cases')->where('chat_id', $chat->id)->first();
        $this->assertSame([4, 'Admission', (int) $agent->id], [(int) $case->rating, $case->topic, (int) $case->agent_id]);
        $this->assertNotNull($case->first_reply_at);

        // Writing again opens a new case in the same thread and waits for anybody on the team.
        $this->postJson('/chat/send', $this->text('One more question'))->assertOk()->assertJsonPath('chat.state', 'waiting');
        $this->assertSame(2, DB::table('support_cases')->where('chat_id', $chat->id)->count());
        $this->assertNull(DB::table('support_chats')->where('id', $chat->id)->value('agent_id'));

        // A shared computer forgets the chat; the team keeps it.
        $this->postJson('/chat/leave')->assertOk();
        $this->guest($token)->getJson('/chat/boot')->assertOk()->assertJsonPath('messages', []);
        $this->assertSame(5, DB::table('support_messages')->where('chat_id', $chat->id)->whereIn('side', ['visitor', 'agent', 'system'])->where('body', '<>', Support::DEFAULTS['away'])->count());
    }

    public function test_pictures_and_voice_notes_reach_only_the_two_sides()
    {
        Storage::fake('local');
        $token = $this->begin('Danjuma Eze');
        $chat = DB::table('support_chats')->where('name', 'Danjuma Eze')->value('id');
        $send = fn (string $kind, $file, array $more = []) => $this->post('/chat/send', ['kind' => $kind, 'key' => (string) Str::uuid(), 'file' => $file] + $more, ['Accept' => 'application/json']);
        $this->guest($token);
        $image = $send('image', UploadedFile::fake()->image('a.jpg', 600, 400), ['text' => 'My card'])->assertOk()->json('message');
        $voice = $send('voice', UploadedFile::fake()->createWithContent('voice', "\x1A\x45\xDF\xA3".str_repeat('x', 200)), ['seconds' => 7])->assertOk()->json('message');
        $this->assertSame([7, 'voice'], [$voice['seconds'], $voice['kind']]);
        $send('voice', UploadedFile::fake()->createWithContent('voice', '<html>not sound</html>'), ['seconds' => 7])->assertStatus(422);
        $send('image', UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'))->assertStatus(422);
        $send('voice', UploadedFile::fake()->createWithContent('voice', 'OggS'), ['seconds' => 4000])->assertStatus(422);
        $this->get($image['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($voice['url'], ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Type', 'audio/webm');

        $this->guest()->get($image['url'])->assertForbidden();
        $other = $this->begin('Lami Ogah');
        $this->guest($other)->get($voice['url'])->assertForbidden();
        $this->as('teacher')->get($voice['url'])->assertForbidden();
        $agent = $this->agent();
        $this->be2($agent)->get($voice['url'])->assertOk();
        $reply = $this->post("/support/$chat/send", ['kind' => 'voice', 'key' => (string) Str::uuid(), 'seconds' => 3, 'file' => UploadedFile::fake()->createWithContent('voice', "\0\0\0\x18ftypmp42".str_repeat('y', 90))], ['Accept' => 'application/json'])->assertOk()->json('message');
        $this->guest($token)->get($reply['url'])->assertOk()->assertHeader('Content-Type', 'audio/mp4');
    }

    public function test_a_signed_in_visitor_has_one_thread_and_only_the_team_reaches_the_desk()
    {
        $this->as('teacher')->get('/account')->assertOk()->assertSee('data-chat="button"', false);
        $this->postJson('/chat/send', $this->text('I cannot find my class'))->assertOk();
        $teacher = $this->user('teacher');
        $chat = DB::table('support_chats')->where('user_id', $teacher->id)->first();
        $this->assertSame($teacher->name, $chat->name);
        $this->assertNotNull($chat->unit_id);
        $this->as('teacher')->getJson('/chat/boot')->assertOk()->assertJsonPath('messages.0.text', 'I cannot find my class')->assertJsonPath('guest', false);
        foreach (['/support', '/support/team', '/support/settings', '/support/report'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->postJson('/support/sync', ['tab' => 'open'])->assertForbidden();
        $this->postJson("/support/$chat->id/send", $this->text('I am not the team'))->assertForbidden();
        $this->guest()->postJson('/support/sync', ['tab' => 'open'])->assertUnauthorized();

        [$a, $b] = [$this->agent('Ruth Gyang'), $this->agent('Tunde Ogah')];
        $this->be2($a)->postJson("/support/$chat->id/take")->assertOk();
        $this->postJson("/support/$chat->id/give", ['agent' => $teacher->id])->assertStatus(422);
        $this->postJson("/support/$chat->id/give", ['agent' => $b->id])->assertOk();
        $this->assertSame((int) $b->id, (int) DB::table('support_chats')->where('id', $chat->id)->value('agent_id'));
        $this->assertSame([$chat->id], array_column($this->be2($b)->postJson('/support/sync', ['tab' => 'mine', 'q' => Str::limit($teacher->name, 4, '')])->json('list'), 'id'));
        foreach (['/support/team', '/support/settings', '/support/report', '/access'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertSame(0, app(\App\Registry::class)->units($b)->count());
    }

    public function test_the_lead_changes_the_settings_and_the_team_and_reads_the_report()
    {
        $lead = $this->agent('Ruth Gyang', 'kemis-support-lead');
        $this->be2($lead)->get('/support/settings')->assertOk();
        $body = ['title' => 'Help desk', 'bot_name' => 'Helper', 'team' => 'KEMIS Help', 'greeting' => 'Welcome', 'away' => 'We are closed now.', 'from' => '08:00', 'to' => '16:00', 'voice_seconds' => 60, 'topics' => "Fees\nFees\nOther", 'replies' => 'Hello', 'enabled' => 1];
        $this->post('/support/settings', ['to' => '07:00'] + $body)->assertSessionHasErrors('to');
        $this->post('/support/settings', $body)->assertRedirect('/support/settings');
        $s = Support::settings();
        $this->assertSame(['Help desk', ['Fees', 'Other'], [], false, 60], [$s['title'], $s['topics'], $s['days'], $s['guests'], $s['voice_seconds']]);
        $this->guest()->get('/')->assertOk()->assertDontSee('data-chat="button"', false);
        $this->postJson('/chat/send', $this->text('Hi', ['name' => 'Comfort']))->assertForbidden();
        // Nobody is at the desk and there are no working days, so the away answer is sent.
        DB::table('support_presence')->delete();
        $this->as('teacher')->postJson('/chat/send', $this->text('Anybody there?', ['topic' => 'Fees']))->assertOk();
        $this->assertContains('We are closed now.', array_column($this->getJson('/chat/boot')->json('messages'), 'text'));

        $page = $this->be2($lead)->post('/support/team', ['action' => 'add', 'name' => 'Grace Iliya', 'email' => 'grace.support@example.invalid', 'role' => 'kemis-support'])->assertOk()->assertSee('Write this down now');
        preg_match_all('~<code>([^<]+)</code>~', $page->getContent(), $m);
        $grace = \App\Models\User::where('email', 'grace.support@example.invalid')->firstOrFail();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($m[1][1], $grace->password));
        $this->get('/support/team')->assertOk()->assertDontSee($m[1][1]);
        $this->post('/support/team', ['action' => 'add', 'name' => 'Bad Role', 'email' => 'bad@example.invalid', 'role' => 'subeb-administrator'])->assertSessionHasErrors('role');
        $this->post('/support/team', ['action' => 'password', 'user' => $this->user('platform')->id])->assertForbidden();
        $this->post('/support/team', ['action' => 'stop', 'user' => $grace->id])->assertOk();
        $this->assertFalse($grace->fresh()->active);

        $this->get('/support/report')->assertOk()->assertSee('Fees');
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get('/support/report?export='.$format)->assertOk();
        }
    }

    public function test_nobody_writes_or_reads_a_chat_while_impersonating()
    {
        $this->as('teacher')->postJson('/chat/send', $this->text('Private words'))->assertOk();
        $this->as('platform')->post('/impersonation', ['target' => $this->user('teacher')->id, 'mode' => 'act'])->assertRedirect();
        $this->assertTrue((int) auth()->id() === (int) $this->user('teacher')->id);
        $this->get('/account')->assertOk()->assertDontSee('data-chat=', false);
        $this->getJson('/chat/boot')->assertForbidden();
        $this->postJson('/chat/send', $this->text('Not me'))->assertForbidden();
        $this->assertSame(1, DB::table('support_messages')->where('side', 'visitor')->count());
    }
}
