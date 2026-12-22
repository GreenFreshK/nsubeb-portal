<?php

namespace App;

/**
 * Formatted text of questions, lessons and supplements. Maths is written as \( \), $ $, \[ \] or $$ $$ and is kept
 * exactly; everything around it passes an allowlist, so no script, style, event or outside picture can be stored.
 * Pages show it in an element with class "rich", where /math.js draws the maths with KaTeX from this server.
 */
class RichText
{
    const SHORT = 'b,strong,i,em,u,s,sub,sup,br,p,ul,ol,li,table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],code';

    const LONG = self::SHORT.',h2,h3,h4,blockquote,pre,hr,a[href],img[src|alt]';

    const MATH = '/\$\$(.+?)\$\$|\\\\\[(.+?)\\\\\]|\\\\\((.+?)\\\\\)|(?<![\\\\$\w])\$(?=[^\s$])([^$\n]*?[^\s$\\\\])\$(?![\d$])/su';

    /** Safe HTML of what was typed or pasted. $long adds headings, links and the portal's own pictures. */
    public static function clean(?string $text, bool $long = false): string
    {
        $text = trim(str_replace(["\r\n", "\r", "\u{a0}", '&nbsp;'], ["\n", "\n", ' ', ' '], (string) $text));
        if ($text === '') {
            return '';
        }
        $keep = [];
        $mark = 'm'.bin2hex(random_bytes(6)).'x';
        $text = preg_replace_callback(self::MATH, function ($m) use (&$keep, $mark) {
            $keep[] = e(html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), false);

            return $mark.(count($keep) - 1).'z';
        }, $text);
        $names = preg_replace('/\[[^\]]*\]/', '', $long ? self::LONG : self::SHORT);
        $text = preg_replace('~<(?!/?(?:'.str_replace(',', '|', $names).')\b[^<>]*>)~i', '&lt;', $text);
        if (! preg_match('~<(p|ul|ol|table|h[2-4]|blockquote|pre|div)\b~i', $text)) {
            $text = str_replace("\n", '<br>', $text);
        }
        $html = trim(self::purifier($long)->purify($text));

        return preg_replace_callback("/$mark(\d+)z/", fn ($m) => $keep[(int) $m[1]] ?? '', $html);
    }

    private static function purifier(bool $long): \HTMLPurifier
    {
        static $made = [];
        if (! isset($made[$long])) {
            $dir = storage_path('framework/cache/purifier');
            is_dir($dir) || @mkdir($dir, 0775, true);
            $c = \HTMLPurifier_Config::createDefault();
            $c->set('HTML.Allowed', $long ? self::LONG : self::SHORT);
            $c->set('Cache.SerializerPath', $dir);
            $c->set('URI.AllowedSchemes', ['https' => true, 'http' => true]);
            $c->set('URI.DisableExternalResources', true);
            $c->set('Output.Newline', "\n");
            $made[$long] = new \HTMLPurifier($c);
        }
        $p = $made[$long];
        // Pictures: only files of this portal, served after an access check.
        return $long ? new class($p) extends \HTMLPurifier
        {
            public function __construct(private \HTMLPurifier $inner) {}

            public function purify($html, $config = null)
            {
                return preg_replace('~<img(?![^>]*\ssrc="/learn/file/[0-9a-f-]{36}")[^>]*>~i', '', $this->inner->purify($html, $config));
            }
        } : $p;
    }

    /** Stored text as it is shown in a plain box for changing: line breaks and signs instead of codes. */
    public static function source(?string $html): string
    {
        return html_entity_decode(preg_replace('~<br\s*/?>\n?~i', "\n", (string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Words only, for lists, search and comparing. */
    public static function plain(?string $html, int $limit = 0): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('~<(br|/p|/li|/td|/h\d)[^>]*>~i', ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $limit ? \Illuminate\Support\Str::limit($t, $limit, '…') : $t;
    }

    /** Pictures of the portal used in a text: their ids. */
    public static function pictures(?string $html): array
    {
        preg_match_all('~src="/learn/file/([0-9a-f-]{36})"~', (string) $html, $m);

        return array_values(array_unique($m[1]));
    }

    /** A plain problem with the maths in a text, or null. The drawing itself is checked in the browser's preview. */
    public static function mathProblem(?string $text): ?string
    {
        $left = preg_replace_callback(self::MATH, function ($m) use (&$bad) {
            $in = preg_replace('/\\\\[{}]/', '', implode('', array_slice($m, 1)));
            substr_count($in, '{') === substr_count($in, '}') || $bad = true;

            return '';
        }, (string) $text);

        return match (true) {
            (bool) ($bad ?? false) => 'The maths has a { without its }.',
            (bool) preg_match('/\\\\[(\[)\]]|\$\$/', $left) => 'The maths is opened but not closed, or closed but not opened.',
            default => null,
        };
    }
}
