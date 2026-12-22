<?php

namespace App\Reports;

use App\Branding;
use Illuminate\Support\Facades\Storage;

/**
 * Charts of the enrolment figures, for the page /enrolment/charts and for the printed poster (owner request,
 * 19 December 2026). Everything is drawn here as SVG: the page and the PDF show the same drawing, and a poster is sharp
 * at any size. Each mark carries a class, so the page recolours it for the dark theme, and a printed colour for the PDF.
 * Colours follow the meaning everywhere: male, female, area, repeaters and dropouts never change places. The pairs were
 * checked for colour-blind readers.
 */
class EnrolmentCharts
{
    const COLORS = ['male' => '#2563eb', 'female' => '#d6336c', 'area' => '#00a37f', 'repeat' => '#f47230', 'drop' => '#6a4ce2', 'was' => '#93a0b1', 'staff' => '#f2a600', 'ink' => '#1c2430', 'soft' => '#5b6675', 'line' => '#c2c9d2', 'grid' => '#e7ebf0', 'paper' => '#ffffff', 'panel' => '#f5f7fb'];

    // Paper => [label, width and height in millimetres]. All have the same shape, so one drawing fits them.
    const SIZES = ['a4' => ['A4, for a file', 210, 297], 'a3' => ['A3, for a notice board', 297, 420], 'a2' => ['A2, poster', 420, 594], 'a1' => ['A1, large poster', 594, 841], 'a0' => ['A0, very large poster', 841, 1189], 'banner' => ['Banner, 1.2 m by 1.7 m', 1200, 1697]];

    const MOST = 13;

    // ---- Small drawing helpers --------------------------------------------------------------------------------

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** Width of a text in Helvetica, near enough to place and cut labels. */
    private static function width(string $t, float $size): float
    {
        $w = 0;
        foreach (mb_str_split($t) as $c) {
            $w += str_contains("iljtfrI.,:;'|! ", $c) ? 0.31 : (str_contains('mMW%', $c) ? 0.88 : (preg_match('/[A-Zw]/', $c) ? 0.71 : (str_contains('csvxyzk', $c) ? 0.5 : 0.556)));
        }

        return $w * $size;
    }

    private static function text(float $x, float $y, string $t, float $size, string $color = 'ink', string $anchor = 'start', bool $bold = false, string $fill = ''): string
    {
        return '<text x="'.self::n($x).'" y="'.self::n($y).'" font-size="'.self::n($size).'" font-family="helvetica" text-anchor="'.$anchor.'"'.($bold ? ' font-weight="bold"' : '').' class="ch-'.$color.'" fill="'.($fill ?: self::COLORS[$color]).'">'.e($t).'</text>';
    }

    /** A column with rounded top corners, standing on the baseline. */
    private static function column(float $x, float $base, float $w, float $h, string $color, string $tip): string
    {
        $r = min(4, $h, $w / 2);
        $n = fn ($v) => self::n($v);

        return '<path d="M'.$n($x).' '.$n($base).'V'.$n($base - $h + $r).'Q'.$n($x).' '.$n($base - $h).' '.$n($x + $r).' '.$n($base - $h).'H'.$n($x + $w - $r).'Q'.$n($x + $w).' '.$n($base - $h).' '.$n($x + $w).' '.$n($base - $h + $r).'V'.$n($base).'Z"'.self::mark($color, $tip);
    }

    private static function mark(string $color, string $tip): string
    {
        return ' class="ch-mark ch-'.$color.'" fill="'.self::COLORS[$color].'" tabindex="0" data-tip="'.e($tip).'"/>';
    }

    /** Breaks a name over at most $lines lines of a width. */
    private static function wrap(string $name, float $width, float $size, int $lines = 3): array
    {
        $out = [''];
        foreach (explode(' ', $name) as $word) {
            $try = trim(end($out).' '.$word);
            if (end($out) === '' || self::width($try, $size) <= $width) {
                $out[count($out) - 1] = $try;
            } else {
                $out[] = $word;
            }
        }
        $cut = count($out) > $lines;
        $out = array_slice($out, 0, $lines);

        return array_map(function ($l, $i) use ($width, $size, $cut, $lines) {
            $short = $cut && $i === $lines - 1;
            while (mb_strlen($l) > 3 && self::width($l.($short ? '...' : ''), $size) > $width) {
                $l = mb_substr($l, 0, -1);
                $short = true;
            }

            return $short ? rtrim($l, '. ').'...' : $l;
        }, $out, array_keys($out));
    }

    /** 53,498 as 53.5K, where the whole number would be too small to read. The exact one is in the tables. */
    private static function short(float $n): string
    {
        return $n >= 1000000 ? number_format($n / 1000000, 1).'M' : ($n >= 10000 ? number_format($n / 1000, 1).'K' : number_format($n));
    }

    /** Session names that fit: 2026/2027, or 26/27 when there is little room. Returns a function and a text size. */
    private static function sessions(float $slot, float $size): array
    {
        $full = $slot * 0.94 >= self::width('2026/2027', $size * 0.85);

        return [fn ($name) => $full || ! preg_match('/^\d\d(\d\d)\/\d\d(\d\d)$/', $name, $m) ? $name : "$m[1]/$m[2]", min($size, $slot * 0.94 / self::width($full ? '2026/2027' : '26/27', 1))];
    }

    /**
     * Names under the columns: capitals, bold and large (owner, 19 December 2026). When they do not fit side by side at
     * that size they stand upright, as on a printed banner. Returns the height they need and a function that draws one.
     */
    private static function names(array $names, float $slot, float $size, float $room): array
    {
        $names = array_map(fn ($n) => mb_strtoupper($n), $names);
        $words = array_merge(...array_map(fn ($n) => explode(' ', $n), $names ?: ['']));
        $fit = $slot * 0.94 / max(array_map(fn ($w) => self::width($w, 1.06), $words));
        if ($fit >= $size * 1.1) {
            $big = min($size * 1.3, $fit);
            $lines = max(array_map(fn ($n) => count(self::wrap($n, $slot * 0.94 / 1.06, $big)), $names));

            return [$big * (1.2 * $lines + 0.5), function ($x, $base, $name) use ($slot, $big) {
                $out = '';
                foreach (self::wrap(mb_strtoupper($name), $slot * 0.94 / 1.06, $big) as $l => $line) {
                    $out .= self::text($x, $base + $big * (1.25 + 1.2 * $l), $line, $big, 'ink', 'middle', true);
                }

                return $out;
            }];
        }
        // No word is ever cut: the longest one decides the size when there is little height.
        $word = max(array_map(fn ($w) => self::width($w, 1.06), $words));
        $big = min($size * 1.3, $slot * 0.42, $room / ($word * 1.02));
        $long = max($word * $big * 1.02, min($room, $word * $big * 1.35));
        $split = fn ($name) => self::wrap(mb_strtoupper($name), $long / 1.06, $big, 2);
        $need = max(array_map(fn ($n) => max(array_map(fn ($l) => self::width($l, $big * 1.06), $split($n))), $names));

        return [$need + $big * 0.9, function ($x, $base, $name) use ($split, $big) {
            $lines = $split($name);
            $out = '';
            foreach ($lines as $l => $line) {
                $out .= '<g transform="translate('.self::n($x + $big * (0.36 + 1.12 * ($l - (count($lines) - 1) / 2))).','.self::n($base + $big * 0.6).') rotate(-90)">'.self::text(0, 0, $line, $big, 'ink', 'end', true).'</g>';
            }

            return $out;
        }];
    }

    private static function percent(int $n, int $of): string
    {
        return $of ? number_format($n * 100 / $of, 1).'%' : '0%';
    }

    private static function swatch(float $x, float $y, string $color, string $label, float $size): string
    {
        return '<rect x="'.self::n($x).'" y="'.self::n($y - $size * 0.8).'" width="'.self::n($size * 0.85).'" height="'.self::n($size * 0.85).'" rx="2" class="ch-'.$color.'" fill="'.self::COLORS[$color].'"/>'.self::text($x + $size * 1.25, $y, $label, $size, 'soft');
    }

    /** Wraps a drawing for the page. */
    public static function svg(string $inner, float $w, float $h, string $label): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::n($w).' '.self::n($h).'" role="img" aria-label="'.e($label).'" class="ch">'.$inner.'</svg>';
    }

    /** The areas to draw: the biggest ones, and the rest together. */
    public static function areas(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r['total'] || $r['repeaters'] || $r['dropouts']));
        if (count($rows) <= self::MOST) {
            return $rows;
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);
        $rest = array_slice($rows, self::MOST - 1);
        $sum = ['name' => 'All others ('.count($rest).')'];
        foreach (['male', 'female', 'total', 'repeaters', 'dropouts'] as $k) {
            $sum[$k] = array_sum(array_column($rest, $k));
        }

        return [...array_slice($rows, 0, self::MOST - 1), $sum];
    }

    // ---- The charts -------------------------------------------------------------------------------------------

    /** Share of all learners in each area. */
    public static function share(array $rows, float $w, float $h, float $size = 13): string
    {
        $rows = self::areas($rows);
        $total = array_sum(array_column($rows, 'total'));
        if (! $total) {
            return self::text($w / 2, $h / 2, 'No learners to show yet', $size, 'soft', 'middle');
        }
        $slot = $w / count($rows);
        $bar = min($slot * 0.62, $w * 0.11);
        [$foot, $label] = self::names(array_column($rows, 'name'), $slot, $size, $h * 0.42);
        $base = $h - $foot - $size * 1.5;
        $most = max(array_column($rows, 'total'));
        $out = '';
        foreach ($rows as $i => $r) {
            $x = $slot * ($i + 0.5);
            $tall = $r['total'] / $most * ($base - $size * 2.2);
            $share = self::percent($r['total'], $total);
            $out .= $r['total'] ? self::column($x - $bar / 2, $base, $bar, max(1.5, $tall), 'area', "$share|{$r['name']}|".number_format($r['total']).' learners: '.number_format($r['male']).' male, '.number_format($r['female']).' female') : '';
            $out .= self::text($x, $base - $tall - $size * 0.6, $share, $size * 1.15, 'ink', 'middle', true);
            $out .= $label($x, $base, $r['name']);
            $out .= self::text($x, $h - $size * 0.3, number_format($r['total']), $size, 'soft', 'middle');
        }

        return $out.'<line x1="0" y1="'.self::n($base).'" x2="'.self::n($w).'" y2="'.self::n($base).'" class="ch-axis" stroke="'.self::COLORS['line'].'" stroke-width="1"/>';
    }

    /** Male and female, as a ring with the total in the middle. */
    public static function gender(int $male, int $female, float $w, float $h, float $size = 13, string $who = 'learners'): string
    {
        $total = $male + $female;
        if (! $total) {
            return self::text($w / 2, $h / 2, 'No learners to show yet', $size, 'soft', 'middle');
        }
        $cx = $w / 2;
        $r = min($w * 0.36, ($h - $size * 4.6) / 2);
        $cy = $r + $size * 0.4;
        $in = $r * 0.6;
        $n = fn ($v) => self::n($v);
        $at = fn ($part, $rad) => [$cx + $rad * sin(2 * M_PI * $part), $cy - $rad * cos(2 * M_PI * $part)];
        $out = '';
        $from = 0;
        foreach ([['female', $female, 'Female'], ['male', $male, 'Male']] as [$color, $count, $label]) {
            $part = $count / $total;
            $tip = self::percent($count, $total)."|$label|".number_format($count)." $who";
            if ($part >= 0.9999) {
                $out .= '<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($r).'"'.self::mark($color, $tip).'<circle cx="'.$n($cx).'" cy="'.$n($cy).'" r="'.$n($in).'" class="ch-hole" fill="'.self::COLORS['panel'].'"/>';
            } elseif ($part > 0) {
                // A small gap of background separates the two parts.
                $gap = min($part / 4, 0.0035);
                [$a, $b] = [$from + $gap, $from + $part - $gap];
                [[$x1, $y1], [$x2, $y2], [$x3, $y3], [$x4, $y4]] = [$at($a, $r), $at($b, $r), $at($b, $in), $at($a, $in)];
                $big = $b - $a > 0.5 ? 1 : 0;
                $out .= '<path d="M'.$n($x1).' '.$n($y1).'A'.$n($r).' '.$n($r).' 0 '.$big.' 1 '.$n($x2).' '.$n($y2).'L'.$n($x3).' '.$n($y3).'A'.$n($in).' '.$n($in).' 0 '.$big.' 0 '.$n($x4).' '.$n($y4).'Z"'.self::mark($color, $tip);
            }
            $from += $part;
        }
        $out .= self::text($cx, $cy + $size * 0.5, number_format($total), min($size * 2.1, $in * 1.6 / max(0.1, self::width(number_format($total), 1))), 'ink', 'middle', true).self::text($cx, $cy + $size * 1.9, $who, $size, 'soft', 'middle');
        $y = $h - $size * 1.5;
        foreach ([['male', $male, 'Male', $w * 0.25], ['female', $female, 'Female', $w * 0.75]] as [$color, $count, $label, $x]) {
            $value = self::percent($count, $total);
            $wide = self::width($value, $size * 1.7);
            $out .= '<rect x="'.$n($x - $wide / 2 - $size * 1.5).'" y="'.$n($y - $size * 1.1).'" width="'.$n($size).'" height="'.$n($size).'" rx="2" class="ch-'.$color.'" fill="'.self::COLORS[$color].'"/>'
                .self::text($x + $size * 0.2, $y, $value, $size * 1.7, 'ink', 'middle', true).self::text($x, $y + $size * 1.35, "$label: ".number_format($count), $size, 'soft', 'middle');
        }

        return $out;
    }

    /** A clean scale from zero: steps of 1, 2 or 5 times a power of ten. Returns the step and the top. */
    private static function scale(float $most): array
    {
        $step = 10 ** floor(log10(max(1, $most / 4)));
        foreach ([1, 2, 5, 10] as $k) {
            if ($step * $k * 4 >= $most) {
                $step = $step * $k;
                break;
            }
        }
        $step = max(1, $step);

        return [$step, (int) ceil($most / $step) * $step];
    }

    /** Male and female learners of each age, side by side, youngest first (owner, 19 December 2026). $ages: age => [male, female]. */
    public static function ages(array $ages, int $unknown, float $w, float $h, float $size = 13): string
    {
        if (! $ages) {
            return self::text($w / 2, $h / 2, 'No dates of birth to show yet', $size, 'soft', 'middle');
        }
        ksort($ages);
        // Ages without learners stay as a gap, unless someone much older would push all the others together.
        $all = array_key_last($ages) - array_key_first($ages) <= 20 ? range(array_key_first($ages), array_key_last($ages)) : array_keys($ages);
        $most = max(1, ...array_map(fn ($a) => max($a), $ages));
        [$step, $top] = self::scale($most);
        $left = self::width(self::short($top), $size * 0.85) + $size;
        $base = $h - $size * ($unknown ? 4.9 : 3.4);
        $high = $size * 3.4;
        $y = fn ($v) => $base - $v / $top * ($base - $high);
        $slot = ($w - $left) / count($all);
        $bar = min($slot * 0.4, $w * 0.06);
        $tag = $most >= 10000 ? self::short(...) : number_format(...);
        $font = min($size, $bar * 1.05 / self::width($tag($most), 1));
        $out = self::swatch($w - $size * 14, $size, 'male', 'Male', $size).self::swatch($w - $size * 6, $size, 'female', 'Female', $size);
        for ($v = 0; $v <= $top; $v += $step) {
            $out .= self::axis($y($v), $w, $left, $v ? 'grid' : 'line').self::text($left - $size * 0.5, $y($v) + $size * 0.3, self::short($v), $size * 0.85, 'soft', 'end');
        }
        foreach ($all as $i => $age) {
            $x = $left + $slot * ($i + 0.5);
            $out .= self::text($x, $base + $size * 1.4, (string) $age, min($size, $slot * 0.7), 'ink', 'middle', true);
            foreach ([[0, $x - $bar - 1, 'male'], [1, $x + 1, 'female']] as [$k, $from, $color]) {
                $count = $ages[$age][$k] ?? 0;
                if ($count) {
                    // Numbers too small to read are left out; the scale at the side gives them.
                    $out .= self::column($from, $base, $bar, max(1.5, $base - $y($count)), $color, number_format($count)."|$age years|$color learners")
                        .($font >= $size * 0.6 ? self::text($from + $bar / 2, $y($count) - $size * 0.4, $tag($count), $font, 'ink', 'middle', true) : '');
                }
            }
        }

        return $out.self::text($left + ($w - $left) / 2, $base + $size * 2.8, 'Age in years', $size * 0.9, 'soft', 'middle')
            .($unknown ? self::text($left + ($w - $left) / 2, $h - $size * 0.3, number_format($unknown).' without a date of birth '.($unknown === 1 ? 'is' : 'are').' not shown', $size * 0.9, 'soft', 'middle') : '');
    }

    /** Repeaters and dropouts in each area, side by side. */
    public static function losses(array $rows, float $w, float $h, float $size = 13): string
    {
        $rows = self::areas($rows);
        $most = max(0, ...array_map(fn ($r) => max($r['repeaters'], $r['dropouts']), $rows ?: [['repeaters' => 0, 'dropouts' => 0]]));
        if (! $most) {
            return self::text($w / 2, $h / 2, 'No repeaters or dropouts recorded', $size, 'soft', 'middle');
        }
        $slot = $w / count($rows);
        $bar = min($slot * 0.36, $w * 0.05);
        // Two numbers side by side must not touch.
        $font = min($size, ...array_map(fn ($r) => ($bar * 0.94) / max(0.1, self::width(number_format(max($r['repeaters'], $r['dropouts'])), 1)), $rows));
        [$foot, $label] = self::names(array_column($rows, 'name'), $slot, $size, $h * 0.42);
        $base = $h - $foot - $size * 0.3;
        $tallest = $base - $size * 4;
        $out = self::swatch($w - $size * 17, $size, 'repeat', 'Repeaters', $size).self::swatch($w - $size * 7, $size, 'drop', 'Dropouts', $size);
        foreach ($rows as $i => $r) {
            $x = $slot * ($i + 0.5);
            foreach ([[$r['repeaters'], $x - $bar - 1, 'repeat', 'repeaters'], [$r['dropouts'], $x + 1, 'drop', 'dropouts']] as [$count, $left, $color, $word]) {
                $tall = $count / $most * $tallest;
                $out .= ($count ? self::column($left, $base, $bar, max(1.5, $tall), $color, number_format($count)."|{$r['name']}|$word") : '').self::text($left + $bar / 2, $base - $tall - $size * 0.45, number_format($count), $font, $count ? 'ink' : 'soft', 'middle', (bool) $count);
            }
            $out .= $label($x, $base, $r['name']);
        }

        return $out.'<line x1="0" y1="'.self::n($base).'" x2="'.self::n($w).'" y2="'.self::n($base).'" class="ch-axis" stroke="'.self::COLORS['line'].'" stroke-width="1"/>';
    }

    /** Learners in each session: $rows is name => total, oldest first. */
    public static function totals(array $rows, float $w, float $h, float $size = 13): string
    {
        $rows = array_slice($rows, -self::MOST);
        $most = max(1, ...array_column($rows, 'total'));
        $slot = $w / count($rows);
        $bar = min($slot * 0.56, $w * 0.13);
        $base = $h - $size * 2.4;
        $font = min($size * 1.1, ($slot * 0.96) / max(0.1, self::width(number_format($most), 1)));
        $say = $font < $size * 0.8 ? self::short(...) : number_format(...);
        $font = min($size, ($slot * 0.96) / max(0.1, self::width($say($most), 1)));
        [$call, $name] = self::sessions($slot, $size);
        $out = '';
        foreach ($rows as $i => $r) {
            $x = $slot * ($i + 0.5);
            $tall = $r['total'] / $most * ($base - $size * 2);
            $out .= ($r['total'] ? self::column($x - $bar / 2, $base, $bar, max(1.5, $tall), 'area', number_format($r['total'])."|{$r['name']}|learners") : '')
                .self::text($x, $base - $tall - $size * 0.55, $say($r['total']), $font, 'ink', 'middle', true).self::text($x, $base + $size * 1.6, $call($r['name']), $name, 'ink', 'middle');
        }

        return $out.self::axis($base, $w);
    }

    private static function axis(float $y, float $w, float $from = 0, string $color = 'line'): string
    {
        return '<line x1="'.self::n($from).'" y1="'.self::n($y).'" x2="'.self::n($w).'" y2="'.self::n($y).'" class="'.($color === 'line' ? 'ch-axis' : 'ch-grid-line').'" stroke="'.self::COLORS[$color].'" stroke-width="1"/>';
    }

    /** Male and female learners over the sessions. */
    public static function lines(array $rows, float $w, float $h, float $size = 13): string
    {
        $rows = array_slice($rows, -self::MOST);
        $most = max(1, ...array_column($rows, 'male'), ...array_column($rows, 'female'));
        [$step, $top] = self::scale($most);
        $left = self::width(number_format($top), $size * 0.85) + $size;
        $base = $h - $size * 2.4;
        $high = $size * 4;
        $y = fn ($v) => $base - $v / $top * ($base - $high);
        $slot = ($w - $left) / count($rows);
        $x = fn ($i) => $left + $slot * ($i + 0.5);
        $out = self::swatch($w - $size * 14, $size, 'male', 'Male', $size).self::swatch($w - $size * 6, $size, 'female', 'Female', $size);
        for ($v = 0; $v <= $top; $v += $step) {
            $out .= self::axis($y($v), $w, $left, $v ? 'grid' : 'line').self::text($left - $size * 0.5, $y($v) + $size * 0.3, number_format($v), $size * 0.85, 'soft', 'end');
        }
        [$call, $name] = self::sessions($slot, $size);
        foreach ($rows as $i => $r) {
            $out .= self::text($x($i), $base + $size * 1.6, $call($r['name']), $name, 'ink', 'middle');
        }
        foreach (['male' => 'male learners', 'female' => 'female learners'] as $k => $word) {
            $path = '';
            foreach ($rows as $i => $r) {
                $path .= ($i ? 'L' : 'M').self::n($x($i)).' '.self::n($y($r[$k]));
            }
            $out .= '<path d="'.$path.'" class="ch-stroke-'.$k.'" fill="none" stroke="'.self::COLORS[$k].'" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
            foreach ($rows as $i => $r) {
                $out .= '<circle cx="'.self::n($x($i)).'" cy="'.self::n($y($r[$k])).'" r="5.5"'.self::mark($k, number_format($r[$k])."|{$r['name']}|$word");
            }
        }
        // Only the newest figures are written; the higher one above its point, the other below.
        $last = end($rows);
        $end = count($rows) - 1;
        $up = $last['male'] >= $last['female'] ? 'male' : 'female';
        foreach (['male', 'female'] as $k) {
            $half = self::width(number_format($last[$k]), $size) / 2;
            $out .= self::text(min($x($end), $w - $half - 2), $y($last[$k]) + ($k === $up ? -$size : $size * 1.7), number_format($last[$k]), $size, 'ink', 'middle', true);
        }

        return $out;
    }

    /** Two values side by side in each area: two sessions, or (with $unit %) teachers and learners. $first is the colour of the first. */
    public static function pairs(array $rows, string $was, string $is, float $w, float $h, float $size = 13, string $first = 'was', string $unit = ''): string
    {
        $say = fn ($v) => number_format($v, $unit === '%' ? 1 : 0).$unit;
        $tag = $say;
        $rows = array_values(array_filter($rows, fn ($r) => $r['was'] || $r['is']));
        if (count($rows) > self::MOST) {
            usort($rows, fn ($a, $b) => $b['is'] <=> $a['is']);
            $rest = array_slice($rows, self::MOST - 1);
            $rows = [...array_slice($rows, 0, self::MOST - 1), ['name' => 'All others ('.count($rest).')', 'was' => array_sum(array_column($rest, 'was')), 'is' => array_sum(array_column($rest, 'is')), 'percent' => '']];
        }
        if (! $rows) {
            return self::text($w / 2, $h / 2, 'No learners to show yet', $size, 'soft', 'middle');
        }
        $most = max(1, ...array_map(fn ($r) => max($r['was'], $r['is']), $rows));
        $slot = $w / count($rows);
        $bar = min($slot * 0.4, $w * 0.06);
        $font = min($size, ...array_map(fn ($r) => $bar * 0.98 / self::width($say(max($r['was'], $r['is'], 1)), 1), $rows));
        if ($font < $size * 0.8) {
            $tag = $unit === '%' ? fn ($v) => number_format($v).'%' : self::short(...);
            $font = min($size * 0.9, ...array_map(fn ($r) => $bar * 1.02 / self::width($tag(max($r['was'], $r['is'], 1)), 1), $rows));
        }
        [$foot, $label] = self::names(array_column($rows, 'name'), $slot, $size, $h * 0.42);
        $base = $h - $foot - $size * 0.3;
        $out = self::swatch($w - $size * 19, $size, $first, $was, $size).self::swatch($w - $size * 8, $size, 'area', $is, $size);
        foreach ($rows as $i => $r) {
            $x = $slot * ($i + 0.5);
            foreach ([['was', $x - $bar - 1, $first, $was], ['is', $x + 1, 'area', $is]] as [$k, $left, $color, $session]) {
                $tall = $r[$k] / $most * ($base - $size * 4);
                $out .= ($r[$k] ? self::column($left, $base, $bar, max(1.5, $tall), $color, $say($r[$k])."|{$r['name']}|".($unit ? "of all ".mb_strtolower($session) : "learners in $session").($k === 'is' && $r['percent'] && $r['percent'] !== '-' ? " ({$r['percent']})" : '')) : '')
                    .self::text($left + $bar / 2, $base - $tall - $size * 0.45, $tag($r[$k]), $font, $k === 'is' ? 'ink' : 'soft', 'middle', $k === 'is');
            }
            $out .= $label($x, $base, $r['name']);
        }

        return $out.self::axis($base, $w);
    }

    /** Learners for each teacher in each area, with the average of all as a dashed line. */
    public static function ratios(array $rows, ?float $average, float $w, float $h, float $size = 13): string
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r['learners'] || $r['teachers']));
        // The places with the most learners for each teacher matter most; no teacher at all comes first.
        if (count($rows) > self::MOST) {
            usort($rows, fn ($a, $b) => ($b['ratio'] ?? PHP_INT_MAX) <=> ($a['ratio'] ?? PHP_INT_MAX));
            $rows = array_slice($rows, 0, self::MOST);
        }
        $most = max(0, (float) $average, ...array_map(fn ($r) => (float) $r['ratio'], $rows));
        if (! $most) {
            return self::text($w / 2, $h / 2, 'No teachers or learners to compare yet', $size, 'soft', 'middle');
        }
        $slot = $w / count($rows);
        $bar = min($slot * 0.56, $w * 0.1);
        [$foot, $label] = self::names(array_column($rows, 'name'), $slot, $size, $h * 0.42);
        $base = $h - $foot - $size * 1.6;
        $tall = fn ($v) => $v / $most * ($base - $size * 2.4);
        $out = '';
        foreach ($rows as $i => $r) {
            $x = $slot * ($i + 0.5);
            $say = $r['ratio'] === null ? 'No teacher' : number_format($r['ratio'], 1);
            $out .= ($r['ratio'] ? self::column($x - $bar / 2, $base, $bar, max(1.5, $tall($r['ratio'])), 'area', "$say|{$r['name']}|learners per teacher: ".number_format($r['learners']).' learners, '.number_format($r['teachers']).' teachers') : '');
            $at = $base - $tall((float) $r['ratio']) - $size * 0.55;
            $line = $base - $tall((float) $average);
            $at = $average && $at > $line - $size * 0.2 && $at - $size < $line ? $line - $size * 0.35 : $at;
            $out .= self::text($x, $at, $say, min($size * 1.1, $slot * 0.96 / max(0.1, self::width($say, 1))), 'ink', 'middle', true);
            $out .= $label($x, $base, $r['name']);
        }
        if ($average && count($rows) > 1) {
            $y = $base - $tall($average);
            $out .= '<line x1="0" y1="'.self::n($y).'" x2="'.self::n($w).'" y2="'.self::n($y).'" class="ch-average" stroke="'.self::COLORS['soft'].'" stroke-width="1.5" stroke-dasharray="6,4"/>'.self::text(0, $h - $size * 0.2, 'Dashed line: average of all, '.number_format($average, 1), $size * 0.92, 'soft');
        }

        return $out.self::axis($base, $w);
    }

    // ---- The poster -------------------------------------------------------------------------------------------

    /** The whole poster as one drawing, 1000 by 1414. $c is the chart data of App\Enrolment; with sessions it is the comparison. */
    public static function poster(array $c): string
    {
        $staffing = isset($c['staffing']);
        $trend = isset($c['rows']);
        $brand = Branding::current();
        $primary = preg_match('/^#[0-9a-f]{6}$/i', $brand['primary']) ? $brand['primary'] : '#2563eb';
        $f = $c['figures'];
        $box = fn ($x, $y, $w, $h) => '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="10" fill="'.self::COLORS['panel'].'"/>';
        $put = fn ($x, $y, $inner) => '<g transform="translate('.self::n($x).','.self::n($y).')">'.$inner.'</g>';
        $fit = function (string $t, float $size, float $width) {
            while ($size > 8 && self::width($t, $size) > $width) {
                $size -= 0.5;
            }

            return $size;
        };
        $board = mb_strtoupper($brand['board_name']);
        $title = $staffing ? 'STAFF AND LEARNERS '.$c['session'] : ($trend ? 'ENROLMENT '.$c['rows'][0]['name'].' TO '.$c['session'] : 'SCHOOL ENROLMENT '.$c['session']);
        $out = '<rect x="0" y="0" width="1000" height="1414" fill="#ffffff"/><rect x="0" y="0" width="1000" height="168" fill="'.$primary.'"/>';
        $png = $brand['logo'] ? \App\Images::get('branding/'.$brand['logo'].'.png') : null;
        $logo = $png ? base64_encode($png) : null;
        $out .= $logo ? '<image x="36" y="34" width="100" height="100" xlink:href="data:image/png;base64,'.$logo.'"/>' : '';
        $room = $logo ? 700 : 900;
        // The place is the largest thing on the poster, because it hangs in that office (owner, 19 December 2026). A long
        // name, such as a school's, leaves its local government to the line below.
        $place = mb_strtoupper($c['place']);
        if (self::width($place, 40 * 1.06) > $room - 60 && ($cut = mb_strrpos($place, ', '))) {
            $title = mb_substr($place, $cut + 2).'  -  '.$title;
            $place = mb_substr($place, 0, $cut);
        }
        $big = $fit($place, 60, ($room - 60) / 1.06);
        $wide = min($room, self::width($place, $big * 1.06) + 64);
        $out .= self::text(500, 34, $board, $fit($board, 21, $room), 'paper', 'middle', true)
            .'<rect x="'.self::n(500 - $wide / 2).'" y="48" width="'.self::n($wide).'" height="74" rx="12" fill="#ffffff"/>'.self::text(500, 85 + $big * 0.36, $place, $big, 'ink', 'middle', true, $primary)
            .self::text(500, 153, $title, $fit($title, 27, $room), 'paper', 'middle', true);
        // Figures that can be read from across a room.
        $tiles = [['Learners', $f['total'], 'ink'], ['Male', $f['male'], 'male'], ['Female', $f['female'], 'female'], ['Orphans', $f['orphans'], 'soft'], ['Repeaters', $f['repeaters'], 'repeat'], ['Dropouts', $f['dropouts'], 'drop']];
        if ($staffing) {
            $s = $c['staffing']['sum'];
            $tiles = [['Schools', $s['schools'], 'ink'], ['Learners', $s['learners'], 'area'], ['All staff', $s['staff'], 'staff'], ['Teachers', $s['teachers'], 'staff'], ['Other staff', $s['others'], 'soft'], ['Learners per teacher', $s['ratio'] ?? 0, 'ink']];
        }
        foreach ($tiles as $i => [$label, $value, $color]) {
            $x = 36 + $i * 156;
            $out .= $box($x, 188, 148, 96).'<rect x="'.$x.'" y="188" width="148" height="5" fill="'.self::COLORS[$color].'"/>'.self::text($x + 74, 243, number_format($value, is_float($value) ? 1 : 0), $fit(number_format($value, is_float($value) ? 1 : 0), 38, 132), 'ink', 'middle', true).self::text($x + 74, $trend ? 261 : 269, $label, $trend ? 14 : $fit($label, 16, 136), 'soft', 'middle')
                .($trend ? self::text($x + 74, 278, $c['deltas'][$i], $fit($c['deltas'][$i], 12.5, 138), 'ink', 'middle', true) : '');
        }
        $head = fn ($x, $y, $t, $w) => self::text($x, $y, $t, $fit($t, 21, $w), 'ink', 'start', true);
        if ($staffing) {
            $d = $c['staffing'];
            $out .= $box(36, 302, 928, 360).$head(58, 336, "Learners per teacher by {$d['by']}", 880).$put(58, 350, self::ratios($d['rows'], $d['sum']['ratio'], 884, 300, 14)).$box(36, 680, 928, 330).$head(58, 714, "Share of teachers and share of learners by {$d['by']}", 880).$put(58, 722, self::pairs($d['rows'], 'Teachers', 'Learners', 884, 276, 14, 'staff', '%'))
                .$box(36, 1028, 456, 330).$head(58, 1062, 'Learners by gender', 400).$put(58, 1072, self::gender($d['boys'], $d['girls'], 412, 272, 15)).$box(508, 1028, 456, 330).$head(530, 1062, 'Staff by gender', 400).$put(530, 1072, self::gender($d['sum']['male'], $d['sum']['female'], 412, 272, 15, 'staff'));
        } elseif ($trend) {
            [$was, $is] = array_slice(array_column($c['rows'], 'name'), -2);
            $out .= $box(36, 302, 456, 360).$head(58, 336, 'Learners in each session', 410).$put(58, 350, self::totals($c['rows'], 412, 298, 14)).$box(508, 302, 456, 360).$head(530, 336, 'Male and female', 410).$put(530, 350, self::lines($c['rows'], 412, 298, 14))
                .$box(36, 680, 928, 350).$head(58, 714, "$was and $is by {$c['by']}", 880).$put(58, 724, self::pairs($c['areas'], $was, $is, 884, 292, 14)).$box(36, 1048, 928, 310).$head(58, 1082, 'Repeaters and dropouts in each session', 880).$put(58, 1092, self::losses(array_slice($c['rows'], -self::MOST), 884, 256, 14));
        } else {
            $out .= $box(36, 302, 928, 372).$head(58, 336, 'Share of learners by '.$c['by'], 880).$put(58, 348, self::share($c['areas'], 884, 314, 14));
            $out .= $box(36, 690, 300, 336).$head(58, 724, 'Gender', 250).$put(52, 738, self::gender($f['male'], $f['female'], 268, 276, 15));
            $out .= $box(352, 690, 612, 336).$head(374, 724, 'Age and gender', 560).$put(374, 732, self::ages($c['ages'], $f['noage'], 572, 284, 14));
            $out .= $box(36, 1042, 928, 316).$head(58, 1076, 'Repeaters and dropouts by '.$c['by'], 880).$put(58, 1084, self::losses($c['areas'], 884, 264, 14));
        }
        $out .= self::text(36, 1388, $c['source'], 12.5, 'soft').self::text(964, 1388, $c['printed'], 12.5, 'soft', 'end');

        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="1000" height="1414" viewBox="0 0 1000 1414">'.$out.self::text(976, 1406, \App\Branding::PRINTED, 11, 'soft', 'end').($c['sample'] ? self::text(500, 1406, 'SAMPLE DATA. Not real enrolment figures.', 12.5, 'ink', 'middle', true) : '').'</svg>';
    }

    /** The poster as a PDF of a paper size. */
    public static function pdf(array $c, string $size): string
    {
        [, $w, $h] = self::SIZES[$size];
        [$w, $h] = [$w * 72 / 25.4, $h * 72 / 25.4];
        $pdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->setPaper([0, 0, $w, $h]);
        // Half a point less than the page, so nothing moves to a second one.
        $pdf->loadHtml('<html><head><title>'.e($c['place'].', '.$c['session']).'</title><style>@page{margin:0}body{margin:0}img{display:block;width:'.self::n($w).'pt;height:'.self::n($h - 1).'pt}</style></head><body><img src="data:image/svg+xml;base64,'.base64_encode(self::poster($c)).'"></body></html>');
        $pdf->render();
        \App\Branding::stamp($pdf);

        return $pdf->output();
    }
}
