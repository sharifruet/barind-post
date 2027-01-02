<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * SEO tags set by a public view must reach the rendered <head>. Local variables
 * of a view are not visible in its layout, so each view hands them over with
 * setData(); without that every page silently falls back to the generic tags.
 *
 * @internal
 */
final class SeoTagsTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Config\Services::resetSingle('renderer');
        helper(['url', 'form']);
    }

    private function article(array $override = []): array
    {
        return $override + [
            'id' => 7, 'title' => 'পরীক্ষার শিরোনাম', 'slug' => 'abc', 'subtitle' => 'উপশিরোনাম',
            'content' => '<p>মূল খবর</p>', 'lead_text' => '', 'image_url' => '', 'category_id' => 2,
            'published_at' => '2026-12-31 09:12:43', 'updated_at' => '2026-12-31 10:00:00',
        ];
    }

    /** @return array<string, array> JSON-LD nodes of the page's @graph, keyed by @type */
    private function graph(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        foreach ($m[1] as $json) {
            $data = json_decode($json, true);
            $this->assertIsArray($data, 'invalid JSON-LD: ' . $json);
            if (isset($data['@graph'])) {
                return array_column($data['@graph'], null, '@type');
            }
        }
        $this->fail('The page has no @graph JSON-LD block');
    }

    private function renderArticle(array $news): string
    {
        return view('public/news', [
            'news' => $news, 'latestNews' => [],
            'categories' => [['id' => 1, 'slug' => 'x', 'name' => 'অন্য'], ['id' => 2, 'slug' => 'National', 'name' => 'সারাদেশ']],
            'title' => $news['title'], 'meta_description' => 'বর্ণনা', 'og_image' => 'https://example.com/og/7.png',
        ]);
    }

    public function testArticleHasStructuredDataWithTimezoneAndBreadcrumb(): void
    {
        $html  = $this->renderArticle($this->article());
        $graph = $this->graph($html);

        $this->assertSame('2026-12-31T09:12:43+06:00', $graph['NewsArticle']['datePublished']);
        $this->assertSame('2026-12-31T10:00:00+06:00', $graph['NewsArticle']['dateModified']);
        $this->assertStringContainsString('<time datetime="2026-12-31T09:12:43+06:00"', $html);

        $crumbs = $graph['BreadcrumbList']['itemListElement'];
        $this->assertSame([1, 2, 3], array_column($crumbs, 'position'));
        $this->assertSame('সারাদেশ', $crumbs[1]['name']);
        $this->assertStringEndsWith('/section/National', $crumbs[1]['item']);
        $this->assertStringContainsString('max-image-preview:large', html_entity_decode($html));
    }

    public function testArticleWithoutCategoryOrUpdateDateAndWithMarkupInTitle(): void
    {
        $title = 'ক </script><b>খ</b>';
        $graph = $this->graph($this->renderArticle($this->article(['title' => $title, 'category_id' => null, 'updated_at' => null])));

        $this->assertSame($title, $graph['NewsArticle']['headline']);
        $this->assertSame($graph['NewsArticle']['datePublished'], $graph['NewsArticle']['dateModified']);
        $this->assertCount(2, $graph['BreadcrumbList']['itemListElement']);
    }

    public function testHomeTagsReachTheHead(): void
    {
        $html = view('public/home', ['categories' => []]);

        $this->assertStringContainsString('<title>বারিন্দ পোস্ট (Barind Post)', $html);
        $this->assertMatchesRegularExpression('~<meta name="description" content="[^"]*barindpost\.com~', $html);
        $this->assertSiteShareImage($html);
        $this->assertArrayHasKey('WebSite', $this->graph($html));
    }

    public function testSearchIsNotIndexed(): void
    {
        $html = view('public/search', ['query' => 'রাজশাহী', 'news' => [], 'categories' => []]);

        $this->assertStringContainsString('<title>রাজশাহী — অনুসন্ধান', $html);
        $this->assertStringContainsString('content="noindex, follow"', html_entity_decode($html));
    }

    /** @dataProvider simplePages */
    public function testPageTitleReachesTheHead(string $view, string $title): void
    {
        $html = view('public/' . $view, ['tag' => ['name' => 'পদ্মা'], 'news' => [], 'categories' => []]);

        $this->assertStringContainsString('<title>' . $title, $html);
        $this->assertSiteShareImage($html);
    }

    /** Pages without an image of their own share the site's 1200×630 card. */
    private function assertSiteShareImage(string $html): void
    {
        $html = html_entity_decode($html);
        $this->assertMatchesRegularExpression('~<meta property="og:image" content="https?://[^"]+/assets/img/share-default\.png\?v=\d+">~', $html);
        $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
    }

    public function testArticleShareTags(): void
    {
        $html = html_entity_decode($this->renderArticle($this->article(['title' => 'ক খ'])));

        $this->assertStringContainsString('<meta property="article:published_time" content="2026-12-31T09:12:43+06:00">', $html);
        $this->assertStringContainsString('<meta property="article:section" content="সারাদেশ">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.com/og/7.png">', $html);
        $this->assertStringNotContainsString('og:image:width', $html, 'the size of a foreign image is not known');
        $this->assertStringContainsString('wa.me/?text=' . rawurlencode('ক খ') . '%20http', $html);
    }

    public static function simplePages(): array
    {
        return [
            ['about', 'আমাদের সম্পর্কে'], ['contact', 'যোগাযোগ'], ['privacy', 'গোপনীয়তা নীতি'],
            ['terms', 'ব্যবহারের শর্তাবলী'], ['ads', 'বিজ্ঞাপন'], ['rss_info', 'RSS Feed'], ['tag', 'ট্যাগ: পদ্মা'],
        ];
    }
}
