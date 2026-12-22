<?php

namespace App;

use Illuminate\Support\Facades\Storage;

/**
 * The graduation certificate as one drawing, A4 portrait (owner request, 19 December 2026). Everything is drawn here as
 * lines, so it prints sharp at any size and uses no outside picture or font. The page shows the same drawing as the PDF.
 */
class CertificateArt
{
    const W = 840;

    const H = 1188;

    // deep: frame and titles; mid: second lines of the frame; gold, light and pale: ornaments; paper: background.
    const THEMES = [
        'green' => ['name' => 'Green and gold', 'deep' => '#0b4a3a', 'mid' => '#1f7a5f', 'gold' => '#b5862b', 'light' => '#e7c873', 'pale' => '#f1e8cf', 'paper' => '#fffdf6'],
        'navy' => ['name' => 'Navy and gold', 'deep' => '#14284f', 'mid' => '#3b62a8', 'gold' => '#b5862b', 'light' => '#e7c873', 'pale' => '#efe8d4', 'paper' => '#fffdf7'],
        'wine' => ['name' => 'Wine and gold', 'deep' => '#5c1428', 'mid' => '#a0455c', 'gold' => '#b5862b', 'light' => '#e7c873', 'pale' => '#f3e6d3', 'paper' => '#fffdf7'],
    ];

    private static array $widths = [];

    private static function n(float $v): string
    {
        $s = number_format($v, 2, '.', '');

        return rtrim(rtrim($s, '0'), '.');
    }

    /** Width of a text in Times, from the font's own tables. */
    public static function width(string $text, float $size, string $style = 'Roman'): float
    {
        if (! isset(self::$widths[$style])) {
            preg_match_all('/^C (\d+) ; WX (\d+)/m', (string) file_get_contents(base_path("vendor/dompdf/dompdf/lib/fonts/Times-$style.afm")), $m);
            self::$widths[$style] = array_combine($m[1], $m[2]);
        }
        $w = 0;
        foreach (mb_str_split($text) as $c) {
            $w += self::$widths[$style][strlen($c) === 1 ? ord($c) : 0] ?? 620;
        }

        return $w * $size / 1000;
    }

    private static function fit(string $text, float $size, float $room, string $style = 'Roman', float $least = 11): float
    {
        while ($size > $least && self::width($text, $size, $style) > $room) {
            $size -= 0.5;
        }

        return $size;
    }

    /** Words in lines no wider than the room. */
    private static function wrap(string $text, float $size, float $room, string $style = 'Roman'): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $last = count($lines) - 1;
            $try = trim($lines[$last].' '.$word);
            if ($lines[$last] !== '' && self::width($try, $size, $style) > $room) {
                $lines[] = $word;
            } else {
                $lines[$last] = $try;
            }
        }

        return $lines;
    }

    // ---- Ornaments --------------------------------------------------------------------------------------------

    /** A closed wavy ring, the line work seen on banknotes. */
    private static function ring(float $cx, float $cy, float $r, float $wave, int $petals, float $turn): string
    {
        $d = '';
        $steps = $petals * 10;
        for ($i = 0; $i < $steps; $i++) {
            $a = 2 * M_PI * $i / $steps;
            $q = $r + $wave * sin($petals * $a + $turn);
            $d .= ($i ? 'L' : 'M').self::n($cx + $q * cos($a)).' '.self::n($cy + $q * sin($a));
        }

        return $d.'Z';
    }

    private static function rosette(float $cx, float $cy, array $rings, string $colour, float $line): string
    {
        $d = '';
        foreach ($rings as [$r, $wave, $petals, $layers]) {
            for ($k = 0; $k < $layers; $k++) {
                $d .= self::ring($cx, $cy, $r, $wave, $petals, 2 * M_PI * $k / $layers);
            }
        }

        return '<path d="'.$d.'" fill="none" stroke="'.$colour.'" stroke-width="'.$line.'"/>';
    }

    /** Woven lines along one side of the frame. */
    private static function weave(float $from, float $to, float $at, float $height, bool $upright, float $turn): string
    {
        $d = '';
        $waves = (int) max(1, round(($to - $from) / 44));
        $steps = $waves * 12;
        for ($i = 0; $i <= $steps; $i++) {
            $p = $from + ($to - $from) * $i / $steps;
            $q = $at + $height * sin(2 * M_PI * $waves * $i / $steps + $turn);
            $d .= ($i ? 'L' : 'M').($upright ? self::n($q).' '.self::n($p) : self::n($p).' '.self::n($q));
        }

        return $d;
    }

    private static function frame(array $t): string
    {
        [$w, $h] = [self::W, self::H];
        $out = '';
        // The band is four bars, so that nothing depends on a fill rule.
        foreach ([[18, 18, $w - 36, 36], [18, $h - 54, $w - 36, 36], [18, 18, 36, $h - 36], [$w - 54, 18, 36, $h - 36]] as [$x, $y, $bw, $bh]) {
            $out .= '<rect x="'.$x.'" y="'.$y.'" width="'.$bw.'" height="'.$bh.'" fill="'.$t['deep'].'"/>';
        }
        foreach ([[M_PI / 2, $t['mid'], 1], [3 * M_PI / 2, $t['mid'], 1], [0, $t['light'], 1.1], [M_PI, $t['light'], 1.1]] as [$turn, $colour, $line]) {
            $d = self::weave(70, $w - 70, 36, 11, false, $turn).self::weave(70, $w - 70, $h - 36, 11, false, $turn).self::weave(70, $h - 70, 36, 11, true, $turn).self::weave(70, $h - 70, $w - 36, 11, true, $turn);
            $out .= '<path d="'.$d.'" fill="none" stroke="'.$colour.'" stroke-width="'.$line.'"/>';
        }
        foreach ([[12, $t['gold'], 1.6], [18, $t['light'], 1.4], [54, $t['light'], 2.4], [60, $t['gold'], 0.9], [66, $t['gold'], 0.5]] as [$in, $colour, $line]) {
            $out .= '<rect x="'.$in.'" y="'.$in.'" width="'.($w - 2 * $in).'" height="'.($h - 2 * $in).'" fill="none" stroke="'.$colour.'" stroke-width="'.$line.'"/>';
        }
        foreach ([[46, 46, 1, 1], [$w - 46, 46, -1, 1], [46, $h - 46, 1, -1], [$w - 46, $h - 46, -1, -1]] as [$x, $y, $sx, $sy]) {
            $out .= '<circle cx="'.$x.'" cy="'.$y.'" r="33" fill="'.$t['paper'].'" stroke="'.$t['gold'].'" stroke-width="1.6"/><circle cx="'.$x.'" cy="'.$y.'" r="29" fill="'.$t['deep'].'"/>'
                .self::rosette($x, $y, [[19, 7, 8, 3]], $t['light'], 0.9).'<circle cx="'.$x.'" cy="'.$y.'" r="6" fill="'.$t['light'].'"/><circle cx="'.$x.'" cy="'.$y.'" r="3" fill="'.$t['deep'].'"/>';
        }

        return $out;
    }

    /** An open book in a ring, shown while headquarters has uploaded no logo. It is not an official crest. */
    private static function emblem(float $cx, float $cy, array $t): string
    {
        $p = fn ($dx, $dy) => self::n($cx + $dx).' '.self::n($cy + $dy);
        $rays = '';
        for ($i = 0; $i < 9; $i++) {
            $a = M_PI + M_PI * ($i + 0.5) / 9;
            $far = $i % 2 ? 25 : 29;
            $rays .= 'M'.$p(16 * cos($a), -2 + 16 * sin($a)).'L'.$p($far * cos($a), -2 + $far * sin($a));
        }

        return '<circle cx="'.$cx.'" cy="'.$cy.'" r="43" fill="'.$t['deep'].'" stroke="'.$t['gold'].'" stroke-width="2.4"/><circle cx="'.$cx.'" cy="'.$cy.'" r="37.5" fill="none" stroke="'.$t['light'].'" stroke-width="1"/>'
            .'<path d="'.$rays.'" fill="none" stroke="'.$t['light'].'" stroke-width="2"/>'
            .'<path d="M'.$p(0, 3).'C'.$p(-8, -4).' '.$p(-18, -4).' '.$p(-27, 0).'L'.$p(-27, 19).'C'.$p(-18, 15).' '.$p(-8, 15).' '.$p(0, 22).'C'.$p(8, 15).' '.$p(18, 15).' '.$p(27, 19).'L'.$p(27, 0).'C'.$p(18, -4).' '.$p(8, -4).' '.$p(0, 3).'Z" fill="#ffffff"/>'
            .'<path d="M'.$p(0, 3).'L'.$p(0, 22).'M'.$p(-22, 5).'C'.$p(-16, 3).' '.$p(-9, 4).' '.$p(-4, 8).'M'.$p(-22, 10).'C'.$p(-16, 8).' '.$p(-9, 9).' '.$p(-4, 13).'M'.$p(22, 5).'C'.$p(16, 3).' '.$p(9, 4).' '.$p(4, 8).'M'.$p(22, 10).'C'.$p(16, 8).' '.$p(9, 9).' '.$p(4, 13).'" fill="none" stroke="'.$t['mid'].'" stroke-width="1.3"/>';
    }

    /** A gold seal with a graduation cap and two ribbons. */
    private static function seal(float $cx, float $cy, array $t): string
    {
        $star = '';
        for ($i = 0; $i < 72; $i++) {
            $r = $i % 2 ? 56 : 63;
            $star .= ($i ? 'L' : 'M').self::n($cx + $r * cos(M_PI * $i / 36)).' '.self::n($cy + $r * sin(M_PI * $i / 36));
        }
        $p = fn ($dx, $dy) => self::n($cx + $dx).' '.self::n($cy + $dy);
        $cap = '<path d="M'.$p(-16, -13).'L'.$p(-16, -1).'C'.$p(-8, 7).' '.$p(8, 7).' '.$p(16, -1).'L'.$p(16, -13).'L'.$p(0, -6).'Z" fill="'.$t['mid'].'"/><path d="M'.$p(0, -33).'L'.$p(31, -20).'L'.$p(0, -7).'L'.$p(-31, -20).'Z" fill="'.$t['deep'].'"/>'
            .'<path d="M'.$p(25, -22).'L'.$p(25, -3).'" stroke="'.$t['deep'].'" stroke-width="1.6" fill="none"/><circle cx="'.self::n($cx + 25).'" cy="'.self::n($cy - 1).'" r="2.8" fill="'.$t['deep'].'"/>';

        return '<path d="M'.$p(-40, 30).'L'.$p(-54, 88).'L'.$p(-36, 80).'L'.$p(-22, 95).'L'.$p(-4, 44).'Z" fill="'.$t['deep'].'"/><path d="M'.$p(40, 30).'L'.$p(54, 88).'L'.$p(36, 80).'L'.$p(22, 95).'L'.$p(4, 44).'Z" fill="'.$t['mid'].'"/>'
            .'<path d="'.$star.'Z" fill="'.$t['gold'].'"/><circle cx="'.$cx.'" cy="'.$cy.'" r="52" fill="'.$t['light'].'"/>'.self::rosette($cx, $cy, [[47, 3, 24, 2]], $t['gold'], 0.8)
            .'<circle cx="'.$cx.'" cy="'.$cy.'" r="41" fill="#fbf0cf" stroke="'.$t['gold'].'" stroke-width="1.4"/>'.$cap;
    }

    // ---- The certificate --------------------------------------------------------------------------------------

    /** Every piece of writing: [x, y, text, size, style, colour, anchor]. Styles are those of Times. */
    private static function writing(array $c, array $t): array
    {
        $mid = self::W / 2;
        $board = mb_strtoupper($c['board']);
        $stage = mb_strtoupper($c['stage']);
        $from = 'of '.$c['school'].($c['lgea'] ? ', '.$c['lgea'] : '');
        $out = [
            [$mid, 244, $board, self::fit($board, 23, 650, 'Bold'), 'Bold', $t['deep'], 'middle'],
            [$mid, 322, $c['title'], self::fit($c['title'], 58, 650, 'Bold'), 'Bold', $t['gold'], 'middle'],
            [$mid, 366, $stage, self::fit($stage, 17, 330, 'Bold'), 'Bold', '#ffffff', 'middle'],
            [$mid, 444, 'This is to certify that', 22, 'Italic', '#3f4650', 'middle'],
            [$mid, 514, $c['name'], self::fit($c['name'], 52, 640, 'BoldItalic', 20), 'BoldItalic', $t['deep'], 'middle'],
            [$mid, 584, $from, self::fit($from, 22, 650, 'Bold', 12), 'Bold', '#23282f', 'middle'],
            [84, 100, 'Certificate number', 12, 'Italic', '#5c646e', 'start'],
            [84, 118, $c['number'], 15, 'Bold', $t['deep'], 'start'],
            [84, 142, 'Learner ID', 12, 'Italic', '#5c646e', 'start'],
            [84, 160, $c['identifier'], 15, 'Bold', $t['deep'], 'start'],
            [709, 184, 'Scan to verify', 12, 'Italic', '#5c646e', 'middle'],
            [$mid, 833, $c['year'], 16, 'Bold', $t['deep'], 'middle'],
            [$mid, 985, 'Given on '.$c['date'], 17, 'Italic', '#3f4650', 'middle'],
            [$mid, 1093, 'Check it at '.$c['site'], self::fit('Check it at '.$c['site'], 14, 600, 'Italic', 9), 'Italic', '#3f4650', 'middle'],
            [$mid, 1074, $c['code'], 15, 'Bold', '#23282f', 'middle'],
        ];
        $size = 22;
        while (count($lines = self::wrap($c['statement'], $size, 620)) > 3 && $size > 13) {
            $size--;
        }
        // Lines of about the same length look better than one word left alone.
        for ($room = 610; count($lines) > 1 && $room > 300 && count($even = self::wrap($c['statement'], $size, $room)) === count($lines); $room -= 10) {
            $lines = $even;
        }
        foreach ($lines as $i => $line) {
            $out[] = [$mid, 630 + $i * ($size + 8), $line, $size, 'Roman', '#23282f', 'middle'];
        }
        foreach ([[206, $c['school_signer'], $c['school_title']], [634, $c['signer'], $c['signer_title']]] as [$x, $name, $title]) {
            if ($name) {
                $out[] = [$x, 902, $name, self::fit($name, 17, 240, 'Bold'), 'Bold', '#23282f', 'middle'];
            }
            $out[] = [$x, $name ? 922 : 904, $title, self::fit($title, 15, 240, 'Italic'), 'Italic', '#3f4650', 'middle'];
        }
        if ($c['sample']) {
            $out[] = [$mid, 1111, 'SAMPLE. Not a real certificate.', 11, 'Bold', '#b3261e', 'middle'];
        }

        return $out;
    }

    private static function picture(?string $id, float $cx, float $bottom, float $w, float $h): string
    {
        $file = "branding/$id.png";
        $png = $id ? Images::get($file) : null;
        if (! $png) {
            return '';
        }
        [$pw, $ph] = getimagesizefromstring($png);
        $k = min($w / $pw, $h / $ph);

        return '<image x="'.self::n($cx - $pw * $k / 2).'" y="'.self::n($bottom - $ph * $k).'" width="'.self::n($pw * $k).'" height="'.self::n($ph * $k).'" xlink:href="data:image/png;base64,'.base64_encode($png).'"/>';
    }

    /** Letters the PDF's built-in fonts do not have, such as the Hausa hooked letters. */
    private static function special(string $text): bool
    {
        return @iconv('UTF-8', 'CP1252', $text) === false;
    }

    /**
     * The drawing. $c: board, logo, title, stage, name, school, lgea, statement, number, identifier, school_signer,
     * school_title, signer, signer_title, signature, year, date, site, url, code, sample, theme.
     */
    public static function svg(array $c, bool $pdf = false): string
    {
        $t = self::THEMES[$c['theme']] ?? self::THEMES['green'];
        $mid = self::W / 2;
        $out = '<rect x="0" y="0" width="'.self::W.'" height="'.self::H.'" fill="'.$t['paper'].'"/>'
            .self::rosette($mid, 570, [[285, 22, 24, 5], [215, 30, 18, 5], [140, 34, 12, 5], [66, 26, 8, 4]], $t['pale'], 0.9).self::frame($t);
        $out .= self::picture($c['logo'], $mid, 206, 130, 116) ?: self::emblem($mid, 152, $t);
        // Ribbon under the title.
        $w = min(400, max(250, self::width(mb_strtoupper($c['stage']), 17, 'Bold') + 70)) / 2;
        $x = fn ($v) => self::n($mid + $v);
        $out .= '<path d="M'.$x(-$w + 8).' 352L'.$x(-$w - 34).' 352L'.$x(-$w - 20).' 366L'.$x(-$w - 34).' 380L'.$x(-$w + 8).' 380Z" fill="'.$t['mid'].'"/><path d="M'.$x($w - 8).' 352L'.$x($w + 34).' 352L'.$x($w + 20).' 366L'.$x($w + 34).' 380L'.$x($w - 8).' 380Z" fill="'.$t['mid'].'"/>'
            .'<rect x="'.$x(-$w).'" y="346" width="'.self::n(2 * $w).'" height="29" fill="'.$t['deep'].'"/><path d="M'.$x(-$w + 6).' 350L'.$x($w - 6).' 350M'.$x(-$w + 6).' 371L'.$x($w - 6).' 371" stroke="'.$t['light'].'" stroke-width="0.8" fill="none"/>';
        // Line under the name.
        $out .= '<path d="M130 534L400 534M440 534L710 534" stroke="'.$t['gold'].'" stroke-width="1.4" fill="none"/><path d="M420 528L432 534L420 540L408 534Z" fill="'.$t['gold'].'"/><circle cx="130" cy="534" r="2.6" fill="'.$t['gold'].'"/><circle cx="710" cy="534" r="2.6" fill="'.$t['gold'].'"/>';
        $out .= self::seal($mid, 815, $t);
        $out .= '<path d="M88 882L324 882M516 882L752 882" stroke="#23282f" stroke-width="1.1" fill="none"/>'.self::picture($c['signature'], 634, 880, 210, 70);
        // QR code with the white border a reader needs.
        $m = Qr::matrix($c['url']);
        $u = 94 / (count($m) + 8);
        $d = '';
        foreach ($m as $row => $cells) {
            $cells = array_values($cells);
            for ($i = 0; $i < count($cells); $i++) {
                if ($cells[$i]) {
                    $run = 1;
                    while (! empty($cells[$i + $run])) {
                        $run++;
                    }
                    $d .= 'M'.round(662 + ($i + 4) * $u, 3).' '.round(75 + ($row + 4) * $u, 3).'h'.round($run * $u, 3).'v'.round($u, 3).'h-'.round($run * $u, 3).'z';
                    $i += $run;
                }
            }
        }
        $out .= '<rect x="662" y="75" width="94" height="94" fill="#ffffff" stroke="'.$t['gold'].'" stroke-width="1.2"/><path d="'.$d.'" fill="#111111"/>';
        // Barcode of the same code.
        $out .= '<rect x="260" y="1006" width="320" height="50" fill="#ffffff"/><path d="'.Barcode::path($c['code'], 290, 1010, 260, 42).'" fill="#111111"/>';
        foreach (self::writing($c, $t) as [$tx, $ty, $text, $size, $style, $colour, $anchor]) {
            if ($pdf && self::special($text)) {
                continue;
            }
            $out .= '<text x="'.self::n($tx).'" y="'.self::n($ty).'" font-family="times" font-size="'.self::n($size).'"'.(str_contains($style, 'Bold') ? ' font-weight="bold"' : '').(str_contains($style, 'Italic') ? ' font-style="italic"' : '').' text-anchor="'.$anchor.'" fill="'.$colour.'">'.e($text).'</text>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="'.self::W.'" height="'.self::H.'" viewBox="0 0 '.self::W.' '.self::H.'">'.$out.'</svg>';
    }

    /** One A4 page for each certificate. */
    public static function pdf(array $list): string
    {
        $k = 595.28 / self::W;
        $html = '';
        foreach ($list as $i => $c) {
            $over = '';
            foreach (self::writing($c, self::THEMES[$c['theme']] ?? self::THEMES['green']) as [$x, $y, $text, $size, $style, $colour, $anchor]) {
                if (self::special($text)) {
                    // DejaVu is about a fifth wider than Times.
                    $s = $size * 0.82;
                    $over .= '<div style="position:absolute;left:'.self::n(($anchor === 'middle' ? $x - 400 : $x) * $k).'pt;width:'.self::n(800 * $k).'pt;top:'.self::n(($y - $s * 1.05) * $k).'pt;font-family:DejaVu Serif;font-size:'.self::n($s * $k).'pt;line-height:1.2;font-style:'.(str_contains($style, 'Italic') ? 'italic' : 'normal').';font-weight:'.(str_contains($style, 'Bold') ? 'bold' : 'normal').';color:'.$colour.';text-align:'.($anchor === 'middle' ? 'center' : 'left').'">'.e($text).'</div>';
                }
            }
            $html .= '<div class="page"'.($i ? ' style="page-break-before:always"' : '').'><img src="data:image/svg+xml;base64,'.base64_encode(self::svg($c, true)).'">'.$over.'</div>';
        }
        $pdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'Times']);
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadHtml('<html><head><meta charset="utf-8"><title>Certificate</title><style>@page{margin:0}body{margin:0}.page{position:relative;width:595.28pt;height:841pt;overflow:hidden}img{display:block;width:595.28pt;height:841pt}</style></head><body>'.$html.'</body></html>');
        $pdf->render();
        \App\Branding::stamp($pdf);

        return $pdf->output();
    }
}
