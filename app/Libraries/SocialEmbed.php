<?php

namespace App\Libraries;

/**
 * X (Twitter) and Facebook posts inside articles.
 *
 * The editor stores a post as CKEditor's own media block,
 * <figure class="media"><oembed url="…"></oembed></figure>, the only embed shape the
 * classic build keeps when an article is saved again. This class is the one place that
 * decides which links are embeddable; the public page's scripts are loaded by site.js.
 */
class SocialEmbed
{
    private const X_HOSTS  = ['x.com', 'twitter.com'];
    private const FB_HOSTS = ['facebook.com', 'fb.com', 'fb.watch'];

    /**
     * The post behind a link or a copied embed code, with tracking parameters removed.
     *
     * @return array{type: 'x'|'facebook-post'|'facebook-video', url: string}|null null when it is not an embeddable post
     */
    public static function parse(string $input): ?array
    {
        $url = self::extractUrl($input);
        if ($url === null) {
            return null;
        }
        $host = self::host($url);
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $param = static fn (string $key): string => is_string($query[$key] ?? null) && preg_match('/^\w+$/', $query[$key]) ? $query[$key] : '';

        if (in_array($host, self::X_HOSTS, true)) {
            return preg_match('~^/(?:i(?:/web)?|(\w{1,15}))/status(?:es)?/(\d{1,20})(?:/|$)~', $path, $m)
                ? ['type' => 'x', 'url' => 'https://x.com/' . ($m[1] ?: 'i') . '/status/' . $m[2]]
                : null;
        }
        if (! in_array($host, ['facebook.com', 'fb.com'], true)) {
            return null;
        }

        $base = 'https://www.facebook.com';
        if ($path === '/watch' && $param('v') !== '') {
            return ['type' => 'facebook-video', 'url' => $base . '/watch/?v=' . $param('v')];
        }
        if (preg_match('~^/(?:reel/\d+|[^/]+/videos/(?:[^/]+/)*\d+)$~', $path)) {
            return ['type' => 'facebook-video', 'url' => $base . $path];
        }
        if (in_array($path, ['/permalink.php', '/story.php'], true) && $param('story_fbid') !== '' && $param('id') !== '') {
            return ['type' => 'facebook-post', 'url' => $base . '/permalink.php?story_fbid=' . $param('story_fbid') . '&id=' . $param('id')];
        }
        if (in_array($path, ['/photo', '/photo.php'], true) && $param('fbid') !== '') {
            return ['type' => 'facebook-post', 'url' => $base . '/photo.php?fbid=' . $param('fbid')];
        }
        if (preg_match('~^/(?:[^/]+/posts/(?:[^/]+/)?\w+|[^/]+/photos/(?:[^/]+/)?\d+|groups/[^/]+/(?:posts|permalink)/\d+)$~', $path)) {
            return ['type' => 'facebook-post', 'url' => $base . $path];
        }

        return null;
    }

    /**
     * Like parse(), but also follows Facebook's short share links (facebook.com/share/…,
     * fb.watch/…), which its embed cannot show. Only ever requests Facebook addresses.
     */
    public static function resolve(string $input): ?array
    {
        $url = self::extractUrl($input);
        for ($hop = 0; $url !== null && $hop < 5; $hop++) {
            $post = self::parse($url);
            if ($post !== null) {
                return $post;
            }
            if (! in_array(self::host($url), self::FB_HOSTS, true)) {
                return null;
            }

            // A login page carries the address it was asked for.
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            if (str_starts_with((string) parse_url($url, PHP_URL_PATH), '/login') && is_string($query['next'] ?? null)) {
                $url = self::extractUrl($query['next']);

                continue;
            }

            try {
                $response = service('curlrequest', [], null, null, false)->get($url, [
                    'allow_redirects' => false, 'http_errors' => false, 'timeout' => 8, 'connect_timeout' => 5,
                    'headers'         => ['User-Agent' => 'Mozilla/5.0 (compatible; BarindPost-Editor/1.0)', 'Accept' => 'text/html'],
                ]);
            } catch (\Throwable $e) {
                return null;
            }
            $next = $response->getHeaderLine('Location');
            if (str_starts_with($next, '/')) {
                $next = 'https://www.facebook.com' . $next;
            }
            $url = self::extractUrl($next);
        }

        return null;
    }

    /** Replaces the editor's media blocks with what the public page shows. */
    public static function render(string $html): string
    {
        return preg_replace_callback(
            '~<figure class="media">\s*<oembed url="([^"]*)">\s*</oembed>\s*</figure>~i',
            static function (array $m): string {
                $url  = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $post = self::parse($url);
                if ($post === null) {
                    // Another site (or a link we cannot embed): a plain link beats an empty gap.
                    $safe = esc($url);

                    return preg_match('~^https?://~i', $url) ? '<p><a href="' . $safe . '" target="_blank" rel="noopener">' . $safe . '</a></p>' : '';
                }

                // The link is what readers see until the script runs, or if it is blocked.
                $href = esc($post['url']);
                $link = static fn (string $text): string => '<a href="' . $href . '" target="_blank" rel="noopener">' . $text . '</a>';
                if ($post['type'] === 'x') {
                    return '<div class="social-embed"><blockquote class="twitter-tweet" data-dnt="true">' . $link('এক্স-এ পোস্টটি দেখুন') . '</blockquote></div>';
                }
                $isVideo = $post['type'] === 'facebook-video';

                return '<div class="social-embed"><div class="' . ($isVideo ? 'fb-video' : 'fb-post') . '" data-href="' . $href . '" data-show-text="true">'
                    . '<blockquote class="fb-xfbml-parse-ignore">' . $link($isVideo ? 'ফেসবুকে ভিডিওটি দেখুন' : 'ফেসবুকে পোস্টটি দেখুন') . '</blockquote></div></div>';
            },
            $html,
        ) ?? $html;
    }

    /** The http(s) address in $input, which may be a bare link or the site's "Embed" code. */
    private static function extractUrl(string $input): ?string
    {
        $url = trim($input);
        if (str_contains($url, '<')) {
            // Facebook: iframe src or data-href. X: the last link in the blockquote is the post itself.
            if (preg_match('~(?:<iframe[^>]+src|data-href)=["\']([^"\']+)~i', $url, $m)) {
                $url = $m[1];
            } elseif (preg_match_all('~href=["\'](https?://(?:\w+\.)?(?:twitter|x)\.com/[^"\']+/status/[^"\']+)~i', $url, $m)) {
                $url = end($m[1]);
            } else {
                return null;
            }
            $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if ($url !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        if (preg_match('~\s|["\'<>\\\\]~', $url) || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }

        // Facebook's iframe wraps the post address in ?href=.
        if (self::host($url) === 'facebook.com' && preg_match('~/plugins/(?:post|video)\.php$~', (string) parse_url($url, PHP_URL_PATH))) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return is_string($query['href'] ?? null) && ! str_contains($query['href'], '/plugins/') ? self::extractUrl($query['href']) : null;
        }

        return $url;
    }

    private static function host(string $url): string
    {
        return (string) preg_replace('~^(?:www|m|mobile|web|mbasic|[a-z]{2}-[a-z]{2})\.~', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }
}
