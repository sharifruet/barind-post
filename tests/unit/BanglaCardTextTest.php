<?php

use App\Libraries\BanglaCardText;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Pre-shaped Bangla for the share cards. The map and font are built by
 * card-renderer/build-card-font.py.
 *
 * @internal
 */
final class BanglaCardTextTest extends CIUnitTestCase
{
    private BanglaCardText $text;

    protected function setUp(): void
    {
        parent::setUp();
        $this->text = BanglaCardText::create() ?? $this->fail('The card font or its map is missing');
    }

    public function testEveryCharacterOfTypicalHeadlinesCanBeDrawn(): void
    {
        foreach ([
            'কৃষি গুচ্ছের ভর্তি পরীক্ষায় বাকৃবিতে প্রক্সি দিতে এসে আটক',
            "র\u{200D}্যাবের অভিযানে স্বাতন্ত্র্য ও প্র্যাকটিস: “Google AI” চুক্তি ৬৫.৪৭%, ডা. রহমান",
            'চাঁদপুরে ৳৫০০ কোটির দুর্নীতি—দুঃখ প্রকাশ!',
        ] as $title) {
            $this->assertSame([], $this->text->missing($title), $title);
        }
        $this->assertSame(['😀'], $this->text->missing('খবর 😀'));
    }

    public function testBothSpellingsOfALetterAreTheSame(): void
    {
        $this->assertSame($this->text->width("গোদাগা\u{09DC}ী", 100), $this->text->width("গোদাগা\u{09A1}\u{09BC}ী", 100));
        $this->assertSame($this->text->width("ক\u{09CB}", 100), $this->text->width("ক\u{09C7}\u{09BE}", 100));
    }

    public function testAConjunctIsNarrowerThanItsLettersAndAnUnknownOneStillDraws(): void
    {
        $this->assertLessThan($this->text->width('কষ', 100), $this->text->width('ক্ষ', 100));
        $this->assertGreaterThan(0, $this->text->width('ঙ্ঠ্ঙ', 100));
        $this->assertSame([], $this->text->missing('ঙ্ঠ্ঙ'));
    }

    public function testWrapKeepsLinesInsideTheWidthAndMarksACut(): void
    {
        $title = str_repeat('গোপালগঞ্জে সুনসান নীরবতা ', 12);
        [$lines, $cut] = $this->text->wrap($title, 60, 900, 3);

        $this->assertTrue($cut);
        $this->assertCount(3, $lines);
        $this->assertStringEndsWith('…', $lines[2]);
        foreach ($lines as $line) {
            $this->assertLessThanOrEqual(900, $this->text->width($line, 60));
        }
        $this->assertSame([['ছোট খবর'], false], $this->text->wrap(' ছোট  খবর ', 60, 900, 3));
    }
}
