<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * app/Helpers/front_page_helper.php — the slot rules of the text-first front page.
 *
 * @internal
 */
final class FrontPageHelperTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper(['text_helper', 'date_helper', 'front_page_helper']);
    }

    private static function story(int $id, array $extra = []): array
    {
        return $extra + [
            'id'           => $id,
            'title'        => 'খবর ' . $id,
            'subtitle'     => 'এক লাইনের সারকথা।',
            'lead_text'    => "প্রথম তথ্য\nদ্বিতীয় তথ্য",
            'category_id'  => 1,
            'word_count'   => 300,
            'published_at' => '2026-12-10 11:00:00',
        ];
    }

    public function testLeadIsTheEditorsPickEvenWhenAnotherStoryHasAPhoto(): void
    {
        $featured = [self::story(1), self::story(2, ['image_url' => 'uploads/news/a.jpg'])];
        $slots    = front_page_slots($featured, [self::story(3)]);

        $this->assertSame(1, $slots['lead']['id']);
    }

    public function testTopStoriesAreToppedUpFromLatestWithoutRepeats(): void
    {
        $featured = [self::story(1), self::story(2)];
        $latest   = [self::story(1), self::story(2), self::story(3), self::story(4), self::story(5), self::story(6)];
        $slots    = front_page_slots($featured, $latest);

        $this->assertSame([2, 3, 4, 5], array_column($slots['top'], 'id'));
        $this->assertSame($slots['used'], array_values(array_unique($slots['used'])));
    }

    public function testWithoutFeaturedStoriesTheNewestLeads(): void
    {
        $slots = front_page_slots([], [self::story(9), self::story(8)]);

        $this->assertSame(9, $slots['lead']['id']);
        $this->assertSame([8], array_column($slots['top'], 'id'));
        $this->assertNull(front_page_slots([], [])['lead']);
    }

    public function testSpotlightUsesThePhotoStoryWhenItIsFree(): void
    {
        $photo = self::story(20, ['image_url' => 'uploads/news/p.jpg']);
        $slots = front_page_slots([self::story(1)], [self::story(1), self::story(2)], [$photo]);

        $this->assertSame('photo', $slots['spotlightType']);
        $this->assertSame(20, $slots['spotlight']['id']);
        $this->assertContains(20, $slots['used']);
    }

    public function testSpotlightSkipsAPhotoStoryAlreadyShownAbove(): void
    {
        $lead   = self::story(1, ['image_url' => 'uploads/news/a.jpg']);
        $second = self::story(7, ['image_url' => 'uploads/news/b.jpg']);
        $slots  = front_page_slots([$lead], [$lead], [$lead, $second]);

        $this->assertSame('photo', $slots['spotlightType']);
        $this->assertSame(7, $slots['spotlight']['id']);
    }

    public function testSpotlightFallsBackToTheLongestUnusedTextStory(): void
    {
        $latest = [
            self::story(1),
            self::story(2, ['word_count' => 900]),
            self::story(3, ['word_count' => 2000, 'subtitle' => '', 'lead_text' => 'একটি লাইন']), // nothing to show
            self::story(4, ['word_count' => 400]),
        ];
        // The photo story is already the lead, so it can't fill the spotlight too.
        $photo = self::story(1, ['image_url' => 'uploads/news/p.jpg']);
        $slots = front_page_slots([self::story(1)], $latest, [$photo], 0);

        $this->assertSame('long', $slots['spotlightType']);
        $this->assertSame(2, $slots['spotlight']['id']);
    }

    public function testDaypartLabels(): void
    {
        $this->assertSame('রাত ১টা', daypart_label(1));
        $this->assertSame('ভোর ৫টা', daypart_label(5));
        $this->assertSame('সকাল ১১টা', daypart_label(11));
        $this->assertSame('দুপুর ১২টা', daypart_label(12));
        $this->assertSame('বিকেল ৪টা', daypart_label(16));
        $this->assertSame('সন্ধ্যা ৬টা', daypart_label(18));
        $this->assertSame('রাত ১২টা', daypart_label(0));
    }

    public function testWireTimeIsTwelveHourInBanglaDigits(): void
    {
        $this->assertSame('১১:০৯', wire_time('2026-12-10 11:09:59'));
        $this->assertSame('৩:০৫', wire_time('2026-12-10 15:05:00'));
        $this->assertSame('', wire_time(null));
    }

    public function testWireGroupsByHourAndLabelsYesterday(): void
    {
        $now    = new DateTimeImmutable('2026-12-10 11:16:00');
        $groups = wire_groups([
            self::story(1, ['published_at' => '2026-12-10 11:09:00']),
            self::story(2, ['published_at' => '2026-12-10 11:01:00']),
            self::story(3, ['published_at' => '2026-12-10 09:08:00']),
            self::story(4, ['published_at' => '2026-12-09 23:40:00']),
        ], $now);

        $this->assertSame(['সকাল ১১টা', 'সকাল ৯টা', 'গতকাল রাত ১১টা'], array_column($groups, 'label'));
        $this->assertSame([1, 2], array_column($groups[0]['items'], 'id'));
    }

    public function testFreshnessWindow(): void
    {
        $now = new DateTimeImmutable('2026-12-10 11:16:00');
        $this->assertTrue(is_fresh_story(['published_at' => '2026-12-10 11:09:00'], $now));
        $this->assertFalse(is_fresh_story(['published_at' => '2026-12-10 10:50:00'], $now));
        $this->assertFalse(is_fresh_story(['published_at' => '2026-12-10 11:30:00'], $now)); // scheduled, not fresh
    }

    public function testKickerTones(): void
    {
        $this->assertSame('breaking', kicker_tone('ব্রেকিং'));
        $this->assertSame('developing', kicker_tone(' চলমান '));
        $this->assertSame('', kicker_tone('বিশ্লেষণ'));
        $this->assertSame('', kicker_tone(null));
    }

    public function testBriefGroupsSkipUsedStoriesAndThinSections(): void
    {
        $cats   = category_index([
            ['id' => 1, 'name' => 'সারাদেশ', 'slug' => 'country'],
            ['id' => 2, 'name' => 'খেলা', 'slug' => 'sports'],
            ['id' => 3, 'name' => 'কৃষি', 'slug' => 'agri'],
        ]);
        $latest = [
            self::story(1, ['category_id' => 1]), self::story(2, ['category_id' => 1]),
            self::story(3, ['category_id' => 1]), self::story(4, ['category_id' => 2]),
            self::story(5, ['category_id' => 2]), self::story(6, ['category_id' => 3]),
            self::story(7, ['category_id' => 2]), self::story(8, ['category_id' => 2]),
        ];
        $groups = brief_groups($latest, $cats, [1]);

        $this->assertSame(['খেলা', 'সারাদেশ'], array_map(static fn ($g) => $g['category']['name'], $groups));
        $this->assertSame([4, 5, 7], array_column($groups[0]['items'], 'id'));
        $this->assertSame([2, 3], array_column($groups[1]['items'], 'id'));
    }

    public function testDeskCountsBiggestFirst(): void
    {
        $cats = category_index([['id' => 1, 'name' => 'ক', 'slug' => 'a'], ['id' => 2, 'name' => 'খ', 'slug' => 'b']]);
        $rows = desk_counts([
            self::story(1, ['category_id' => 2]), self::story(2, ['category_id' => 1]),
            self::story(3, ['category_id' => 2]), self::story(4, ['category_id' => 99]),
        ], $cats);

        $this->assertSame([['খ', 2], ['ক', 1]], array_map(static fn ($r) => [$r['category']['name'], $r['count']], $rows));
    }
}
