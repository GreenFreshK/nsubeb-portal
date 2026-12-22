<?php

namespace Tests;

use App\Ops;
use App\Standards;
use App\Support;
use App\SupportBot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** The assistant of the customer service chat: written answers, the way to a person, teaching it, and the AI service. */
class SupportBotTest extends OperationsTestCase
{
    private function say(string $text): array
    {
        $r = $this->postJson('/chat/send', ['kind' => 'text', 'key' => (string) Str::uuid(), 'text' => $text])->assertOk()->json();
        if ($r['chat']['state'] === 'bot') {
            $this->postJson('/chat/assist')->assertOk();
        }

        return $this->last();
    }

    private function last(): array
    {
        return collect($this->getJson('/chat/boot')->json('messages'))->last();
    }

    private function chat(): object
    {
        return DB::table('support_chats')->where('user_id', $this->user('teacher')->id)->first();
    }

    private function online(): void
    {
        DB::table('support_presence')->insert(['user_id' => $this->user('platform')->id, 'seen_at' => now()]);
    }

    public function test_it_answers_from_the_written_answers_and_hands_over_to_a_person()
    {
        Http::fake();
        $this->online();
        $this->as('teacher');
        $a = $this->say('How do i upload my passport photo');
        $this->assertSame('bot', $a['side']);
        $this->assertStringContainsString('My record', $a['text']);
        $this->assertTrue($a['ask']);
        $this->assertSame('bot', $this->chat()->state);
        // Asking for an answer again does not answer twice.
        $this->postJson('/chat/assist')->assertOk();
        $this->assertSame(1, DB::table('support_messages')->where(['chat_id' => $this->chat()->id, 'side' => 'bot'])->count());

        $this->postJson('/chat/solved')->assertOk();
        $case = DB::table('support_cases')->where('chat_id', $this->chat()->id)->first();
        $this->assertSame(['closed', 1], [$this->chat()->state, (int) $case->solved]);
        $this->getJson('/chat/boot')->assertJsonPath('chat.rate', false);
        $this->assertSame('helped', DB::table('support_questions')->where('case_id', $case->id)->value('state'));

        // A new question is a new request. Two questions it cannot answer bring a person.
        $this->assertStringContainsString('do not have an answer', $this->say('zebra umbrella helicopter')['text']);
        $this->assertSame('bot', $this->chat()->state);
        $this->assertSame('system', $this->say('purple elephant')['side']);
        $this->assertSame('waiting', $this->chat()->state);
        $this->postJson('/chat/solved')->assertForbidden();

        $this->as('platform')->postJson('/support/sync', ['tab' => 'waiting'])->assertOk()->assertJsonPath('counts.waiting', 1)->assertJsonPath('counts.bot', 0);
        Http::assertNothingSent();
    }

    public function test_a_person_is_one_press_one_word_or_one_picture_away()
    {
        $this->online();
        $this->as('teacher')->postJson('/chat/person')->assertNotFound();
        $this->say('Hello');
        $this->assertSame('Hello! Ask me a question, or choose one of these.', $this->last()['text']);
        $this->assertCount(4, $this->last()['more']);
        $this->postJson('/chat/person')->assertOk();
        $this->assertSame('waiting', $this->chat()->state);

        $finish = fn () => $this->as('platform')->postJson('/support/'.$this->chat()->id.'/finish')->assertOk();
        $finish();
        $this->as('teacher')->say('I want to talk to a person please');
        $this->assertSame('waiting', $this->chat()->state);
        $finish();
        $this->as('teacher')->say('hello');
        $this->post('/chat/send', ['kind' => 'image', 'key' => (string) Str::uuid(), 'file' => \Illuminate\Http\UploadedFile::fake()->image('a.png', 90, 90)], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('waiting', $this->chat()->state);

        // The team sees what the assistant is doing and can step in.
        $finish();
        $this->as('teacher')->say('hello');
        $id = $this->chat()->id;
        $list = $this->as('platform')->postJson('/support/sync', ['tab' => 'bot', 'chat' => $id])->assertOk();
        $this->assertSame([$id], array_column($list->json('list'), 'id'));
        $this->assertSame('Assistant', collect($list->json('chat.messages'))->firstWhere('side', 'bot')['by']);
        $this->postJson("/support/$id/take")->assertOk();
        $this->assertSame('open', $this->chat()->state);
        $this->as('teacher')->say('How do I change my password?');
        $this->assertSame('visitor', $this->last()['side']);

        // A question left without an answer, because the page was closed, goes to a person.
        $finish();
        $this->as('teacher')->postJson('/chat/send', ['kind' => 'text', 'key' => (string) Str::uuid(), 'text' => 'How do I sign in?'])->assertOk();
        DB::table('support_messages')->where('id', $this->chat()->last_id)->update(['created_at' => now()->subSeconds(60)]);
        $this->postJson('/chat/sync')->assertOk()->assertJsonPath('chat.state', 'bot');
        $this->assertSame('waiting', $this->chat()->state);
    }

    public function test_the_team_teaches_it()
    {
        $this->as('teacher')->get('/support/answers')->assertForbidden();
        $this->say('When does the zebra parade begin?');
        $miss = DB::table('support_questions')->where(['how' => 'miss', 'state' => 'new'])->sole();
        $this->as('platform')->get('/support/answers')->assertOk()->assertSee('When does the zebra parade begin?');
        $this->get("/support/answers?question=$miss->id")->assertOk()->assertSee('name="from"', false);
        $this->post('/support/answers', ['action' => 'save', 'from' => $miss->id, 'question' => 'When does the zebra parade begin?', 'answer' => 'It begins at nine.'])->assertSessionHasNoErrors();
        $this->assertSame('taught', DB::table('support_questions')->where('id', $miss->id)->value('state'));
        $this->post('/support/answers', ['action' => 'save', 'question' => 'When does the zebra parade begin?', 'answer' => 'Another answer.'])->assertSessionHasErrors('question');
        $this->get('/support/answers?try=zebra+parade')->assertOk()->assertSee('It begins at nine.');
        $this->assertSame('It begins at nine.', $this->as('teacher')->say('when is the zebra parade')['text']);

        $id = DB::table('support_answers')->where('question', 'When does the zebra parade begin?')->value('id');
        $this->as('platform')->post('/support/answers', ['action' => 'save', 'id' => $id, 'question' => 'When does the zebra parade begin?', 'answer' => 'It begins at ten.'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('at nine', DB::table('audit_events')->where('action', 'support.answer.saved')->orderByDesc('id')->value('details'));
        $this->post('/support/answers', ['action' => 'off', 'id' => $id]);
        $this->assertNull(SupportBot::reply('zebra parade', true)[1]);
    }

    public function test_the_ai_service_only_words_the_written_answers_and_never_gets_names_or_learners_words()
    {
        $ask = fn ($q) => SupportBot::reply($q, false);
        $fee = (int) DB::table('support_answers')->where('question', 'How much are the school fees?')->value('id');
        $reply = ['answer' => 'Please ask the school about fees.', 'facts' => [$fee], 'human' => false];
        $status = 200;
        Http::fake(function () use (&$reply, &$status) {
            return Http::response(['choices' => [['message' => ['content' => json_encode($reply)]]]], $status);
        });
        config(['ai.env' => ['provider' => 'groq', 'model' => 'm', 'key' => 'gsk_test_value_1234']]);
        // A service is in use, but KEMIS has not allowed it for chats.
        $this->assertSame('list', $ask('How much is school fees')[3]);
        Http::assertNothingSent();

        $this->as('platform');
        Ops::setPolicy(Standards::hq(), 'ai_support_chat', 1, false, today()->toDateString());
        $this->assertSame(['Please ask the school about fees.', $fee, [], 'ai'], $ask('How much are fees for STU/2026/LAF-LEP/00001? Call 0803 123 4567 or ada@example.com'));
        Http::assertSent(fn ($r) => ! preg_match('/LAF-LEP|0803|ada@/', $r->body()) && str_contains($r->body(), '[ID]'));
        $sent = count(Http::recorded());
        $this->assertSame('list', SupportBot::reply('How much are the school fees?', true)[3]);
        $this->assertCount($sent, Http::recorded());

        // An invented fee, an answer without a source and a call for a person are not given as answers.
        foreach ([['answer' => 'The fee is 5000 naira.'] + $reply, ['facts' => [999999]] + $reply, ['human' => true] + $reply, ['answer' => 'See https://example.com/pay'] + $reply] as $bad) {
            $reply = $bad;
            $this->assertSame([null, 'miss'], [$ask('How much is school fees')[1], $ask('How much is school fees')[3]]);
        }
        // When the service breaks, the written answers go on.
        $status = 500;
        $this->assertSame('list', $ask('How much is school fees')[3]);
    }

    public function test_the_report_counts_the_assistant_and_sign_out_asks_first()
    {
        $this->as('teacher')->say('How do I change my password?');
        $row = collect((new \App\Reports\SupportReport)->rows(['from' => today()->toDateString(), 'to' => today()->toDateString()]))->firstWhere('name', 'No topic chosen');
        $this->assertSame([1, 0, 1, 0], [$row['asked'], $row['answered'], $row['assistant'], $row['unanswered']]);
        $page = $this->get('/account')->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'data-confirm="Do you really want to sign out?"'));
    }

    public function test_kemis_chooses_the_service_and_head_office_does_not()
    {
        config(['ai.env' => ['provider' => 'groq', 'model' => 'first', 'key' => 'gsk_test_value_1234'], 'ai.providers.gemini.key' => 'other_value_5678']);
        $lead = \App\Models\User::create(['name' => 'Ruth Gyang', 'email' => 'lead.ai@example.invalid', 'password' => Str::random(20)]);
        DB::table('assignments')->insert(['user_id' => $lead->id, 'role_id' => $this->id('kemis-support-lead', 'roles'), 'unit_id' => Standards::hq(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, DB::table('permission_role as x')->join('roles as r', 'r.id', 'x.role_id')->join('permissions as p', 'p.id', 'x.permission_id')->where(['r.code' => 'subeb-administrator', 'p.code' => 'ai.manage'])->count());
        $this->flushSession()->actingAs($lead->fresh());
        $page = $this->get('/configuration/ai')->assertOk()->assertSee('Groq is in use');
        $this->assertStringNotContainsString('gsk_test', $page->getContent());
        // Preparing another service does not change the one in use.
        $this->post('/configuration/ai', ['action' => 'save', 'code' => 'gemini', 'model' => 'second'])->assertSessionHasNoErrors();
        $this->assertSame(['groq', 'first'], [\App\Ai::active()->code, \App\Ai::active()->model]);
        $this->post('/configuration/ai', ['action' => 'use', 'code' => 'gemini'])->assertSessionHasNoErrors();
        $this->assertSame(['gemini', 'second'], [\App\Ai::active()->code, \App\Ai::active()->model]);
        $this->post('/configuration/ai', ['action' => 'use', 'code' => 'openai'])->assertSessionHasErrors();

        $rules = collect(Ops::POLICIES)->filter(fn ($p) => $p[3] === 'ai.manage')->map(fn ($p) => $p[0])->all();
        $this->assertFalse(SupportBot::ai(false));
        $this->post('/configuration/ai', ['action' => 'rules', 'ai_support_chat' => 1] + $rules)->assertSessionHasNoErrors();
        $this->assertTrue(SupportBot::ai(false));
        $this->post('/configuration/ai', ['action' => 'off'])->assertSessionHasNoErrors();
        $this->assertNull(\App\Ai::active());
    }
}
