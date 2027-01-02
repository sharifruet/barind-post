<?php

use App\Libraries\PhotoCard;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * The GD share card (App\Libraries\PhotoCard) behind /og/{id}.png, and the helpers that
 * decide which image an article shares. Database-free; needs the gd extension (as CI has).
 *
 * @internal
 */
final class PhotoCardTest extends CIUnitTestCase
{
    private const FONTS = [
        'NotoSerifBengali-Bold.ttf', 'NotoSerifBengali-ExtraBold.ttf',
        'NotoSansBengali-Regular.ttf', 'NotoSansBengali-SemiBold.ttf', 'NotoSansBengali-Bold.ttf',
    ];

    public function testTheBanglaFontsShipWithTheSite(): void
    {
        foreach (self::FONTS as $font) {
            $this->assertNotNull(PhotoCard::fontPath($font), "{$font} is missing from public/assets/fonts");
        }
        $this->assertFileExists(ROOTPATH . 'public/assets/fonts/OFL.txt');
        $this->assertNull(PhotoCard::fontPath('NoSuchFont.ttf'));
    }

    public function testAPhotolessArticleRendersAValidCard(): void
    {
        $png = (new PhotoCard())->render([
            'id'            => 1,
            'title'         => 'গোদাগাড়ীতে বাড়ছে ডেঙ্গু, গুরুতর রোগীদের পাঠানো হচ্ছে রাজশাহী মেডিকেলে',
            'category_name' => 'স্বাস্থ্য',
            'published_at'  => '2026-10-22 15:25:00',
            'image_url'     => null,
        ]);

        $this->assertPng($png);
    }

    public function testAMissingPhotoFileAndAnEmptyTitleAreTolerated(): void
    {
        $png = (new PhotoCard())->render([
            'id'           => 2,
            'title'        => '',
            'image_url'    => 'public/uploads/news/does-not-exist.webp',
            'published_at' => 'not a date',
        ]);

        $this->assertPng($png);
    }

    public function testAPhotoBecomesALightJpegOfTheShareSize(): void
    {
        $this->assertNull((new PhotoCard())->renderPhoto('public/uploads/news/does-not-exist.webp'));
        $this->assertNull((new PhotoCard())->renderPhoto('https://example.com/a.jpg'));

        $jpeg = (new PhotoCard())->renderPhoto('public/logo.png');
        $size = getimagesizefromstring((string) $jpeg);
        $this->assertSame([PhotoCard::WIDTH, PhotoCard::HEIGHT, IMAGETYPE_JPEG], [$size[0], $size[1], $size[2]]);
    }

    public function testTheSiteCardShipsInTheShareSize(): void
    {
        $this->assertPng((string) file_get_contents(ROOTPATH . 'public/assets/img/share-default.png'));
    }

    public function testBanglaDate(): void
    {
        $this->assertSame('২২ অক্টোবর ২০২৬', bangla_date('2026-10-22 15:25:00'));
        $this->assertSame('১ জানুয়ারি ২০২৫', bangla_date('2025-01-01'));
        $this->assertNull(bangla_date(null));
        $this->assertNull(bangla_date(''));
        $this->assertNull(bangla_date('nonsense'));
    }

    public function testShareImagePrefersTheSavedCardThenThePhotoThenTheGeneratedOne(): void
    {
        $this->assertSame(get_image_url('public/uploads/news/a.webp'), og_image_url(['id' => 5, 'image_url' => 'public/uploads/news/a.webp']));
        $plain = og_image_url(['id' => 5, 'title' => 'ক', 'image_url' => null]);
        $this->assertMatchesRegularExpression('~^' . preg_quote(base_url('og/5.png'), '~') . '\?v=[0-9a-f]{8}$~', $plain);
        $this->assertNotSame($plain, og_image_url(['id' => 5, 'title' => 'খ', 'image_url' => null]), 'an edited headline needs a new URL');

        // A photo that is really there is shared as the light 1200×630 JPEG.
        $this->assertStringStartsWith(base_url('og/5.jpg') . '?v=', og_image_url(['id' => 5, 'image_url' => 'public/logo.png']));

        // A saved card wins even over the photo, and changes the URL (cache-busting for Facebook's scraper).
        $id   = 999999990 + random_int(0, 9);
        $path = photo_card_share_path($id);
        try {
            file_put_contents($path, 'x');
            $expected = base_url("og/{$id}.png") . '?v=' . filemtime($path);
            $this->assertSame($expected, og_image_url(['id' => $id]));
            $this->assertSame($expected, og_image_url(['id' => $id, 'image_url' => 'public/uploads/news/a.webp']));
        } finally {
            @unlink($path);
        }
    }

    private function assertPng(string $png): void
    {
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8), 'not a PNG');
        $im = imagecreatefromstring($png);
        $this->assertNotFalse($im);
        $this->assertSame([PhotoCard::WIDTH, PhotoCard::HEIGHT], [imagesx($im), imagesy($im)]);
    }
}
