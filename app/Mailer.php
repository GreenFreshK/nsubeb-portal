<?php

namespace App;

use App\Models\User;
use App\Models\WebRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Every email of the portal goes out here, through Brevo (owner request, 20 December 2026). One look for all: the Board's
 * logo, colours and name on top, the text, and the address and rights of the Board below (resources/views/mail/frame).
 *
 * Nobody sees the addresses of the others: each person gets an email of their own. Brevo is asked over https, so this
 * also works at a host that closes the mail ports. The key is only in .env; the sender and the texts are at /mail/settings.
 */
class Mailer
{
    // Brevo takes up to 1000 separate emails in one request.
    const CHUNK = 500;

    // An email still waiting after this many days is not sent any more, because the news is old.
    const DAYS = 3;

    const SETTINGS = [
        'domain' => 'nsubeb.com', 'sender_name' => 'NSUBEB', 'sender_address' => '', 'reply_to' => '', 'live' => '0',
        'rights' => "© {year} Nasarawa State Universal Basic Education Board. All rights reserved.\nThe name and logo of NSUBEB belong to the Board and may not be used without its permission.",
        'welcome.on' => '1', 'welcome.subject' => 'Your NSUBEB staff account',
        'welcome.body' => "Dear {name},\n\nThis email address is now linked to your NSUBEB staff account.\n\nYour user ID: {user_id}\nYour Board email address: {board_email}\n\nIf you forget your password, choose \"Forgot password?\" on the sign-in page and we send a link here.\n\nIf this is not you, please tell the Board.",
        'reset.on' => '1', 'reset.subject' => 'Choose a new password',
        'reset.body' => "Dear {name},\n\nSomebody asked for a new password for your NSUBEB account ({user_id}). Press the button to choose one. It works once, for {minutes} minutes.\n\nIf it was not you, you need not do anything. Your password stays as it is.",
        'password.on' => '1', 'password.subject' => 'Your password was changed',
        'password.body' => "Dear {name},\n\nThe password of your NSUBEB account ({user_id}) was changed on {time}.\n\nIf it was not you, choose \"Forgot password?\" on the sign-in page at once and tell the Board.",
    ];

    /** code => [name, when it is sent, text of its button, marks that can be used]. */
    const AUTO = [
        'welcome' => ['Account linked', 'when a member of staff adds their own email address', 'Sign in', ['name', 'user_id', 'board_email']],
        'reset' => ['Forgotten password', 'when somebody asks for a new password', 'Choose a new password', ['name', 'user_id', 'minutes']],
        'password' => ['Password changed', 'after a password was changed', 'Go to the portal', ['name', 'user_id', 'time']],
    ];

    /** Marks the writer of a message can use, and what they become. */
    const MARKS = ['name' => 'Full name', 'first_name' => 'First name', 'user_id' => 'User ID', 'board_email' => 'Board email'];

    const WHY = 'This is an automatic email about your account.';

    // ---- Settings ---------------------------------------------------------------------------------------------

    public static function setting(string $key): string
    {
        return (string) (DB::table('mail_settings')->where('key', $key)->value('value') ?? self::SETTINGS[$key]);
    }

    public static function save(array $values): void
    {
        $before = [];
        foreach (array_intersect_key($values, self::SETTINGS) as $key => $value) {
            $old = self::setting($key);
            if ($old !== (string) $value) {
                $before[$key] = [$old, (string) $value];
                DB::table('mail_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'officer' => auth()->id(), 'updated_at' => now()]);
            }
        }
        $before && Registry::audit('mail.settings', $before);
    }

    /** Is there a key and a sender? Without them nothing is sent. */
    public static function ready(): bool
    {
        return config('brevo.key') !== '' && self::setting('sender_address') !== '';
    }

    /** Do the mailboxes of the Board's own addresses exist yet? */
    public static function live(): bool
    {
        return self::setting('live') === '1';
    }

    // ---- The look ---------------------------------------------------------------------------------------------

    /** Logo, colours, names and contact details, as they are on the public website. */
    public static function brand(): array
    {
        $live = fn (string $type) => WebRevision::published()->whereHas('entry', fn ($e) => $e->where('type', $type))->orderByDesc('publish_at')->orderByDesc('id');
        $b = $live('branding')->first();
        $c = $live('contact')->first();

        return ['state' => $b->title ?? 'Nasarawa State', 'board' => $b->summary ?? 'Universal Basic Education Board', 'motto' => $b->options['footer'] ?? '', 'forest' => $b->options['forest'] ?? '#064934', 'gold' => $b->options['gold'] ?? '#e7ba61',
            'logo' => $b?->cover()?->key, 'address' => $c->options['address'] ?? '', 'phone' => $c->options['phone'] ?? '',
            'social' => $live('social')->get()->filter(fn ($s) => ! empty($s->options['url']))->map(fn ($s) => [config('website.networks')[$s->options['network'] ?? 'other'] ?? $s->title, $s->options['url']])->values()->all(),
            'rights' => str_replace('{year}', now()->format('Y'), self::setting('rights'))];
    }

    /** The logo as a PNG, because many mail programs cannot show the WebP of the website. */
    public static function logo(string $key): ?string
    {
        $to = "mail/logo-$key.png";
        if (! Images::exists($to)) {
            $from = (self::brand()['logo'] ?? null) === $key ? Images::get("website/$key.webp") : null;
            if (! $from) {
                return null;
            }
            Images::put($to, (string) \Intervention\Image\ImageManager::gd()->read($from)->scaleDown(220, 220)->toPng());
        }

        return Images::get($to);
    }

    /** Safe HTML of a typed message: the styles the editor offers, and only pictures uploaded for emails. */
    public static function clean(string $html): string
    {
        static $purifier;
        if (! $purifier) {
            $dir = storage_path('framework/cache/purifier');
            is_dir($dir) || @mkdir($dir, 0775, true);
            $c = \HTMLPurifier_Config::createDefault();
            $c->set('HTML.Allowed', 'p[style],div[style],span[style],font[color],b,strong,i,em,u,s,strike,sub,sup,br,hr,ul[style],ol[style],li[style],h2[style],h3[style],h4[style],blockquote[style],table[style],thead,tbody,tr,th[style|colspan|rowspan],td[style|colspan|rowspan],a[href|class|style],img[src|alt|width|height|style]');
            $c->set('CSS.AllowedProperties', 'color,background-color,text-align,font-weight,font-style,text-decoration,font-size,line-height,width,float,margin-left');
            $c->set('Attr.AllowedClasses', ['mail-btn']);
            $c->set('Cache.SerializerPath', $dir);
            $c->set('URI.AllowedSchemes', ['https' => true, 'http' => true, 'mailto' => true, 'tel' => true]);
            $c->set('URI.DisableExternalResources', true);
            $purifier = new \HTMLPurifier($c);
        }
        $html = preg_replace('~src="https?://[^"/]+/mail-media/~i', 'src="/mail-media/', $html);

        return trim(preg_replace('~<img(?![^>]*\ssrc="/mail-media/[0-9a-f-]{36}")[^>]*>~i', '', $purifier->purify($html)));
    }

    /** Pictures of a message: their ids. */
    public static function pictures(string $html): array
    {
        preg_match_all('~src="/mail-media/([0-9a-f-]{36})"~', $html, $m);

        return array_values(array_unique($m[1]));
    }

    /** Mail programs ignore style sheets, so every element carries its own style. What the writer chose comes last and wins. */
    private static function inline(string $html, array $b): string
    {
        $css = ['p' => 'margin:0 0 16px', 'h2' => 'margin:8px 0 14px;font-family:Georgia,serif;font-size:24px;line-height:1.25;font-weight:normal;color:'.$b['forest'], 'h3' => 'margin:8px 0 10px;font-size:18px;line-height:1.35;color:'.$b['forest'], 'h4' => 'margin:8px 0 8px;font-size:16px;color:'.$b['forest'],
            'ul' => 'margin:0 0 16px;padding-left:22px', 'ol' => 'margin:0 0 16px;padding-left:22px', 'li' => 'margin:0 0 6px', 'a' => 'color:'.$b['forest'].';text-decoration:underline', 'blockquote' => 'margin:0 0 16px;padding:10px 16px;border-left:4px solid '.$b['gold'].';background-color:#f6f4ec',
            'table' => 'width:100%;margin:0 0 16px;border-collapse:collapse', 'td' => 'padding:8px 10px;border:1px solid #dde4dd;vertical-align:top', 'th' => 'padding:8px 10px;border:1px solid #dde4dd;background-color:#f1f5f1;text-align:left', 'img' => 'max-width:100%;height:auto;border:0;border-radius:8px', 'hr' => 'margin:22px 0;border:0;border-top:1px solid #dde4dd'];
        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8"?><div id="all">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        foreach ($css as $tag => $style) {
            foreach ($doc->getElementsByTagName($tag) as $el) {
                if ($tag === 'a' && $el->getAttribute('class') === 'mail-btn') {
                    $style = "display:inline-block;padding:13px 26px;border-radius:8px;background-color:{$b['forest']};color:#ffffff;font-weight:bold;text-decoration:none";
                } elseif ($tag === 'a') {
                    $style = $css['a'];
                }
                $el->setAttribute('style', $style.';'.$el->getAttribute('style'));
                if ($tag === 'img') {
                    $el->setAttribute('src', url($el->getAttribute('src')));
                }
            }
        }
        $all = $doc->getElementsByTagName('div')->item(0);

        return implode('', array_map(fn ($n) => $doc->saveHTML($n), iterator_to_array($all->childNodes)));
    }

    /** The whole email. $button is [text, address]. */
    public static function frame(string $subject, string $html, ?array $button = null, string $why = 'You receive this because you work for basic education in Nasarawa State.'): string
    {
        $b = self::brand();

        return view('mail.frame', ['b' => $b, 'subject' => $subject, 'html' => self::inline($html, $b), 'button' => $button, 'why' => $why, 'logo' => $b['logo'] ? url("/mail-media/logo-{$b['logo']}.png") : null, 'lead' => Str::limit(RichText::plain($html), 110)])->render();
    }

    /** The same words without pictures and colours, for mail programs that ask for it. */
    private static function plain(string $html, ?array $button = null): string
    {
        $t = preg_replace('~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
        $t = html_entity_decode(strip_tags(preg_replace('~<(br|/p|/li|/tr|/h\d|/div)[^>]*>~i', "\n", $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $t)).($button ? "\n\n$button[0]: $button[1]" : '')."\n\nNasarawa State Universal Basic Education Board";
    }

    // ---- Brevo ------------------------------------------------------------------------------------------------

    /**
     * Asks Brevo to send one email to each of $to: [['address', 'name', 'marks' => [...]]]. Returns [true, numbers],
     * [false, reason] when it was certainly not sent, or [null, reason] when nobody knows.
     */
    private static function ask(string $subject, string $html, string $text, array $to, string $tag): array
    {
        $sender = ['name' => self::setting('sender_name'), 'email' => self::setting('sender_address')];
        $reply = self::setting('reply_to');
        $marks = fn (string $t) => preg_replace('/\{('.implode('|', array_keys(self::MARKS)).')\}/', '{{params.$1}}', str_replace(['{{', '{%'], ['{ {', '{ %'], $t));
        $tidy = fn ($v) => preg_replace('/[<>&"{}]/', '', (string) $v);
        try {
            $r = Http::withHeaders(['api-key' => config('brevo.key'), 'Accept' => 'application/json'])->connectTimeout(10)->timeout(40)->post(config('brevo.url'), array_filter([
                'sender' => $sender, 'replyTo' => $reply ? ['email' => $reply] : null, 'subject' => $marks($subject), 'htmlContent' => $marks($html), 'textContent' => $marks($text), 'tags' => [$tag],
                'messageVersions' => array_map(fn ($x) => ['to' => [array_filter(['email' => $x['address'], 'name' => $tidy($x['name'] ?? '')])], 'params' => array_map($tidy, $x['marks'] ?? []) ?: ['name' => '']], $to)]));
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return [null, 'Brevo did not answer. The email may or may not have been sent.'];
        }
        if ($r->successful()) {
            return [true, (array) ($r->json('messageIds') ?? [$r->json('messageId')])];
        }
        if ($r->serverError()) {
            return [null, 'Brevo had a fault. The email may or may not have been sent.'];
        }

        return [false, match ($r->status()) {
            401, 403 => 'stop:Brevo refused the key. Check BREVO_API_KEY and the allowed IP addresses in Brevo.', 402 => 'stop:The Brevo plan has no emails left for now.', 429 => 'stop:Brevo asks us to wait a little.',
            default => Str::limit((string) ($r->json('message') ?: 'Brevo refused the email.'), 180),
        }];
    }

    /** One try-out of a message. Returns null, or what went wrong. */
    public static function test(string $subject, string $body, string $address, array $marks): ?string
    {
        [$ok, $said] = self::ask('[Test] '.$subject, self::frame($subject, $body), self::plain($body), [['address' => $address, 'name' => $marks['name'] ?? '', 'marks' => $marks]], 'test');

        return $ok ? null : preg_replace('/^stop:/', '', $said);
    }

    /** Sends what is waiting, for one message or for all, for about $seconds. Returns null, or why it stopped. */
    public static function pump(?int $mail = null, int $seconds = 20): ?string
    {
        // A request that died half way: nobody knows whether these went out, so they are not sent twice by themselves.
        DB::table('mail_sends')->where('state', 'sending')->where('tried_at', '<', now()->subMinutes(15))->update(['state' => 'failed', 'reason' => 'Interrupted. The email may or may not have been sent.']);
        DB::table('mail_sends')->where('state', 'waiting')->where('created_at', '<', now()->subDays(self::DAYS))->update(['state' => 'failed', 'reason' => 'Waited too long, so it was not sent.']);
        if (! self::ready()) {
            return 'Brevo is not set up yet.';
        }
        $end = microtime(true) + $seconds;
        $frames = [];
        do {
            $id = $mail ?? DB::table('mail_sends')->where('state', 'waiting')->whereNotNull('mail_id')->min('mail_id');
            if (! $id) {
                return null;
            }
            $claim = (string) Str::uuid();
            if (! DB::table('mail_sends')->where(['mail_id' => $id, 'state' => 'waiting'])->orderBy('id')->limit(self::CHUNK)->update(['state' => 'sending', 'claim' => $claim, 'tried_at' => now()])) {
                return null;
            }
            $m = DB::table('mails')->find($id);
            $frames[$id] ??= [self::frame($m->subject, $m->body), self::plain($m->body)];
            $people = StaffMail::marks(DB::table('mail_sends')->where('claim', $claim)->pluck('person_id')->all());
            $rows = DB::table('mail_sends')->where('claim', $claim)->orderBy('id')->get()->map(fn ($s) => ['id' => $s->id, 'address' => $s->address, 'name' => $people[$s->person_id]['name'] ?? '', 'marks' => $people[$s->person_id] ?? []])->all();
            if ($stop = self::batch($m->subject, $frames[$id], $rows, "message-$id")) {
                return $stop;
            }
        } while (microtime(true) < $end);

        return null;
    }

    private static function batch(string $subject, array $frame, array $rows, string $tag): ?string
    {
        [$ok, $said] = self::ask($subject, $frame[0], $frame[1], $rows, $tag);
        $ids = array_column($rows, 'id');
        if ($ok) {
            foreach ($rows as $i => $x) {
                DB::table('mail_sends')->where('id', $x['id'])->update(['state' => 'sent', 'reason' => null, 'message' => isset($said[$i]) ? mb_substr((string) $said[$i], 0, 190) : null]);
            }

            return null;
        }
        if ($ok === false && str_starts_with($said, 'stop:')) {
            DB::table('mail_sends')->whereIn('id', $ids)->update(['state' => 'waiting', 'claim' => null]);

            return substr($said, 5);
        }
        // One wrong address makes Brevo refuse the whole list, so the list is halved until only that one is left.
        if ($ok === false && count($rows) > 1) {
            foreach (array_chunk($rows, (int) ceil(count($rows) / 2)) as $half) {
                if ($stop = self::batch($subject, $frame, $half, $tag)) {
                    DB::table('mail_sends')->whereIn('id', $ids)->where('state', 'sending')->update(['state' => 'waiting', 'claim' => null]);

                    return $stop;
                }
            }

            return null;
        }
        DB::table('mail_sends')->whereIn('id', $ids)->update(['state' => 'failed', 'reason' => mb_substr($said, 0, 200)]);

        return null;
    }

    // ---- Automatic emails -------------------------------------------------------------------------------------

    /** The text of an automatic email as HTML, with the details of the person filled in. */
    public static function words(string $code, array $vars): string
    {
        $fill = fn ($text) => preg_replace_callback('/\{(\w+)\}/', fn ($m) => isset($vars[$m[1]]) ? e($vars[$m[1]]) : $m[0], e($text));

        return implode('', array_map(fn ($p) => '<p>'.nl2br($fill($p), false).'</p>', preg_split("/\n\s*\n/", trim(self::setting("$code.body")))));
    }

    /** Sends an automatic email after the page was answered, so the visitor neither waits nor learns who has an account. */
    public static function auto(string $code, int $user, array $addresses, array $vars = [], ?\Closure $link = null): void
    {
        $addresses = array_values(array_filter($addresses, [StaffEmail::class, 'real']));
        if (! $addresses || ! self::ready() || ($code !== 'reset' && self::setting("$code.on") !== '1')) {
            return;
        }
        $u = DB::table('users as u')->leftJoin('people as p', 'p.user_id', 'u.id')->where('u.id', $user)->first(['u.name', 'u.username', 'u.email', 'p.id as person']);
        $vars += ['name' => $u->name, 'user_id' => $u->username ?? $u->email, 'board_email' => $u->person ? StaffEmail::board((int) $u->person) ?? '' : '', 'time' => now('Africa/Lagos')->format('j F Y, g:i a')];
        $subject = self::setting("$code.subject");
        $body = self::words($code, $vars);
        app()->terminating(function () use ($code, $u, $addresses, $subject, $body, $link) {
            foreach ($addresses as $address) {
                try {
                    $button = [self::AUTO[$code][2], $link ? $link($address) : url('/login')];
                    [$ok, $said] = self::ask($subject, self::frame($subject, $body, $button, self::WHY), self::plain($body, $button), [['address' => $address, 'name' => $u->name]], $code);
                    // The text is not kept, because it may hold a link that changes the password.
                    DB::table('mail_sends')->insert(['code' => $code, 'person_id' => $u->person, 'address' => $address, 'state' => $ok ? 'sent' : 'failed', 'reason' => $ok ? null : mb_substr(preg_replace('/^stop:/', '', $said), 0, 200), 'message' => $ok ? mb_substr((string) ($said[0] ?? ''), 0, 190) : null, 'tried_at' => now()]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    /** The link for a new password, to every address of the person that works. */
    public static function reset(User $user, string $token, ?string $typed = null): void
    {
        $link = fn (string $address) => url('/reset/'.$token).'?email='.urlencode($address);
        $to = StaffEmail::reach((int) $user->id);
        if ($to && self::ready()) {
            self::auto('reset', (int) $user->id, $to, ['minutes' => config('auth.passwords.users.expire', 60)], $link);
        } elseif (app()->environment('local', 'testing')) {
            // While nothing can be sent, the developer finds the link in a private file. Never log the link.
            $address = $user->email ?? $typed ?? 'user-'.$user->id;
            Storage::disk('local')->put('recovery/'.hash('sha256', $address).'.txt', $link($address));
        } else {
            Registry::audit('recovery.not_sent', ['user_id' => $user->id]);
        }
    }
}
