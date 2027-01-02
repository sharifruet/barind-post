<?php

namespace App\Libraries;

/**
 * Draws Bangla with GD, for the share cards (App\Libraries\PhotoCard).
 *
 * GD cannot shape Bangla, so card-renderer/build-card-font.py shaped every letter cluster
 * with HarfBuzz beforehand: Data/bangla_card_glyphs.json maps a cluster to positioned glyphs
 * of BarindCard-Bold.ttf, which GD can draw one by one. A conjunct that is not in the map is
 * drawn with a visible hasanta, as any font does for a conjunct it does not have.
 */
class BanglaCardText
{
    public const FONT = 'BarindCard-Bold.ttf';

    private const HASANTA = "\u{09CD}";

    /** One cluster: letter(s) joined by hasanta, then vowel signs and chandrabindu; or any single character. */
    private const CLUSTER = '/(?:[\x{0985}-\x{0994}]|[\x{0995}-\x{09B9}]\x{09BC}?)'
        . '(?:\x{200D}?\x{09CD}[\x{0995}-\x{09B9}]\x{09BC}?)*\x{09CD}?[\x{09BE}-\x{09CC}]*\x{0981}?|./us';

    /** @var array{upem: int, clusters: array<string, list<int>>}|null */
    private static ?array $map = null;

    private string $font;

    private function __construct(string $font)
    {
        $this->font = $font;
    }

    /** Null when the font or its map is missing, so the caller can draw a card without Bangla. */
    public static function create(): ?self
    {
        $font = PhotoCard::fontPath(self::FONT);
        if ($font === null || ! function_exists('imagettftext')) {
            return null;
        }
        if (self::$map === null) {
            $map = json_decode((string) @file_get_contents(__DIR__ . '/Data/bangla_card_glyphs.json'), true);
            if (! is_array($map) || empty($map['clusters'])) {
                return null;
            }
            self::$map = $map;
        }

        return new self($font);
    }

    /** Width in pixels at $px pixels per em. */
    public function width(string $text, float $px): float
    {
        $units = 0;
        foreach ($this->glyphRuns($text) as $run) {
            $units += $run[0];
        }

        return $units * $px / self::$map['upem'];
    }

    /** Draws one line with its left edge at $x and its baseline at $y. */
    public function draw(\GdImage $im, string $text, float $px, float $x, float $y, int $color): void
    {
        $scale = $px / self::$map['upem'];
        foreach ($this->glyphRuns($text) as $run) {
            for ($i = 1, $n = count($run); $i < $n; $i += 3) {
                imagettftext(
                    $im,
                    $px * 72 / 96, // GD takes points at 96 dpi
                    0,
                    (int) round($x + $run[$i + 1] * $scale),
                    (int) round($y - $run[$i + 2] * $scale),
                    $color,
                    $this->font,
                    mb_chr($run[$i], 'UTF-8'),
                );
            }
            $x += $run[0] * $scale;
        }
    }

    /**
     * Wraps into at most $maxLines lines; the last one ends in … when text was cut.
     *
     * @return array{0: list<string>, 1: bool} lines and whether text was cut
     */
    public function wrap(string $text, float $px, float $maxWidth, int $maxLines): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $last      = count($lines) - 1;
            $candidate = ltrim($lines[$last] . ' ' . $word);
            if ($lines[$last] === '' || $this->width($candidate, $px) <= $maxWidth) {
                $lines[$last] = $candidate;
            } else {
                $lines[] = $word;
            }
        }
        $cut   = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines);
        if ($cut) {
            $last = $lines[$maxLines - 1];
            while (str_contains($last, ' ') && $this->width($last . '…', $px) > $maxWidth) {
                $last = (string) preg_replace('/\s+\S+$/u', '', $last);
            }
            $lines[$maxLines - 1] = rtrim($last, ' ,;:-–—') . '…';
        }

        return [$lines, $cut];
    }

    /** Characters of the text the card font cannot draw (they are left out); for tests. */
    public function missing(string $text): array
    {
        $missing = [];
        $this->glyphRuns($text, $missing);

        return array_values(array_unique($missing));
    }

    /** @return list<list<int>> per cluster [advance, code point, x, y, code point, x, y, …] in font units */
    private function glyphRuns(string $text, array &$missing = []): array
    {
        $runs = [];
        preg_match_all(self::CLUSTER, self::normalise($text), $m);
        foreach ($m[0] as $cluster) {
            foreach ($this->lookup($cluster, $missing) as $run) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    /** @return list<list<int>> */
    private function lookup(string $cluster, array &$missing): array
    {
        $known = self::$map['clusters'];
        if (isset($known[$cluster])) {
            return [$known[$cluster]];
        }
        // Unknown conjunct: show the hasanta after the first letter and try the rest.
        $at = mb_strpos($cluster, self::HASANTA);
        if ($at !== false && $at + 1 < mb_strlen($cluster)) {
            $head = str_replace("\u{200D}", '', mb_substr($cluster, 0, $at + 1));

            return array_merge($this->lookup($head, $missing), $this->lookup(mb_substr($cluster, $at + 1), $missing));
        }
        if (mb_strlen($cluster) > 1) {
            return $this->lookup(mb_substr($cluster, 0, -1), $missing);
        }
        $missing[] = $cluster;

        return [];
    }

    /** One spelling for letters Unicode can write in two ways, and no invisible joiners except in র‍্য. */
    private static function normalise(string $text): string
    {
        $text = strtr($text, [
            "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{09DF}" => "\u{09AF}\u{09BC}",
            "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{09C7}\u{09D7}" => "\u{09CC}",
        ]);
        $text = (string) preg_replace('/\x{09B0}[\x{200C}\x{200D}]\x{09CD}\x{09AF}/u', "\u{09B0}\u{FFFC}\u{09CD}\u{09AF}", $text);
        $text = str_replace(["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}"], '', $text);

        return (string) preg_replace('/\s/u', ' ', str_replace("\u{FFFC}", "\u{200D}", $text));
    }
}
