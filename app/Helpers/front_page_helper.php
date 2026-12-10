<?php

/**
 * Front-page arithmetic: which story goes in which slot, how the wire is grouped
 * by hour, and the small labels the text-first layout needs. Pure functions over
 * news rows, so the rules are unit-tested without a database
 * (tests/unit/FrontPageHelperTest.php).
 *
 * The layout itself is app/Views/public/home.php; the design and its reasoning
 * are in prototype/homepage-redesign.html (#spec).
 */

if (! function_exists('front_page_slots')) {
    /**
     * Fill the front-page slots without repeating a story.
     *
     * - lead: the newest featured story (the editor's pick), else the newest story.
     *   Never chosen for having a photo — 99% of stories have none.
     * - top: the next featured stories, topped up from the latest.
     * - spotlight: the newest recent photo story not already used above ('photo');
     *   otherwise the longest of the recent stories that has a standfirst or key
     *   points ('long'), so the slot never sits empty. (Stories with a photo show
     *   it wherever they appear; the Spotlight just gives one a bigger frame.)
     *
     * @param list<array> $featured editor-flagged stories, newest first
     * @param list<array> $latest   published stories, newest first
     * @param list<array> $photos   recent stories with an image, newest first
     *
     * @return array{lead: ?array, top: list<array>, spotlight: ?array, spotlightType: string, used: list<int>}
     */
    function front_page_slots(array $featured, array $latest, array $photos = [], int $topCount = 4): array
    {
        $used = [];
        $take = static function (array $pool, int $n) use (&$used): array {
            $out = [];
            foreach ($pool as $row) {
                if (count($out) >= $n) {
                    break;
                }
                $id = (int) ($row['id'] ?? 0);
                if ($id === 0 || isset($used[$id])) {
                    continue;
                }
                $used[$id] = true;
                $out[]     = $row;
            }

            return $out;
        };

        $lead = $take($featured, 1)[0] ?? ($take($latest, 1)[0] ?? null);
        $top  = $take($featured, $topCount);
        if (count($top) < $topCount) {
            $top = array_merge($top, $take($latest, $topCount - count($top)));
        }

        $spotlight = null;
        $type      = '';
        foreach ($photos as $photo) {
            $photoId = (int) ($photo['id'] ?? 0);
            if ($photoId !== 0 && ! empty($photo['image_url']) && ! isset($used[$photoId])) {
                $spotlight      = $photo;
                $type           = 'photo';
                $used[$photoId] = true;
                break;
            }
        }
        if ($spotlight === null) {
            foreach (array_slice($latest, 0, 20) as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id === 0 || isset($used[$id])) {
                    continue;
                }
                if (empty($row['subtitle']) && count(key_points($row['lead_text'] ?? null)) < 2) {
                    continue;
                }
                if ($spotlight === null || (int) ($row['word_count'] ?? 0) > (int) ($spotlight['word_count'] ?? 0)) {
                    $spotlight = $row;
                }
            }
            if ($spotlight !== null) {
                $type                             = 'long';
                $used[(int) $spotlight['id']] = true;
            }
        }

        return [
            'lead'          => $lead,
            'top'           => $top,
            'spotlight'     => $spotlight,
            'spotlightType' => $type,
            'used'          => array_keys($used),
        ];
    }
}

if (! function_exists('daypart_label')) {
    /** "সকাল ১১টা", "রাত ২টা" — the hour headings in the wire. */
    function daypart_label(int $hour): string
    {
        $part = match (true) {
            $hour < 4  => 'রাত',
            $hour < 6  => 'ভোর',
            $hour < 12 => 'সকাল',
            $hour < 16 => 'দুপুর',
            $hour < 18 => 'বিকেল',
            $hour < 20 => 'সন্ধ্যা',
            default    => 'রাত',
        };

        return $part . ' ' . bn_number($hour % 12 ?: 12) . 'টা';
    }
}

if (! function_exists('wire_time')) {
    /** Clock time in Bangla digits, 12-hour ("১১:০৯"); the daypart lives in the group heading. */
    function wire_time(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '';
        }

        return bn_number((new DateTimeImmutable($datetime))->format('g:i'));
    }
}

if (! function_exists('is_fresh_story')) {
    /** Published within the last $minutes (the wire marks these in the breaking colour). */
    function is_fresh_story(array $news, ?DateTimeInterface $now = null, int $minutes = 15): bool
    {
        if (empty($news['published_at'])) {
            return false;
        }
        $now ??= new DateTimeImmutable('now');
        $age = $now->getTimestamp() - (new DateTimeImmutable($news['published_at']))->getTimestamp();

        return $age >= 0 && $age <= $minutes * 60;
    }
}

if (! function_exists('wire_groups')) {
    /**
     * Group stories (newest first) by calendar hour for the wire.
     *
     * @return list<array{label: string, items: list<array>}>
     */
    function wire_groups(array $stories, ?DateTimeInterface $now = null): array
    {
        $now ??= new DateTimeImmutable('now');
        $today     = $now->format('Y-m-d');
        $yesterday = (new DateTimeImmutable($now->format('Y-m-d')))->modify('-1 day')->format('Y-m-d');

        $groups = [];
        foreach ($stories as $row) {
            if (empty($row['published_at'])) {
                continue;
            }
            $at  = new DateTimeImmutable($row['published_at']);
            $key = $at->format('Y-m-d H');
            if (! isset($groups[$key])) {
                $day = $at->format('Y-m-d');
                $prefix = match (true) {
                    $day === $today     => '',
                    $day === $yesterday => 'গতকাল ',
                    default             => format_bangla_date($row['published_at']) . ', ',
                };
                $groups[$key] = ['label' => $prefix . daypart_label((int) $at->format('G')), 'items' => []];
            }
            $groups[$key]['items'][] = $row;
        }

        return array_values($groups);
    }
}

if (! function_exists('kicker_tone')) {
    /**
     * Kickers use three semantic colours instead of the free per-kicker hex value,
     * which clashed and was unreadable in dark mode: breaking (crimson),
     * developing (amber), everything else the editorial accent.
     */
    function kicker_tone(?string $kicker): string
    {
        $kicker = trim((string) $kicker);

        return match (true) {
            $kicker === 'ব্রেকিং'                               => 'breaking',
            in_array($kicker, ['চলমান', 'আপডেট', 'লাইভ'], true) => 'developing',
            default                                              => '',
        };
    }
}

if (! function_exists('category_index')) {
    /** [id => category row] for looking up a story's section name. */
    function category_index(array $categories): array
    {
        $index = [];
        foreach ($categories as $cat) {
            $index[(int) ($cat['id'] ?? 0)] = $cat;
        }

        return $index;
    }
}

if (! function_exists('brief_groups')) {
    /**
     * "In brief": the sections with the most unused recent stories, a few
     * headlines each. A section needs at least two stories to get a column.
     *
     * @return list<array{category: array, items: list<array>}>
     */
    function brief_groups(array $stories, array $categoryIndex, array $usedIds, int $groups = 3, int $per = 3): array
    {
        $used    = array_flip(array_map('intval', $usedIds));
        $buckets = [];
        foreach ($stories as $row) {
            $id  = (int) ($row['id'] ?? 0);
            $cat = (int) ($row['category_id'] ?? 0);
            if ($id === 0 || isset($used[$id]) || ! isset($categoryIndex[$cat])) {
                continue;
            }
            $buckets[$cat][] = $row;
        }

        $buckets = array_filter($buckets, static fn (array $items): bool => count($items) >= 2);
        // Biggest first; PHP's sort is stable, so ties keep the order of the newest story.
        uasort($buckets, static fn (array $a, array $b): int => count($b) <=> count($a));

        $out = [];
        foreach (array_slice($buckets, 0, $groups, true) as $cat => $items) {
            $out[] = ['category' => $categoryIndex[$cat], 'items' => array_slice($items, 0, $per)];
        }

        return $out;
    }
}

if (! function_exists('desk_counts')) {
    /**
     * How many of the given stories each section published, biggest first.
     *
     * @return list<array{category: array, count: int}>
     */
    function desk_counts(array $stories, array $categoryIndex, int $limit = 6): array
    {
        $counts = [];
        foreach ($stories as $row) {
            $cat = (int) ($row['category_id'] ?? 0);
            if (isset($categoryIndex[$cat])) {
                $counts[$cat] = ($counts[$cat] ?? 0) + 1;
            }
        }
        arsort($counts);

        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $cat => $n) {
            $out[] = ['category' => $categoryIndex[$cat], 'count' => $n];
        }

        return $out;
    }
}
