<?php

use App\Libraries\SocialEmbed;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SocialEmbedTest extends CIUnitTestCase
{
    /** @dataProvider posts */
    public function testPostsAreRecognisedAndCleaned(string $input, string $type, string $url): void
    {
        $this->assertSame(['type' => $type, 'url' => $url], SocialEmbed::parse($input));
        // The stored address must survive being parsed again when the article is shown.
        $this->assertSame($url, SocialEmbed::parse($url)['url']);
    }

    public static function posts(): array
    {
        $fb = 'https://www.facebook.com';

        return [
            'x'                => ['https://x.com/jack/status/20?s=46&t=abc', 'x', 'https://x.com/jack/status/20'],
            'twitter mobile'   => ['https://mobile.twitter.com/jack/status/20/photo/1', 'x', 'https://x.com/jack/status/20'],
            'x without a user' => ['x.com/i/web/status/20', 'x', 'https://x.com/i/status/20'],
            'x embed code'     => ['<blockquote class="twitter-tweet"><p>hi <a href="https://t.co/a">t</a></p>&mdash; jack <a href="https://twitter.com/jack/status/20?ref_src=twsrc%5Etfw">March</a></blockquote> <script async src="https://platform.twitter.com/widgets.js"></script>', 'x', 'https://x.com/jack/status/20'],
            'fb post'          => ['https://m.facebook.com/zuck/posts/pfbid02AbC?__cft__[0]=x&__tn__=y', 'facebook-post', $fb . '/zuck/posts/pfbid02AbC'],
            'fb titled post'   => [$fb . '/zuck/posts/some-title/10102577175875681/', 'facebook-post', $fb . '/zuck/posts/some-title/10102577175875681'],
            'fb permalink'     => [$fb . '/story.php?story_fbid=12&id=34&mibextid=z', 'facebook-post', $fb . '/permalink.php?story_fbid=12&id=34'],
            'fb photo'         => [$fb . '/photo/?fbid=12&set=a.1', 'facebook-post', $fb . '/photo.php?fbid=12'],
            'fb group'         => [$fb . '/groups/rajshahi/permalink/55/', 'facebook-post', $fb . '/groups/rajshahi/permalink/55'],
            'fb video'         => [$fb . '/facebook/videos/10153231379946729/', 'facebook-video', $fb . '/facebook/videos/10153231379946729'],
            'fb watch'         => [$fb . '/watch/?v=99&ref=sharing', 'facebook-video', $fb . '/watch/?v=99'],
            'fb reel'          => [$fb . '/reel/77', 'facebook-video', $fb . '/reel/77'],
            'fb embed code'    => ['<iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fzuck%2Fposts%2F101&amp;show_text=true&amp;width=500" width="500"></iframe>', 'facebook-post', $fb . '/zuck/posts/101'],
        ];
    }

    /** @dataProvider notPosts */
    public function testOtherInputIsRefused(string $input): void
    {
        $this->assertNull(SocialEmbed::parse($input));
    }

    public static function notPosts(): array
    {
        return array_map(static fn (string $s): array => [$s], [
            '', 'hello', 'https://x.com/jack', 'https://www.facebook.com/zuck', 'https://example.com/jack/status/20',
            'https://x.com.evil.com/jack/status/20', 'https://evil.com/?u=https://x.com/jack/status/20', 'javascript:alert(1)//x.com/jack/status/20',
            'https://x.com/jack/status/20" onload="alert(1)', 'https://www.facebook.com/share/p/1AbCdEf/', '<iframe src="https://evil.com/"></iframe>',
        ]);
    }

    public function testShareLinkResolverNeverRequestsOtherSites(): void
    {
        $this->assertNull(SocialEmbed::resolve('http://169.254.169.254/latest/meta-data'));
        $this->assertNull(SocialEmbed::resolve('https://facebook.com.evil.com/share/p/1/'));
        // A login page that names the post is read from the address, without a request.
        $this->assertSame(
            'https://www.facebook.com/zuck/posts/101',
            SocialEmbed::resolve('https://www.facebook.com/login/?next=https%3A%2F%2Fwww.facebook.com%2Fzuck%2Fposts%2F101')['url'],
        );
    }

    public function testStoredBlocksBecomeEmbedsOnThePublicPage(): void
    {
        $html = render_article_body(
            '<p>ক</p><figure class="media"><oembed url="https://x.com/jack/status/20"></oembed></figure>'
            . '<figure class="media"><oembed url="https://www.facebook.com/permalink.php?story_fbid=1&amp;id=2"></oembed></figure><p>খ</p>',
        );

        $this->assertStringContainsString('<blockquote class="twitter-tweet" data-dnt="true"><a href="https://x.com/jack/status/20"', $html);
        $this->assertStringContainsString('class="fb-post" data-href="https://www.facebook.com/permalink.php?story_fbid=1&amp;id=2"', $html);
        $this->assertStringNotContainsString('oembed', $html);

        // A story that is only an embed is still HTML, not plain text to be escaped.
        $this->assertStringStartsWith('<div class="social-embed">', render_article_body('<figure class="media"><oembed url="https://x.com/jack/status/20"></oembed></figure>'));
    }

    public function testUnknownMediaBecomesALinkAndNeverAScriptAddress(): void
    {
        $block = static fn (string $url): string => '<p>ক</p><figure class="media"><oembed url="' . $url . '"></oembed></figure>';

        $this->assertStringContainsString('<a href="https://youtu.be/abc"', render_article_body($block('https://youtu.be/abc')));
        $this->assertSame('<p>ক</p>', render_article_body($block('javascript:alert(1)')));
    }
}
