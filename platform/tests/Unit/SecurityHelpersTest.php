<?php

namespace Tests\Unit;

use App\Services\MediaService;
use App\Services\Prospecting\WebsiteCheck;
use App\Support\SpreadsheetSafe;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SecurityHelpersTest extends TestCase
{
    public function test_exports_never_contain_live_formulas(): void
    {
        $this->assertSame(["'=HYPERLINK(\"https://evil\")", "'@SUM(A1)", "'-2+3", '+40 744 201 848', '-12.5', 'Ion Pop', 7, null],
            SpreadsheetSafe::row(['=HYPERLINK("https://evil")', '@SUM(A1)', '-2+3', '+40 744 201 848', '-12.5', 'Ion Pop', 7, null]));
    }

    public function test_only_open_internet_addresses_are_fetched(): void
    {
        foreach (['127.0.0.1', '10.0.0.1', '192.168.1.1', '169.254.169.254', '100.100.100.200', '198.18.0.1', '0.0.0.0',
            '::1', '::ffff:127.0.0.1', '::ffff:7f00:1', '::127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', 'fd00::1', 'fe80::1'] as $ip) {
            $this->assertFalse(WebsiteCheck::publicIp($ip), $ip);
        }
        foreach (['93.184.216.34', '1.1.1.1', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(WebsiteCheck::publicIp($ip), $ip);
        }
    }

    public function test_an_upload_gets_the_extension_of_what_it_really_is(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = UploadedFile::fake()->createWithContent('poza.html', $png);
        $this->assertMatchesRegularExpression('/^poza-[a-z0-9]{6}\.png$/', MediaService::storedName($file));

        $file = UploadedFile::fake()->createWithContent('x.html', '<html><script>alert(1)</script></html>');
        $this->assertStringEndsWith('.bin', MediaService::storedName($file));   // and the media library refuses it anyway
    }
}
