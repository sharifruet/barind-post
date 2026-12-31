<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * POST /admin/news/embed, used by the editor's "Embed post" dialog.
 *
 * @internal
 */
final class SocialEmbedEndpointTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const REPORTER = ['logged_in' => true, 'user_id' => 1, 'user_name' => 'R', 'user_role' => 'reporter'];

    public function testReturnsTheCleanPostAddress(): void
    {
        $result = $this->withSession(self::REPORTER)->post('admin/news/embed', ['link' => 'https://twitter.com/jack/status/20?s=20', csrf_token() => csrf_hash()]);

        $result->assertStatus(200);
        $result->assertJSONFragment(['type' => 'x', 'url' => 'https://x.com/jack/status/20']);
    }

    public function testRefusesOtherLinksAndAnonymousCallers(): void
    {
        $this->withSession(self::REPORTER)->post('admin/news/embed', ['link' => 'https://example.com/', csrf_token() => csrf_hash()])->assertStatus(422);

        $_SESSION = [];
        $this->withSession([])->withHeaders(['Accept' => 'application/json'])->post('admin/news/embed', ['link' => 'https://x.com/jack/status/20', csrf_token() => csrf_hash()])->assertStatus(401);
    }
}
