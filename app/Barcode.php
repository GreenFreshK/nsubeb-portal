<?php

namespace App;

/** Code 128 (ISO/IEC 15417), code set B, for the barcode on certificates. In-house like App\Qr: no package, no network. */
class Barcode
{
    // Widths of bar, space, bar, space, bar, space for the values 0 to 105 (103 to 105 are the start codes).
    const WIDTHS = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221',
        '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321',
        '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', '231131', '213113', '213311', '213131',
        '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114',
        '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232'];

    const STOP = '2331112';

    /** The bars of a text as [x, width], in modules, and the total width. */
    public static function bars(string $text): array
    {
        if (! preg_match('/^[\x20-\x7e]{1,60}$/D', $text)) {
            throw new \InvalidArgumentException('A barcode holds plain letters, numbers and signs only.');
        }
        $values = [104];
        $sum = 104;
        foreach (str_split($text) as $i => $c) {
            $values[] = $v = ord($c) - 32;
            $sum += ($i + 1) * $v;
        }
        $values[] = $sum % 103;
        $x = 0;
        $bars = [];
        foreach (str_split(implode('', array_map(fn ($v) => self::WIDTHS[$v], $values)).self::STOP) as $i => $w) {
            if ($i % 2 === 0) {
                $bars[] = [$x, (int) $w];
            }
            $x += (int) $w;
        }

        return [$bars, $x];
    }

    /** SVG path of the bars in a box. Leave ten modules of white on both sides. */
    public static function path(string $text, float $x, float $y, float $width, float $height): string
    {
        [$bars, $total] = self::bars($text);
        $m = $width / $total;

        return implode('', array_map(fn ($b) => 'M'.round($x + $b[0] * $m, 3).' '.$y.'h'.round($b[1] * $m, 3).'v'.$height.'h-'.round($b[1] * $m, 3).'z', $bars));
    }
}
