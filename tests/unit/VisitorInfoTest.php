<?php

use App\Libraries\VisitorInfo;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Visitors;

/**
 * @internal
 */
final class VisitorInfoTest extends CIUnitTestCase
{
    private function visitor(string $key = '', string $geoFile = '/nonexistent.mmdb'): VisitorInfo
    {
        $config          = new Visitors();
        $config->hashKey = $key;
        $config->geoFile = $geoFile;

        return new VisitorInfo($config);
    }

    public function testIpIsReplacedByAStableKeyedHashThatFitsTheColumn(): void
    {
        $hash = $this->visitor('secret')->identifier('203.0.113.9');

        $this->assertMatchesRegularExpression('/^h:[0-9a-f]{40}$/', $hash);
        $this->assertSame($hash, $this->visitor('secret')->identifier('203.0.113.9'));
        $this->assertNotSame($hash, $this->visitor('secret')->identifier('203.0.113.10'));
        $this->assertNotSame($hash, $this->visitor('other')->identifier('203.0.113.9'));
    }

    public function testWithoutAKeyTheIpIsKeptSoRepeatViewsAreStillRecognised(): void
    {
        $this->assertSame('203.0.113.9', $this->visitor()->identifier('203.0.113.9'));
    }

    public function testMissingOrBrokenCountryFileMeansUnknownNotAnError(): void
    {
        $this->assertNull($this->visitor()->countryCode('8.8.8.8'));

        // Any existing file that is not a country database.
        $this->assertNull($this->visitor('', __FILE__)->countryCode('8.8.8.8'));
    }

    public function testUserAgentIsCleanedAndFitsTheColumn(): void
    {
        $visitor = $this->visitor();

        $this->assertSame('Mozilla/5.0 (Linux; Android 14)', $visitor->userAgent(' Mozilla/5.0 (Linux; Android 14) '));
        $this->assertNull($visitor->userAgent('  '));
        $this->assertSame(255, mb_strlen($visitor->userAgent(str_repeat('খ', 400)), 'UTF-8'));

        $broken = $visitor->userAgent("Bad\xFF\x00Agent\n");
        $this->assertTrue(mb_check_encoding($broken, 'UTF-8'));
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F]/', $broken);
    }
}
