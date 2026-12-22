<?php

namespace App\Seeding;

/** Plain diagrams for sample questions, drawn here from a few words, so no picture comes from anywhere else. */
class Diagram
{
    private \GdImage $im;

    private int $ink;

    private int $fill;

    private function __construct(private int $w, private int $h)
    {
        $this->im = imagecreatetruecolor($w, $h);
        imagefill($this->im, 0, 0, imagecolorallocate($this->im, 255, 255, 255));
        $this->ink = imagecolorallocate($this->im, 30, 58, 95);
        $this->fill = imagecolorallocate($this->im, 150, 190, 240);
        imagesetthickness($this->im, 3);
    }

    /** A PNG file for a description such as "bar 5 2" or "clock 7 30". Returns its path. */
    public static function draw(string $what): string
    {
        [$kind, $rest] = explode(' ', $what, 2) + [1 => ''];
        $a = explode(' ', $rest);
        $size = ['bar' => [480, 120], 'grid' => [420, 320], 'line' => [560, 130], 'dots' => [420, 300], 'chart' => [480, 320], 'clock' => [300, 300], 'angle' => [420, 280], 'rect' => [440, 280], 'ball' => [420, 300], 'sign' => [460, 220], 'shape' => [300, 280], 'thing' => [320, 300]][$kind] ?? throw new \InvalidArgumentException("Unknown diagram: $what");
        $kind === 'dots' && $size[1] = 80 * (int) $a[0] + 10; // rows stay close together, so they are easy to count
        $d = new self(...$size);
        $kind === 'sign' || $kind === 'chart' ? $d->$kind($rest) : $d->$kind(...$a);
        $path = tempnam(sys_get_temp_dir(), 'dia').'.png';
        imagepng($d->im, $path);

        return $path;
    }

    private function text(string $t, int $x, int $y, int $size = 16, bool $middle = true): void
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $box = imagettfbbox($size, 0, $font, $t);
        imagettftext($this->im, $size, 0, $middle ? (int) ($x - ($box[2] - $box[0]) / 2) : $x, $y, $this->ink, $font, $t);
    }

    private function box(int $x1, int $y1, int $x2, int $y2, bool $full = false): void
    {
        $full && imagefilledrectangle($this->im, $x1, $y1, $x2, $y2, $this->fill);
        imagerectangle($this->im, $x1, $y1, $x2, $y2, $this->ink);
    }

    private function bar(string $parts, string $shaded): void
    {
        $w = intdiv(440, (int) $parts);
        for ($i = 0; $i < $parts; $i++) {
            $this->box(20 + $i * $w, 25, 20 + ($i + 1) * $w, 95, $i < $shaded);
        }
    }

    private function grid(string $rows, string $columns, string $shaded): void
    {
        $s = (int) min(380 / $columns, 280 / $rows);
        for ($i = 0; $i < $rows * $columns; $i++) {
            [$r, $c] = [intdiv($i, (int) $columns), $i % $columns];
            $this->box(20 + $c * $s, 20 + $r * $s, 20 + ($c + 1) * $s, 20 + ($r + 1) * $s, $i < $shaded);
        }
    }

    private function line(string $from, string $to, string $step, string $mark): void
    {
        $n = ($to - $from) / $step;
        imageline($this->im, 30, 80, 530, 80, $this->ink);
        for ($i = 0; $i <= $n; $i++) {
            $x = (int) (40 + $i * 480 / $n);
            imageline($this->im, $x, 72, $x, 88, $this->ink);
            ($i === 0 || $i === (int) $n || $i * 2 === (int) $n) && $this->text((string) ($from + $i * $step), $x, 116, 13);
        }
        $x = (int) (40 + ($mark - $from) / $step * 480 / $n);
        imageline($this->im, $x, 18, $x, 62, $this->ink);
        imagefilledpolygon($this->im, [$x - 8, 52, $x + 8, 52, $x, 68], $this->ink);
    }

    private function dots(string $rows, string $columns): void
    {
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $columns; $c++) {
                imagefilledellipse($this->im, (int) (45 + $c * 330 / max(1, $columns - 1)), 45 + $r * 80, 30, 30, $this->ink);
            }
        }
    }

    private function chart(string $data): void
    {
        $bars = array_map(fn ($b) => explode(':', $b), explode(',', $data));
        $most = max(array_column($bars, 1));
        imageline($this->im, 40, 20, 40, 270, $this->ink);
        imageline($this->im, 40, 270, 460, 270, $this->ink);
        $w = intdiv(400, count($bars));
        foreach ($bars as $i => [$name, $n]) {
            $x = 60 + $i * $w;
            $top = (int) (270 - 200 * $n / $most);
            $this->box($x, $top, $x + $w - 40, 270, true);
            $this->text($n, (int) ($x + ($w - 40) / 2), $top - 8, 14);
            $this->text($name, (int) ($x + ($w - 40) / 2), 298, 14);
        }
    }

    private function clock(string $hour, string $minute): void
    {
        imagefilledellipse($this->im, 150, 150, 270, 270, $this->ink);
        imagefilledellipse($this->im, 150, 150, 260, 260, imagecolorallocate($this->im, 255, 255, 255));
        $at = fn ($turn, $r) => [(int) round(150 + $r * sin(2 * M_PI * $turn)), (int) round(150 - $r * cos(2 * M_PI * $turn))];
        for ($i = 1; $i <= 12; $i++) {
            [$x, $y] = $at($i / 12, 106);
            $this->text((string) $i, $x, $y + 8, 15);
        }
        foreach ([[$minute / 60, 84, 5], [($hour % 12 + $minute / 60) / 12, 55, 9]] as [$turn, $r, $thick]) {
            [$x, $y] = $at($turn, $r);
            imagesetthickness($this->im, $thick);
            imageline($this->im, 150, 150, $x, $y, $this->ink);
        }
        imagefilledellipse($this->im, 150, 150, 16, 16, $this->ink);
    }

    private function angle(string $degrees): void
    {
        $turn = deg2rad((float) $degrees);
        imageline($this->im, 200, 230, 390, 230, $this->ink);
        imageline($this->im, 200, 230, (int) (200 + 190 * cos($turn)), (int) (230 - 190 * sin($turn)), $this->ink);
        imagearc($this->im, 200, 230, 90, 90, 360 - (int) $degrees, 360, $this->ink);
    }

    private function rect(string $long, string $wide, string $unit): void
    {
        $this->box(40, 30, 340, 30 + (int) (300 * $wide / $long), true);
        $this->text("$long $unit", 190, 30 + (int) (300 * $wide / $long) + 32);
        $this->text("$wide $unit", 352, 36 + (int) (150 * $wide / $long), 16, false);
    }

    private function ball(string $where): void
    {
        $this->box(90, 130, 330, 146, true);
        $this->box(105, 146, 117, 260, true);
        $this->box(303, 146, 315, 260, true);
        imageline($this->im, 30, 261, 390, 261, $this->ink);
        imagefilledellipse($this->im, 210, $where === 'on' ? 98 : 228, 62, 62, $this->ink);
    }

    private function shape(string $name): void
    {
        if ($name === 'circle') {
            imagefilledellipse($this->im, 150, 140, 226, 226, $this->ink);
            imagefilledellipse($this->im, 150, 140, 216, 216, $this->fill);
        } elseif ($name === 'triangle') {
            $this->poly([150, 25, 270, 245, 30, 245]);
        } else {
            $this->box(40, 30, 260, 250, true);
        }
    }

    private function poly(array $points): void
    {
        imagefilledpolygon($this->im, $points, $this->fill);
        imagepolygon($this->im, $points, $this->ink);
    }

    /** Simple things for the youngest classes. */
    private function thing(string $name): void
    {
        switch ($name) {
            case 'house':
                $this->box(70, 130, 250, 270, true);
                $this->poly([50, 130, 160, 35, 270, 130]);
                $this->box(138, 190, 182, 270);
                break;
            case 'tree':
                $this->box(146, 170, 174, 280, true);
                foreach ([[160, 75], [110, 125], [210, 125], [160, 135]] as [$x, $y]) {
                    imagefilledellipse($this->im, $x, $y, 110, 100, $this->ink);
                }
                break;
            case 'sun':
                for ($i = 0; $i < 12; $i++) {
                    [$c, $s] = [cos($i * M_PI / 6), sin($i * M_PI / 6)];
                    imageline($this->im, (int) (160 + 80 * $c), (int) (150 + 80 * $s), (int) (160 + 125 * $c), (int) (150 + 125 * $s), $this->ink);
                }
                imagefilledellipse($this->im, 160, 150, 136, 136, $this->ink);
                imagefilledellipse($this->im, 160, 150, 126, 126, $this->fill);
                break;
            case 'fish':
                $this->poly([215, 150, 295, 85, 295, 215]);
                imagefilledellipse($this->im, 135, 150, 206, 126, $this->ink);
                imagefilledellipse($this->im, 135, 150, 198, 118, $this->fill);
                imagefilledellipse($this->im, 75, 135, 16, 16, $this->ink);
                break;
            case 'cup':
                imagefilledellipse($this->im, 228, 145, 90, 100, $this->ink);
                imagefilledellipse($this->im, 228, 145, 66, 76, imagecolorallocate($this->im, 255, 255, 255));
                $this->poly([75, 70, 225, 70, 205, 240, 95, 240]);
                break;
            default:
                imagefilledellipse($this->im, 160, 150, 206, 206, $this->ink);
                imagefilledellipse($this->im, 160, 150, 196, 196, $this->fill);
                imagearc($this->im, 30, 150, 160, 200, 318, 42, $this->ink);
                imagearc($this->im, 290, 150, 160, 200, 138, 222, $this->ink);
        }
    }

    private function sign(string $words): void
    {
        $this->box(15, 15, 445, 205, true);
        $this->box(25, 25, 435, 195);
        $lines = explode("\n", wordwrap($words, 11));
        foreach ($lines as $i => $l) {
            $this->text($l, 230, 122 + (int) (($i - (count($lines) - 1) / 2) * 46), 25);
        }
    }
}
