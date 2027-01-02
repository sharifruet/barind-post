<?php

if (! function_exists('published_counts_by_category')) {
    /**
     * [category_id => number of published articles], memoised per request
     * (header, footer and the section action all ask). Returns [] when the
     * database is unavailable, e.g. the DB-free test environment.
     */
    function published_counts_by_category(): array
    {
        static $counts = null;
        if ($counts !== null) {
            return $counts;
        }

        $counts = [];
        try {
            $rows = \Config\Database::connect()->table('news')
                ->select('category_id, COUNT(*) AS n')
                ->where('status', 'published')
                ->groupBy('category_id')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                $counts[(int) $row['category_id']] = (int) $row['n'];
            }
        } catch (\Throwable $e) {
            log_message('error', 'published_counts_by_category failed: ' . $e->getMessage());
        }

        return $counts;
    }
}

if (! function_exists('category_has_enough_content')) {
    /**
     * Whether a section has enough published stories to be linked from the
     * menus and indexed (SiteInfo::$navMinArticles). Empty sections read as
     * "site under construction" to readers and to AdSense reviewers.
     */
    function category_has_enough_content(array $category): bool
    {
        $counts = published_counts_by_category();
        if ($counts === []) {
            return true; // no data (DB down / tests): don't hide the whole menu
        }

        return ($counts[(int) $category['id']] ?? 0) >= config('SiteInfo')->navMinArticles;
    }
}

if (! function_exists('menu_categories')) {
    /** The categories worth linking from the header/footer menus. */
    function menu_categories(array $categories): array
    {
        return array_values(array_filter($categories, 'category_has_enough_content'));
    }
}

if (! function_exists('split_menu_categories')) {
    /**
     * Splits the header menu into the few sections shown in the bar
     * (SiteInfo::$navPrimary, in that order, topped up with the next regular
     * sections) and the rest, which go under "আরও" with special sections last.
     *
     * @return array{0: list<array>, 1: list<array>} [bar, more]
     */
    function split_menu_categories(array $categories): array
    {
        $slugs   = config('SiteInfo')->navPrimary;
        $regular = array_values(array_filter($categories, static fn (array $c): bool => empty($c['isSpecial'])));
        $special = array_values(array_filter($categories, static fn (array $c): bool => ! empty($c['isSpecial'])));

        $bar = [];
        foreach ($slugs as $slug) {
            foreach ($regular as $i => $category) {
                if ($category['slug'] === $slug) {
                    $bar[] = $category;
                    unset($regular[$i]);
                    break;
                }
            }
        }
        while (count($bar) < count($slugs) && $regular !== []) {
            $bar[] = array_shift($regular);
        }

        return [$bar, array_merge(array_values($regular), $special)];
    }
}

if (! function_exists('photo_card_share_path')) {
    /** Where admin → Photo Cards stores an article's chosen share image (served by /og/{id}.png). */
    function photo_card_share_path(int $newsId): string
    {
        return ROOTPATH . 'public/uploads/photo_cards/og-' . $newsId . '.png';
    }
}

if (! function_exists('og_image_url')) {
    /**
     * Social share image for an article: the card an editor saved as its share image in
     * admin → Photo Cards (an explicit choice, so it beats the photo); otherwise its photo,
     * cropped to 1200×630 as /og/{id}.jpg; otherwise /og/{id}.png's generated headline card.
     * ?v= changes with the content, so Facebook and WhatsApp fetch a replaced image.
     */
    function og_image_url(array $news): string
    {
        $id     = (int) ($news['id'] ?? 0);
        $stored = photo_card_share_path($id);
        if ($id > 0 && is_file($stored)) {
            return base_url('og/' . $id . '.png') . '?v=' . filemtime($stored);
        }
        $version = \App\Libraries\PhotoCard::VERSION;
        if (! empty($news['image_url'])) {
            if ($id > 0 && ! preg_match('~^https?://~i', $news['image_url']) && is_file(ROOTPATH . ltrim($news['image_url'], '/'))) {
                return base_url('og/' . $id . '.jpg') . '?v=' . substr(md5($version . '|' . $news['image_url']), 0, 8);
            }

            return get_image_url($news['image_url']);
        }

        return base_url('og/' . $id . '.png') . '?v=' . substr(md5($version . '|' . ($news['title'] ?? '')), 0, 8);
    }
}

if (! function_exists('site_ticker')) {
    /**
     * Data for the header's breaking bar and headline strip, shown on every public
     * page: the newest story with the "ব্রেকিং" kicker published within
     * $breakingHours (the kicker has no end time of its own yet), and the newest
     * $limit headlines. Memoised per request; empty when the database is
     * unavailable (DB-free tests), so the header simply renders without them.
     *
     * @return array{breaking: ?array, latest: list<array>}
     */
    function site_ticker(int $limit = 8, int $breakingHours = 12): array
    {
        static $ticker = null;
        if ($ticker !== null) {
            return $ticker;
        }

        $ticker = ['breaking' => null, 'latest' => []];
        try {
            $db = \Config\Database::connect();

            $ticker['breaking'] = $db->table('news n')
                ->select('n.id, n.slug, n.title, n.published_at')
                ->join('kickers k', 'n.kicker_id = k.id')
                ->where('k.text', 'ব্রেকিং')
                ->where('n.status', 'published')
                ->where('n.published_at >=', date('Y-m-d H:i:s', time() - $breakingHours * 3600))
                ->orderBy('n.published_at', 'DESC')
                ->limit(1)
                ->get()->getRowArray() ?: null;

            $ticker['latest'] = $db->table('news')
                ->select('id, slug, title, published_at')
                ->where('status', 'published')
                ->orderBy('published_at', 'DESC')
                ->limit($limit)
                ->get()->getResultArray();
        } catch (\Throwable $e) {
            log_message('error', 'site_ticker failed: ' . $e->getMessage());
        }

        return $ticker;
    }
}
