<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Server-side share card (GD), 1200×630: the Open Graph image for articles that have
 * no photo and no editor-made card (PublicSite::ogImage → /og/{id}.png), and the site's
 * own card (renderSite → public/assets/img/share-default.png).
 *
 * GD cannot shape Bangla itself (pre-base vowels land after their consonant, conjuncts
 * fall apart), so all Bangla goes through BanglaCardText, whose glyphs were shaped ahead
 * of time. Without that font or its map the card carries no Bangla at all, never a garbled
 * headline. The designed cards for Facebook posts are drawn in the browser instead
 * (public/assets/js/photo-card.js) and saved by admin → Photo Cards.
 */
class PhotoCard
{
    public const WIDTH  = 1200;
    public const HEIGHT = 630;

    /** Raise when the design changes: it is part of the image URL, so Facebook and WhatsApp fetch the new card. */
    public const VERSION = 2;

    // The light theme's tokens (theme.css), so the card looks like the site.
    private const PAPER  = [247, 245, 240];
    private const INK    = [28, 28, 26];
    private const MUTED  = [91, 97, 105];
    private const RULE   = [214, 209, 198];
    private const ACCENT = [15, 92, 99];

    /**
     * @param array  $news     id, title, category_name, published_at, image_url
     * @param string $template kept for callers of the old API; every card uses the one design
     *
     * @return string PNG bytes
     */
    public function render(array $news, string $template = 'default'): string
    {
        $w      = self::WIDTH;
        $h      = self::HEIGHT;
        $margin = 64;
        $im     = $this->canvas();
        $photo  = $this->loadPhoto($news['image_url'] ?? null);
        if ($photo !== null) {
            $this->drawCover($im, $photo, $w, $h);
            imagedestroy($photo);
            $this->shade($im, $w, $h);
        }
        $onPhoto = $photo !== null;
        $ink     = $onPhoto ? $this->color($im, [255, 255, 255]) : $this->color($im, self::INK);
        $muted   = $onPhoto ? $this->color($im, [225, 225, 220]) : $this->color($im, self::MUTED);
        $accent  = $onPhoto ? $ink : $this->color($im, self::ACCENT);
        imagefilledrectangle($im, 0, 0, $w, 13, $this->color($im, self::ACCENT));

        $text  = BanglaCardText::create();
        $title = trim((string) ($news['title'] ?? ''));
        if ($text === null || $title === '') {
            return $this->png($this->brand($im, $text, $ink, $muted));
        }

        // Masthead: logo and name.
        $this->logo($im, $margin, 52, 76);
        $text->draw($im, (string) config('SiteInfo')->siteName, 44, $margin + 76 + 22, 105, $ink);

        // Footer: date and address.
        $ruleY = $h - 92;
        imagefilledrectangle($im, $margin, $ruleY, $w - $margin, $ruleY + 1, $onPhoto ? $muted : $this->color($im, self::RULE));
        $text->draw($im, bangla_date($news['published_at'] ?? null) ?? '', 28, $margin, $ruleY + 52, $muted);
        $host = self::host();
        $text->draw($im, $host, 28, $w - $margin - $text->width($host, 28), $ruleY + 52, $accent);

        // Headline: the largest size that fits three lines, centred in the space between.
        for ($size = 84; $size > 56; $size -= 4) {
            // Three lines need a smaller size to keep their distance from the masthead and the footer.
            if (! $text->wrap($title, $size, $w - 2 * $margin, $size > 72 ? 2 : 3)[1]) {
                break;
            }
        }
        [$lines]  = $text->wrap($title, $size, $w - 2 * $margin, 3);
        $lineH    = (int) round($size * 1.34);
        $category = trim((string) ($news['category_name'] ?? ''));
        $blockH   = count($lines) * $lineH + ($category === '' ? 0 : 56);
        $y        = 152 + intdiv($ruleY - 152 - $blockH, 2);
        if ($category !== '') {
            imagefilledrectangle($im, $margin, $y + 6, $margin + 8, $y + 38, $accent);
            $text->draw($im, $category, 32, $margin + 24, $y + 34, $accent);
            $y += 56;
        }
        foreach ($lines as $line) {
            $text->draw($im, $line, $size, $margin, $y + $size * 0.96, $ink);
            $y += $lineH;
        }

        return $this->png($im);
    }

    /** The site's own card: front page, sections and every page without an image of its own. */
    public function renderSite(?string $host = null): string
    {
        $im = $this->canvas();
        imagefilledrectangle($im, 0, 0, self::WIDTH, 13, $this->color($im, self::ACCENT));

        return $this->png($this->brand($im, BanglaCardText::create(), $this->color($im, self::INK), $this->color($im, self::MUTED), $host));
    }

    /**
     * An article's own photo as a 1200×630 JPEG. Chat apps drop heavy previews (WhatsApp at about
     * 600 KB) and crop to this shape anyway. Null when there is no readable local photo.
     */
    public function renderPhoto(?string $imageUrl): ?string
    {
        $photo = $this->loadPhoto($imageUrl);
        if ($photo === null) {
            return null;
        }
        $im = $this->canvas();
        $this->drawCover($im, $photo, self::WIDTH, self::HEIGHT);
        imagedestroy($photo);
        ob_start();
        imageinterlace($im, true);
        imagejpeg($im, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($im);

        return $jpeg;
    }

    /** Logo, name and address in the middle, inside the square that chat apps crop to. */
    private function brand(\GdImage $im, ?BanglaCardText $text, int $ink, int $muted, ?string $host = null): \GdImage
    {
        $middle = intdiv(self::WIDTH, 2);
        if ($text === null) {
            $this->logo($im, $middle - 110, 205, 220);

            return $im;
        }
        $this->logo($im, $middle - 75, 120, 150);
        $centre = static function (string $line, int $size, int $y, int $color) use ($im, $text, $middle): void {
            $text->draw($im, $line, $size, $middle - $text->width($line, $size) / 2, $y, $color);
        };
        $centre((string) config('SiteInfo')->siteName, 92, 380, $ink);
        $centre('রাজশাহী ও বরেন্দ্র অঞ্চলের খবর', 36, 448, $muted);
        $centre($host ?? self::host(), 32, 530, $this->color($im, self::ACCENT));

        return $im;
    }

    private function canvas(): \GdImage
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The GD extension is required to render share cards');
        }
        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($im, true);
        imagefill($im, 0, 0, $this->color($im, self::PAPER));

        return $im;
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    private function color(\GdImage $im, array $rgb): int
    {
        return (int) imagecolorallocate($im, ...$rgb);
    }

    /** The logo on its own light square: its black arrow would vanish on a dark photo. */
    private function logo(\GdImage $im, int $x, int $y, int $size): void
    {
        $logo = $this->loadLogo();
        if ($logo === null) {
            return;
        }
        imagefilledrectangle($im, $x, $y, $x + $size - 1, $y + $size - 1, $this->color($im, self::PAPER));
        imagecopyresampled($im, $logo, $x, $y, 0, 0, $size, $size, imagesx($logo), imagesy($logo));
        imagedestroy($logo);
    }

    private function png(\GdImage $im): string
    {
        ob_start();
        imagepng($im, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    /** Absolute path of a shipped font (public/assets/fonts), or null when it is missing. */
    public static function fontPath(string $file): ?string
    {
        $path = ROOTPATH . 'public/assets/fonts/' . $file;

        return is_file($path) ? $path : null;
    }

    /** @return \GdImage|null */
    private function loadPhoto(?string $imageUrl)
    {
        if ($imageUrl === null || $imageUrl === '' || preg_match('~^https?://~i', $imageUrl)) {
            return null;
        }
        $path = ROOTPATH . ltrim($imageUrl, '/');
        if (! is_file($path)) {
            return null;
        }
        $data = @file_get_contents($path);
        $im   = $data === false ? false : @imagecreatefromstring($data);

        return $im === false ? null : $im;
    }

    /** @return \GdImage|null */
    private function loadLogo()
    {
        $path = ROOTPATH . 'public/logo.png';
        $im   = is_file($path) ? @imagecreatefrompng($path) : false;

        return $im === false ? null : $im;
    }

    /** Scale-to-cover the photo into the canvas; a tall photo loses more at the bottom, as faces are near the top. */
    private function drawCover($im, $photo, int $w, int $h): void
    {
        $pw    = imagesx($photo);
        $ph    = imagesy($photo);
        $scale = max($w / $pw, $h / $ph);
        $sw    = (int) round($w / $scale);
        $sh    = (int) round($h / $scale);
        imagecopyresampled($im, $photo, 0, 0, intdiv($pw - $sw, 2), intdiv($ph - $sh, 3), $w, $h, $sw, $sh);
    }

    /** Ink gradients over the top and lower parts so text stays readable on any photo. */
    private function shade($im, int $w, int $h): void
    {
        $line = function (int $y, float $opacity) use ($im, $w): void {   // opacity 0…1 → GD alpha 127…0
            imageline($im, 0, $y, $w, $y, imagecolorallocatealpha($im, self::INK[0], self::INK[1], self::INK[2], (int) round(127 * (1 - min(1, $opacity)))));
        };
        $topEnd = (int) ($h * 0.3);
        for ($y = 0; $y < $topEnd; $y++) {
            $line($y, 0.55 * (1 - $y / $topEnd));
        }
        for ($y = $topEnd; $y < $h; $y++) {
            $line($y, 1.15 * ($y - $topEnd) / ($h - $topEnd));
        }
    }

    private static function host(): string
    {
        $host = (string) parse_url(base_url(), PHP_URL_HOST);
        $host = (string) preg_replace('/^www\./', '', $host);

        return $host !== '' ? $host : 'barindpost.com';
    }
}
