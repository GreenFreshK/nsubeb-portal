<?php

namespace App\Seeding;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Sample customer service chats: invented people and questions. Made once; a chat that is there already is left alone. */
class SupportSeed
{
    const CONTACT = 'sample@demo.nsubeb.invalid';

    public static function count(): int
    {
        return DB::table('support_chats')->where('contact', self::CONTACT)->count();
    }

    public function run(string $domain): void
    {
        if (self::count()) {
            return;
        }
        $id = fn (string $login) => (int) User::where('email', $login.$domain)->value('id');
        $agent = $id('kemis.agent');
        // [name, login or null, topic, minutes ago, finished, stars, messages: [side, text, minutes after the start]]
        $chats = [
            ['Yakubu Haruna Adamu', 'cpk.teacher', 'Results', 95, false, null, [['visitor', 'Good day. I entered the first term scores for Primary 4 but one learner is missing from the list.', 0], ['agent', 'Good day. Thank you for writing to us. Let me check that for you.', 2], ['agent', 'The learner is in another arm of the class. Please ask your school EMIS officer to check the arm.', 6], ['visitor', 'Thank you, I will ask today.', 8]]],
            ['Zainab Abubakar', 'cpk.learner1', 'Lessons and tests', 40, false, null, [['visitor', 'Please where can I find the English practice questions?', 0]]],
            ['Comfort Audu', null, 'Admission', 25, false, null, [['visitor', 'Hello. My child is six years old. How can I get a place in a primary school in Lafia?', 0], ['visitor', 'We live near the main market.', 1]]],
            ['Danjuma Eze', null, 'I cannot sign in', 2880, true, 5, [['visitor', 'My daughter lost her login card.', 0], ['agent', 'Ask your school office for a new login card. They can print it for you.', 3], ['visitor', 'Thank you very much.', 5]]],
            ['Lami Ogah', null, 'Something else', 5760, true, 4, [['visitor', 'What time does the board office open?', 0], ['agent', 'The office opens at 8 in the morning, from Monday to Friday.', 4]]],
        ];
        foreach ($chats as [$name, $login, $topic, $ago, $finished, $stars, $messages]) {
            $user = $login ? $id($login) : null;
            if ($user && DB::table('support_chats')->where('user_id', $user)->exists()) {
                continue;
            }
            $start = now()->subMinutes($ago);
            $answered = collect($messages)->firstWhere(0, 'agent');
            $officer = $answered ? $agent : null;
            $unit = $user ? DB::table('assignments')->where('user_id', $user)->whereNull('revoked_at')->value('unit_id')
                ?? DB::table('enrolments as e')->join('people as p', 'p.id', 'e.person_id')->where(['p.user_id' => $user, 'e.current' => 1])->value('e.unit_id') : null;
            $chat = DB::table('support_chats')->insertGetId(['user_id' => $user, 'name' => $name, 'contact' => self::CONTACT, 'kind' => $user ? DB::table('people')->where('user_id', $user)->value('kind') ?? 'staff' : 'guest',
                'unit_id' => $unit, 'state' => $finished ? 'closed' : ($answered ? 'open' : 'waiting'), 'agent_id' => $officer, 'created_at' => $start, 'last_at' => $start]);
            $case = DB::table('support_cases')->insertGetId(['chat_id' => $chat, 'topic' => $topic, 'opened_at' => $start, 'agent_id' => $officer, 'first_reply_at' => $answered ? $start->copy()->addMinutes($answered[2]) : null,
                'closed_at' => $finished ? $start->copy()->addMinutes(12) : null, 'closed_by' => $finished ? $agent : null, 'rating' => $stars]);
            if ($finished) {
                $messages[] = ['system', 'This chat is finished. Write again at any time.', 12];
            }
            foreach ($messages as [$side, $text, $after]) {
                $at = $start->copy()->addMinutes($after);
                $last = DB::table('support_messages')->insertGetId(['chat_id' => $chat, 'case_id' => $case, 'side' => $side, 'user_id' => ['agent' => $agent, 'visitor' => $user][$side] ?? null, 'kind' => 'text', 'body' => $text, 'created_at' => $at]);
            }
            $read = $answered ? $last : 0;
            DB::table('support_chats')->where('id', $chat)->update(['case_id' => $case, 'last_id' => $last, 'last_at' => $at, 'visitor_got' => $last, 'visitor_read' => $last, 'agent_got' => $read, 'agent_read' => $read]);
        }
    }
}
