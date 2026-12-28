<?php

namespace App\Support;

use InvalidArgumentException;

/** A number as a Code 128 barcode, which every hand scanner reads. Two digits share one sign (set C). */
class Barcode
{
    /** Widths of bars and gaps, in turn, of the signs 0 to 105. */
    private const SIGNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222',
        '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321',
        '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
        '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224',
        '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113',
        '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232',
    ];

    private const START = 105;

    private const STOP = '2331112';

    /** Empty space left and right, without which a scanner does not find the beginning. */
    private const QUIET = 10;

    public static function svg(string $digits, int $height = 40): string
    {
        $x = self::QUIET;
        $bars = '';
        foreach (str_split(self::widths($digits)) as $at => $width) {
            if ($at % 2 === 0) {
                $bars .= "M{$x} 0h{$width}v{$height}h-{$width}z";
            }
            $x += (int) $width;
        }
        $x += self::QUIET;

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$x} {$height}\" preserveAspectRatio=\"none\" shape-rendering=\"crispEdges\"><rect width=\"{$x}\" height=\"{$height}\" fill=\"#fff\"/><path d=\"{$bars}\" fill=\"#000\"/></svg>";
    }

    /** Bars and gaps in turn, beginning with a bar. */
    public static function widths(string $digits): string
    {
        if (preg_match('/^(?:\d\d)+$/D', $digits) !== 1) {
            throw new InvalidArgumentException('Only an even number of digits fits into this barcode.');
        }
        $signs = [self::START, ...array_map(intval(...), str_split($digits, 2))];
        $sum = self::START;
        foreach ($signs as $place => $sign) {
            $sum += $place * $sign;
        }

        return implode('', array_map(fn (int $sign): string => self::SIGNS[$sign], [...$signs, $sum % 103])).self::STOP;
    }
}
