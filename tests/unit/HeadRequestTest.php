<?php

use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

/**
 * HEAD must be routed like GET (link-preview bots may ask for headers first), but not in
 * the admin area, where a few GET links change data. See app/Config/Events.php.
 *
 * @internal
 */
final class HeadRequestTest extends CIUnitTestCase
{
    /** @dataProvider paths */
    public function testMethodAfterPreSystem(string $path, string $expected): void
    {
        $config  = new App();
        $request = (new IncomingRequest($config, new SiteURI($config, $path), null, new UserAgent()))->setMethod('HEAD');
        Services::injectMock('request', $request);

        Events::trigger('pre_system');

        $this->assertSame($expected, $request->getMethod());
    }

    public static function paths(): array
    {
        return [
            ['news/abc', 'GET'], ['og/5.jpg', 'GET'], ['', 'GET'], ['administration', 'GET'],
            ['admin', 'HEAD'], ['admin/prayer-times/delete/2027/1', 'HEAD'], ['logout', 'HEAD'], ['prayer-time/2027/1', 'HEAD'],
        ];
    }
}
