<?php

namespace Tests\Unit;

use App\Models\Media;
use App\Support\ImageRatio;
use PHPUnit\Framework\TestCase;

class ImageRatioTest extends TestCase
{
    private function media(int $w, int $h): Media
    {
        return (new Media)->forceFill(['width' => $w, 'height' => $h]);
    }

    public function test_each_picture_gets_the_nearest_proportion_so_a_frame_of_that_shape_cuts_almost_nothing(): void
    {
        $this->assertSame('jr-133', ImageRatio::class($this->media(1200, 900)));
        $this->assertSame('jr-050', ImageRatio::class($this->media(400, 800)));      // a door from a catalogue
        $this->assertSame('jr-1200', ImageRatio::class($this->media(1360, 120)));    // a strip of colour samples
        $this->assertSame('jr-133', ImageRatio::class(null));                        // size unknown: 4:3

        // every picture between the extremes is framed within 8 %
        foreach ([[1920, 1005], [960, 1440], [3000, 1000], [1000, 1000], [1600, 1066], [700, 1100]] as [$w, $h]) {
            $r = $w / $h;
            $bucket = (float) array_search(substr(ImageRatio::class($this->media($w, $h)), 3), ImageRatio::BUCKETS, true);
            $this->assertLessThan(0.08, 1 - min($r / $bucket, $bucket / $r), "$w x $h");
        }
    }

    public function test_crop_check_and_orientation(): void
    {
        $this->assertTrue(ImageRatio::wouldCrop($this->media(2900, 1000), 4 / 3));
        $this->assertFalse(ImageRatio::wouldCrop($this->media(1500, 1000), 4 / 3));
        $this->assertTrue(ImageRatio::isPortrait($this->media(800, 1200)));
        $this->assertFalse(ImageRatio::isPortrait($this->media(1200, 800)));
    }
}
