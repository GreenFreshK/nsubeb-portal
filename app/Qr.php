<?php

namespace App;

/**
 * Minimal ISO/IEC 18004 QR encoder: byte mode, error correction level M, versions 1-10.
 * Written in-house so the verification feature needs no new package or network call.
 */
class Qr
{
    // [EC codewords per block, [[block count, data codewords per block], ...]] for level M.
    const BLOCKS = [1 => [10, [[1, 16]]], [16, [[1, 28]]], [26, [[1, 44]]], [18, [[2, 32]]], [24, [[2, 43]]],
        [16, [[4, 27]]], [18, [[4, 31]]], [22, [[2, 38], [2, 39]]], [22, [[3, 36], [2, 37]]], [26, [[4, 43], [1, 44]]]];

    const ALIGN = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

    private array $m = [];

    private array $f = [];

    private int $size;

    public static function matrix(string $text): array
    {
        return (new self)->encode($text);
    }

    public static function capacity(int $v): int
    {
        [, $groups] = self::BLOCKS[$v];
        $data = array_sum(array_map(fn ($g) => $g[0] * $g[1], $groups));

        return intdiv($data * 8 - 4 - ($v < 10 ? 8 : 16), 8);
    }

    public static function gfMul(int $a, int $b): int
    {
        $r = 0;
        for ($i = 7; $i >= 0; $i--) {
            $r = ($r << 1) ^ (($r >> 7) * 0x11D);
            $r ^= (($b >> $i) & 1) * $a;
        }

        return $r & 0xFF;
    }

    public static function ecc(array $data, int $degree): array
    {
        $div = array_fill(0, $degree, 0);
        $div[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $div[$j] = self::gfMul($div[$j], $root);
                if ($j + 1 < $degree) {
                    $div[$j] ^= $div[$j + 1];
                }
            }
            $root = self::gfMul($root, 2);
        }
        $res = array_fill(0, $degree, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($res);
            $res[] = 0;
            foreach ($div as $j => $c) {
                $res[$j] ^= self::gfMul($c, $factor);
            }
        }

        return $res;
    }

    public static function formatBits(int $mask): int
    {
        $data = (0 << 3) | $mask; // level M has format bits 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }

        return (($data << 10) | $rem) ^ 0x5412;
    }

    public static function versionBits(int $v): int
    {
        $rem = $v;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }

        return ($v << 12) | $rem;
    }

    public static function codewords(string $text, int $v): array
    {
        $bits = '0100'.str_pad(decbin(strlen($text)), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        [$ecLen, $groups] = self::BLOCKS[$v];
        $capacity = array_sum(array_map(fn ($g) => $g[0] * $g[1], $groups)) * 8;
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $data = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($data) * 8 < $capacity; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }
        $blocks = [];
        $k = 0;
        foreach ($groups as [$count, $len]) {
            for ($i = 0; $i < $count; $i++) {
                $chunk = array_slice($data, $k, $len);
                $k += $len;
                $blocks[] = [$chunk, self::ecc($chunk, $ecLen)];
            }
        }
        $out = [];
        $max = max(array_map(fn ($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $max; $i++) {
            foreach ($blocks as $b) {
                if ($i < count($b[0])) {
                    $out[] = $b[0][$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as $b) {
                $out[] = $b[1][$i];
            }
        }

        return $out;
    }

    public static function maskBit(int $mask, int $x, int $y): bool
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0, 1 => $y % 2 === 0, 2 => $x % 3 === 0, 3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, 5 => $x * $y % 2 + $x * $y % 3 === 0,
            6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0, default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
        };
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->m[$y][$x] = $dark;
        $this->f[$y][$x] = true;
    }

    public function encode(string $text): array
    {
        $v = 1;
        while ($v <= 10 && self::capacity($v) < strlen($text)) {
            $v++;
        }
        if ($v > 10) {
            throw new \InvalidArgumentException('Text too long for QR version 10.');
        }
        $this->patterns($v);
        $data = self::codewords($text, $v);
        $i = 0;
        foreach (self::cells($this->f) as [$x, $y]) {
            $this->m[$y][$x] = $i < count($data) * 8 && (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
            $i++;
        }
        $base = $this->m;
        $best = null;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->m = $base;
            $this->apply($mask);
            $this->format($mask);
            $score = $this->penalty();
            if ($best === null || $score < $best[0]) {
                $best = [$score, $this->m];
            }
        }

        return $best[1];
    }

    /** Function-module map for a version; used by the encoder and by the independent decoding test. */
    public static function functionMap(int $v): array
    {
        $q = new self;
        $q->patterns($v);

        return $q->f;
    }

    private function patterns(int $v): void
    {
        $this->size = $s = $v * 4 + 17;
        $this->m = array_fill(0, $s, array_fill(0, $s, false));
        $this->f = array_fill(0, $s, array_fill(0, $s, false));
        for ($i = 0; $i < $s; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$s - 4, 3], [3, $s - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $d = max(abs($dx), abs($dy));
                    if ($cx + $dx >= 0 && $cx + $dx < $s && $cy + $dy >= 0 && $cy + $dy < $s) {
                        $this->set($cx + $dx, $cy + $dy, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = self::ALIGN[$v];
        $n = count($pos);
        foreach ($pos as $i => $ax) {
            foreach ($pos as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->format(0);
        if ($v >= 7) {
            $bits = self::versionBits($v);
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $s - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    public static function cells(array $function): array
    {
        $size = count($function);
        $cells = [];
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            $upward = (($right + 1) & 2) === 0;
            for ($vert = 0; $vert < $size; $vert++) {
                $y = $upward ? $size - 1 - $vert : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    if (! $function[$y][$x]) {
                        $cells[] = [$x, $y];
                    }
                }
            }
        }

        return $cells;
    }

    private function apply(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if (! $this->f[$y][$x] && self::maskBit($mask, $x, $y)) {
                    $this->m[$y][$x] = ! $this->m[$y][$x];
                }
            }
        }
    }

    private function format(int $mask): void
    {
        $bits = self::formatBits($mask);
        $s = $this->size;
        $b = fn ($i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $b($i));
        }
        $this->set(8, 7, $b(6));
        $this->set(8, 8, $b(7));
        $this->set(7, 8, $b(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $b($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($s - 1 - $i, 8, $b($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $s - 15 + $i, $b($i));
        }
        $this->set(8, $s - 8, true);
    }

    private function penalty(): int
    {
        $s = $this->size;
        $score = 0;
        $dark = 0;
        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $s; $a++) {
                $run = 1;
                $line = '';
                for ($b = 0; $b < $s; $b++) {
                    $cell = $pass ? $this->m[$b][$a] : $this->m[$a][$b];
                    $line .= $cell ? '1' : '0';
                    if ($b > 0 && $cell === ($pass ? $this->m[$b - 1][$a] : $this->m[$a][$b - 1])) {
                        $run++;
                        if ($run === 5) {
                            $score += 3;
                        } elseif ($run > 5) {
                            $score++;
                        }
                    } else {
                        $run = 1;
                    }
                }
                $score += 40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101'));
            }
        }
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $dark += $this->m[$y][$x] ? 1 : 0;
                if ($x < $s - 1 && $y < $s - 1) {
                    $c = $this->m[$y][$x];
                    if ($c === $this->m[$y][$x + 1] && $c === $this->m[$y + 1][$x] && $c === $this->m[$y + 1][$x + 1]) {
                        $score += 3;
                    }
                }
            }
        }

        return $score + 10 * intdiv(abs($dark * 20 - $s * $s * 10), $s * $s);
    }

    public static function svg(string $text, int $scale = 4): string
    {
        $m = self::matrix($text);
        $n = count($m) + 8;
        $path = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.($x + 4).' '.($y + 4).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n.' '.$n.'" width="'.($n * $scale).'" height="'.($n * $scale).'" shape-rendering="crispEdges" role="img" aria-label="Verification QR code"><rect width="'.$n.'" height="'.$n.'" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    public static function png(string $text, int $scale = 6): string
    {
        $m = self::matrix($text);
        $n = (count($m) + 8) * $scale;
        $img = imagecreate($n, $n);
        imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        foreach ($m as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    imagefilledrectangle($img, ($x + 4) * $scale, ($y + 4) * $scale, ($x + 5) * $scale - 1, ($y + 5) * $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return ob_get_clean();
    }
}
