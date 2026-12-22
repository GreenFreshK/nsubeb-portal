<?php

namespace App;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * The AI service used by the portal. The KEMIS team lead chooses the service and the model at /configuration/ai (right
 * ai.manage, owner decision of 20 December 2026); head office does not. One service is in use at a time, or none.
 * Keys are only in .env: they are never typed into a page, kept in the database, shown, logged or audited.
 * What is sent and what comes back (learners' names) is never written to a log.
 */
class Ai
{
    /** Sends words with one picture, several or none, and returns the text of the answer. Throws a message the user can act on. */
    public static function read(object $row, string $prompt, string|array $jpeg, int $wait = 90, int $most = 16000): string
    {
        $pictures = array_map(fn ($j) => ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,'.base64_encode($j)]], array_values((array) $jpeg));
        $answer = self::send($row, fn ($http, $base) => $http->post("$base/chat/completions", ['model' => $row->model, 'max_completion_tokens' => $most,
            'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => $prompt], ...$pictures]]]]), $wait);
        $text = data_get($answer, 'choices.0.message.content');
        if (is_array($text)) {
            $text = implode('', array_column($text, 'text'));
        }

        return is_string($text) ? $text : '';
    }

    /** The key of a service, from .env: its own line, or AI_API_KEY when AI_PROVIDER names it. */
    private static function key(string $code): ?string
    {
        $env = config('ai.env');
        $key = config("ai.providers.$code.key") ?: (($env['provider'] ?? null) === $code ? $env['key'] ?? null : null);

        return filled($key) ? trim($key) : null;
    }

    /** The service in use, or null. Until KEMIS has chosen on the page, the one named in .env is used. */
    public static function active(): ?object
    {
        $rows = DB::table('ai_providers')->whereIn('code', array_keys(config('ai.providers')))->get();
        $env = config('ai.env');
        $row = $rows->isEmpty() && isset(config('ai.providers')[$env['provider'] ?? ''])
            ? (object) ['code' => $env['provider'], 'model' => $env['model'] ?: config("ai.providers.{$env['provider']}.model")]
            : $rows->firstWhere('active', 1);

        return $row && self::key($row->code) ? $row : null;
    }

    private static function send(object $row, \Closure $call, int $wait = 90): array
    {
        $base = config("ai.providers.$row->code.base");
        $fail = fn ($m) => throw ValidationException::withMessages(['ai' => $m]);
        $secret = self::key($row->code);
        $secret || $fail('There is no key for this AI service in the .env file.');
        try {
            $response = $call(Http::withToken($secret)->acceptJson()->withoutRedirecting()->connectTimeout(min(15, $wait))->timeout($wait), $base);
        } catch (ConnectionException) {
            $fail('The AI service could not be reached. Check the internet connection and try again.');
        }
        if ($response->failed()) {
            $fail(match (true) {
                in_array($response->status(), [401, 403], true) => 'The AI service refused the key. KEMIS must check the key in the .env file.',
                $response->status() === 404 => 'The AI service does not have the chosen model. KEMIS must choose another model under AI settings.',
                $response->status() === 413 => 'The photo is too large for the AI service. Take it again from a little further away.',
                $response->status() === 429 => 'The AI service has reached its limit for now. Wait a minute and try again, or type the names.',
                $response->status() === 400 => 'The AI service did not accept the request. The chosen model may not be able to read photos; KEMIS can choose another under AI settings.',
                default => 'The AI service is not working at the moment. Try again later, or type the names.',
            });
        }

        return (array) $response->json();
    }

    /** First JSON object in an answer, whatever the model wrote around it. */
    public static function json(string $text): ?array
    {
        $text = preg_replace('~<think>.*?</think>~s', '', $text);
        $from = strpos($text, '{');
        $to = strrpos($text, '}');
        $data = $from === false || $to === false ? null : json_decode(substr($text, $from, $to - $from + 1), true);

        return is_array($data) ? $data : null;
    }

    // ---- Settings page ----------------------------------------------------------------------------------------

    public function manage(Request $r)
    {
        abort_unless(Ops::root('ai.manage'), 403);
        if ($r->isMethod('post')) {
            Impersonation::guard('ai.manage');

            return redirect('/configuration/ai')->with('status', $r->input('action') === 'rules' ? $this->rules($r) : $this->change($r));
        }
        $hq = Standards::hq();
        $rules = collect(Ops::POLICIES)->filter(fn ($p) => $p[3] === 'ai.manage')->map(fn ($p, $k) => (object) ['label' => $p[4], 'min' => $p[1], 'max' => $p[2], 'value' => Ops::policy($hq, $k)]);

        return view('operations.ai', ['providers' => config('ai.providers'), 'rows' => DB::table('ai_providers')->get()->keyBy('code'), 'on' => self::active(), 'keys' => collect(config('ai.providers'))->map(fn ($p, $code) => self::key($code) !== null), 'rules' => $rules]);
    }

    /** What AI may be used for, and how much. */
    private function rules(Request $r): string
    {
        $keys = array_keys(array_filter(Ops::POLICIES, fn ($p) => $p[3] === 'ai.manage'));
        $d = $r->validate(array_fill_keys($keys, 'required|integer'));
        $hq = Standards::hq();
        DB::transaction(function () use ($keys, $d, $hq) {
            foreach ($keys as $k) {
                (int) $d[$k] === Ops::policy($hq, $k) || Ops::setPolicy($hq, $k, (int) $d[$k], false, today()->toDateString());
            }
        });

        return 'Saved. The portal follows this now.';
    }

    /** The row of a service. Made when KEMIS first touches it, so that the choice on the page replaces the one in .env. */
    private static function row(string $code, ?string $model = null): object
    {
        $env = config('ai.env');
        $row = DB::table('ai_providers')->where('code', $code)->first();
        if (! $row) {
            $first = DB::table('ai_providers')->doesntExist() ? self::active() : null;
            DB::table('ai_providers')->insert(['code' => $code, 'model' => $model ?? (($env['provider'] ?? null) === $code && $env['model'] ? $env['model'] : config("ai.providers.$code.model")), 'active' => $first && $first->code === $code, 'officer' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            // The service of .env stays in use while KEMIS prepares another one.
            $first && $first->code !== $code && self::row($first->code) && DB::table('ai_providers')->where('code', $first->code)->update(['active' => 1]);
        }

        return DB::table('ai_providers')->where('code', $code)->first();
    }

    private function change(Request $r): string
    {
        $d = $r->validate(['action' => 'required|in:save,use,off,test', 'code' => ['required_unless:action,off', 'in:'.implode(',', array_keys(config('ai.providers')))]]);
        if ($d['action'] === 'off') {
            ($on = self::active()) && self::row($on->code);
            DB::table('ai_providers')->update(['active' => 0]);
            Registry::audit('ai.off');

            return 'AI is switched off. Nothing is sent to any AI service.';
        }
        $label = config("ai.providers.{$d['code']}.label");
        if ($d['action'] === 'save') {
            $v = $r->validate(['model' => ['required', 'string', 'max:120', 'regex:~^[A-Za-z0-9][A-Za-z0-9._:/-]*$~D']], ['model.regex' => 'Enter the model name exactly as the service lists it.']);
            $row = self::row($d['code']);
            DB::table('ai_providers')->where('id', $row->id)->update(['model' => $v['model'], 'officer' => auth()->id(), 'updated_at' => now(), 'tested_at' => $row->model === $v['model'] ? $row->tested_at : null]);
            Registry::audit('ai.saved', ['service' => $d['code'], 'before' => $row->model, 'model' => $v['model']]);

            return "$label model saved. Test it before you rely on it.";
        }
        app(Education::class)->check(self::key($d['code']) !== null, "Put the $label key in the .env file first.");
        $row = self::row($d['code']);
        if ($d['action'] === 'use') {
            DB::transaction(function () use ($row) {
                DB::table('ai_providers')->update(['active' => 0]);
                DB::table('ai_providers')->where('id', $row->id)->update(['active' => 1]);
            });
            Registry::audit('ai.in_use', ['service' => $d['code'], 'model' => $row->model]);

            return "$label is now used everywhere in the portal.";
        }

        return $this->test($row, $label);
    }

    /** Gets the live list of models, then has the chosen model read a small made-up picture. No learner data is sent. */
    private function test(object $row, string $label): string
    {
        $list = self::send($row, fn ($http, $base) => $http->get("$base/models"));
        $models = collect($list['data'] ?? [])->pluck('id')->filter(fn ($m) => is_string($m) && strlen($m) <= 120)->map(fn ($m) => preg_replace('~^models/~', '', $m))->sort()->values()->take(300);
        DB::table('ai_providers')->where('id', $row->id)->update(['models' => $models->toJson(), 'tested_at' => null]);
        $image = imagecreatetruecolor(220, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 5, 40, 20, 'SAMPLE 4827', imagecolorallocate($image, 0, 0, 0));
        $big = imagescale($image, 880, 240);
        ob_start();
        imagejpeg($big, null, 90);
        $answer = self::read($row, 'Write only the number shown in this picture.', ob_get_clean());
        app(Education::class)->check(str_contains($answer, '4827'), "The key works, but $row->model could not read the test picture. Choose a model that reads pictures.");
        DB::table('ai_providers')->where('id', $row->id)->update(['tested_at' => now()]);
        Registry::audit('ai.tested', ['service' => $row->code, 'model' => $row->model]);

        return "$label works: $row->model read the test picture correctly.";
    }
}
