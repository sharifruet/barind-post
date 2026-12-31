<?php
// Search results show the brand in two scripts: Bangla readers search "বারিন্দ পোস্ট",
// everyone else types "barindpost". Google picks the snippet text that matches the
// query, so the Latin name and domain must be in the description — otherwise the only
// match on the page is the footer email and that becomes the result snippet.
$title           = 'বারিন্দ পোস্ট (Barind Post) | রাজশাহী ও বরেন্দ্রের সর্বশেষ খবর';
$meta_description = 'বারিন্দ পোস্ট (Barind Post, barindpost.com) — গোদাগাড়ী থেকে প্রকাশিত অনলাইন সংবাদপত্র। রাজশাহী, বরেন্দ্র অঞ্চল ও সারা দেশের সর্বশেষ খবর।';
$meta_keywords   = 'বারিন্দ পোস্ট, Barind Post, barindpost, রাজশাহী সংবাদ, গোদাগাড়ী, বরেন্দ্র অঞ্চল, বাংলা সংবাদ, সর্বশেষ খবর';

$og_title           = $title;
$og_description     = $meta_description;
$og_type            = 'website';
$og_image           = base_url('public/logo.png');
$og_image_width     = 149; // the logo's real size, too small for a large card
$og_image_height    = 149;
$twitter_card       = 'summary';
$twitter_title      = $og_title;
$twitter_description = $og_description;
$twitter_image      = $og_image;

// WebSite (name + alternateName) is what Google uses for the site name shown above
// the result; without it the result is labelled with the bare domain.
$structured_data = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'         => 'WebSite',
            '@id'           => base_url() . '#website',
            'name'          => 'বারিন্দ পোস্ট',
            'alternateName' => ['Barind Post', 'barindpost.com'],
            'url'           => base_url(),
            'inLanguage'    => 'bn-BD',
            'publisher'     => ['@id' => base_url() . '#organization'],
        ],
        [
            '@type'       => 'WebPage',
            'name'        => $title,
            'description' => $meta_description,
            'url'         => base_url(),
            'isPartOf'    => ['@id' => base_url() . '#website'],
        ],
        [
            '@type'         => 'NewsMediaOrganization',
            '@id'           => base_url() . '#organization',
            'name'          => 'বারিন্দ পোস্ট',
            'alternateName' => 'Barind Post',
            'url'           => base_url(),
            'logo'          => base_url('public/logo.png'),
            'description'   => 'গোদাগাড়ী, রাজশাহী থেকে প্রকাশিত বরেন্দ্র অঞ্চলের অনলাইন সংবাদমাধ্যম',
        ],
    ],
];

$customScripts = '<script type="application/ld+json">'
    . json_encode($structured_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG)
    . '</script>';

// ---------------------------------------------------------------------------
// Text-first front page. Three zones on desktop: the wire (every story, newest first),
// the editor's lead + top stories, and a rail of rankings and data. Slots are
// filled by front_page_slots() (front_page_helper.php) so no story repeats and
// no slot depends on a photo existing. Design: prototype/homepage-redesign.html.
// ---------------------------------------------------------------------------
$catIndex = category_index($categories ?? []);
$latest   = $latestNews ?? [];
$slots    = front_page_slots($featuredNews ?? [], $latest, $photoStories ?? []);
$used     = $slots['used'];

$now    = new DateTimeImmutable('now');
$briefs = brief_groups($latest, $catIndex, $used);
foreach ($briefs as $group) {
    foreach ($group['items'] as $item) {
        $used[] = (int) $item['id'];
    }
}

// Today's output per section, from the same list the wire shows.
$today     = $now->format('Y-m-d');
$todayRows = array_filter($latest, static fn (array $r): bool => str_starts_with((string) ($r['published_at'] ?? ''), $today));
$desk      = desk_counts($todayRows, $catIndex);
$deskMax   = $desk[0]['count'] ?? 1;

// Section bands: drop stories already shown above, keep bands that still have a lead.
$bands = [];
foreach (($categoryNews ?? []) as $block) {
    $rows = array_values(array_filter($block['news'] ?? [], static fn (array $r): bool => ! in_array((int) $r['id'], $used, true)));
    if ($rows !== []) {
        $bands[] = ['category' => $block['category'], 'lead' => array_shift($rows), 'rows' => array_slice($rows, 0, 3)];
    }
}
$url = static fn (array $n): string => '/news/' . rawurlencode($n['slug'] ?? '');
?>

<?= $this->extend('public/layout') ?>

<?= $this->section('content') ?>
<div class="container fp">
    <h1 class="visually-hidden">বারিন্দ পোস্ট (Barind Post) — রাজশাহী ও বরেন্দ্র অঞ্চলের সর্বশেষ খবর</h1>

    <div class="fp-zone">
        <aside class="fp-wire" id="fpWire" aria-labelledby="fpWireHead">
            <div class="fp-wire__in">
                <p class="mod-head" id="fpWireHead">সর্বশেষ সব খবর <small><?= esc(bn_number(count($latest))) ?>টি</small></p>
                <ul class="wire">
                    <?php foreach ($latest as $item): ?>
                        <?php $dayLabel = wire_day_label($item['published_at'], $now); ?>
                        <li class="wire__row<?= is_fresh_story($item, $now) ? ' is-fresh' : '' ?><?= empty($item['image_url']) ? '' : ' has-thumb' ?>">
                            <div>
                                <p class="wire__meta">
                                    <time datetime="<?= esc($item['published_at'], 'attr') ?>"><?= $dayLabel !== '' ? esc($dayLabel) . ' ' : '' ?><?= esc(wire_time($item['published_at'])) ?></time>
                                    <?php if (isset($catIndex[(int) $item['category_id']])): ?>
                                        <span class="wire__sec"><?= esc($catIndex[(int) $item['category_id']]['name']) ?></span>
                                    <?php endif; ?>
                                </p>
                                <a href="<?= esc($url($item), 'attr') ?>"><?= esc($item['title']) ?></a>
                            </div>
                            <?= view('public/widgets/thumb', ['news' => $item]) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <button type="button" class="fp-wire__all" data-wire-toggle aria-expanded="false">সব খবর দেখুন</button>
            </div>
        </aside>

        <section class="fp-main" aria-label="প্রধান খবর">
            <?php if ($slots['lead']): ?>
                <?= view('public/widgets/front_card', ['news' => $slots['lead'], 'tier' => 'lead', 'points' => 4, 'catIndex' => $catIndex]) ?>
            <?php endif; ?>

            <?php if ($slots['top'] !== []): ?>
                <div class="fp-top">
                    <?php foreach ($slots['top'] as $item): ?>
                        <?= view('public/widgets/front_card', ['news' => $item, 'tier' => 'std', 'points' => 2, 'catIndex' => $catIndex]) ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <aside class="fp-rail" aria-label="পাশের কলাম">
            <?php if (! empty($mostReadNews)): ?>
                <div class="rail-module">
                    <p class="mod-head">সর্বাধিক পঠিত</p>
                    <ol class="rank-list">
                        <?php foreach ($mostReadNews as $item): ?>
                            <li><a href="<?= esc($url($item), 'attr') ?>"><?= esc($item['title']) ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            <?php endif; ?>

            <div class="rail-module">
                <?= view('public/widgets/prayer_times_widget') ?>
            </div>

            <?php foreach (($sportsWidgets ?? []) as $sw): ?>
                <div class="rail-module">
                    <?= view('public/widgets/sports_event_widget', ['event' => $sw['event'], 'matches' => $sw['matches']]) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($desk !== []): ?>
                <div class="rail-module">
                    <p class="mod-head">আজকের ডেস্ক <small>বিভাগ অনুযায়ী</small></p>
                    <ul class="desk">
                        <?php foreach ($desk as $row): ?>
                            <li>
                                <a href="/section/<?= esc($row['category']['slug'], 'attr') ?>"><?= esc($row['category']['name']) ?></a>
                                <span class="desk__bar"><i style="width: <?= round($row['count'] / $deskMax * 100, 1) ?>%"></i></span>
                                <span class="desk__n"><?= esc(bn_number($row['count'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </aside>
    </div>

    <?php if ($slots['spotlight']): ?>
        <?php $sp = $slots['spotlight']; ?>
        <section class="fp-band fp-spot" aria-label="বিশেষ">
            <?php if ($slots['spotlightType'] === 'photo'): ?>
                <article class="fp-photo">
                    <a class="fp-photo__media" href="<?= esc($url($sp), 'attr') ?>" tabindex="-1" aria-hidden="true">
                        <img src="<?= esc(get_image_url($sp['image_url']), 'attr') ?>" alt="<?= esc($sp['image_alt_text'] ?? $sp['title'], 'attr') ?>" loading="lazy">
                    </a>
                    <div>
                        <p class="fc__meta"><?php if (! empty($sp['kicker'])): ?><?php $tone = kicker_tone($sp['kicker']); ?><span class="kicker<?= $tone !== '' ? ' kicker--' . $tone : '' ?>"><?= esc($sp['kicker']) ?></span><?php endif; ?>
                            <?php if (isset($catIndex[(int) $sp['category_id']])): ?><span class="fc__sec"><?= esc($catIndex[(int) $sp['category_id']]['name']) ?></span><?php endif; ?>
                            <time datetime="<?= esc($sp['published_at'], 'attr') ?>"><?= esc(wire_time($sp['published_at'])) ?></time></p>
                        <h2 class="fc__title"><a href="<?= esc($url($sp), 'attr') ?>"><?= esc($sp['title']) ?></a></h2>
                        <?php if (! empty($sp['subtitle'])): ?><p class="fc__sub"><?= esc($sp['subtitle']) ?></p><?php endif; ?>
                        <?php if (! empty($sp['image_caption'])): ?><p class="fp-photo__cap"><?= esc(strip_tags($sp['image_caption'])) ?></p><?php endif; ?>
                    </div>
                </article>
            <?php else: ?>
                <?= view('public/widgets/front_card', ['news' => $sp, 'tier' => 'long', 'points' => 4, 'catIndex' => $catIndex]) ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($briefs !== []): ?>
        <section class="fp-band" aria-labelledby="fpBriefs">
            <h2 class="band-head" id="fpBriefs">সংক্ষেপে</h2>
            <div class="fp-briefs">
                <?php foreach ($briefs as $group): ?>
                    <div class="fp-brief">
                        <h3><a href="/section/<?= esc($group['category']['slug'], 'attr') ?>"><?= esc($group['category']['name']) ?></a></h3>
                        <ul>
                            <?php foreach ($group['items'] as $item): ?>
                                <li<?= empty($item['image_url']) ? '' : ' class="has-thumb"' ?>><div><time datetime="<?= esc($item['published_at'], 'attr') ?>"><?= esc(wire_time($item['published_at'])) ?></time><a href="<?= esc($url($item), 'attr') ?>"><?= esc($item['title']) ?></a></div><?= view('public/widgets/thumb', ['news' => $item]) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($bands !== []): ?>
        <section class="fp-band fp-sections">
            <?php foreach ($bands as $band): ?>
                <div class="fp-section">
                    <h2 class="band-head">
                        <?= esc($band['category']['name']) ?>
                        <a href="/section/<?= esc($band['category']['slug'], 'attr') ?>">সব দেখুন</a>
                    </h2>
                    <?= view('public/widgets/front_card', ['news' => $band['lead'], 'tier' => 'std', 'points' => 2, 'catIndex' => []]) ?>
                    <?php if ($band['rows'] !== []): ?>
                        <ul class="hl">
                            <?php foreach ($band['rows'] as $item): ?>
                                <li<?= empty($item['image_url']) ? '' : ' class="has-thumb"' ?>><div><time datetime="<?= esc($item['published_at'], 'attr') ?>"><?= esc(wire_time($item['published_at'])) ?></time><a href="<?= esc($url($item), 'attr') ?>"><?= esc($item['title']) ?></a></div><?= view('public/widgets/thumb', ['news' => $item]) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
<?php
// Locals do not reach the layout; hand them over after the content so widgets never see them.
$this->setData(compact('title', 'meta_description', 'meta_keywords', 'og_title', 'og_description', 'og_type', 'og_image', 'og_image_width', 'og_image_height', 'twitter_card', 'twitter_title', 'twitter_description', 'customScripts'));
?>
