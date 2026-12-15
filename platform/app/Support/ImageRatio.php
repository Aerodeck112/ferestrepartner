<?php

namespace App\Support;

use App\Models\Media;

/**
 * Picture proportions for layouts that must show the whole picture. A page cannot set a style attribute (CSP), so
 * each picture gets the class of the nearest proportion from a fixed list (site.css: .jr-*), close enough that a frame
 * of that shape cuts at most a few percent off the picture.
 */
class ImageRatio
{
    /** width / height => class suffix */
    public const BUCKETS = [
        '0.4' => '040', '0.5' => '050', '0.56' => '056', '0.625' => '063', '0.67' => '067', '0.75' => '075', '0.8' => '080',
        '0.9' => '090', '1' => '100', '1.12' => '112', '1.25' => '125', '1.33' => '133', '1.5' => '150', '1.6' => '160',
        '1.78' => '178', '2' => '200', '2.2' => '220', '2.4' => '240', '2.75' => '275', '3' => '300', '3.5' => '350',
        '4' => '400', '5' => '500', '6' => '600', '8' => '800', '10' => '1000', '12' => '1200',
    ];

    public static function of(?Media $m): ?float
    {
        return $m && $m->width && $m->height ? $m->width / $m->height : null;
    }

    /** The class for the nearest listed proportion (4:3 when the size is unknown). */
    public static function class(?Media $m): string
    {
        $r = self::of($m) ?? 4 / 3;
        $best = '133';
        $diff = INF;
        foreach (self::BUCKETS as $ratio => $suffix) {
            $d = abs(log($r / (float) $ratio));
            if ($d < $diff) {
                [$diff, $best] = [$d, $suffix];
            }
        }

        return 'jr-'.$best;
    }

    /** True when a frame of $frame (width / height) would cut more than $tolerance of the picture. */
    public static function wouldCrop(?Media $m, float $frame, float $tolerance = 0.12): bool
    {
        $r = self::of($m);

        return $r !== null && 1 - min($r / $frame, $frame / $r) > $tolerance;
    }

    public static function isPortrait(?Media $m): bool
    {
        return (self::of($m) ?? 1.5) < 0.95;
    }
}
