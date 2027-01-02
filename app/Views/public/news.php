<?php
// Meta tags come from the controller.
// Database times are Asia/Dhaka without an offset; date('c') adds the +06:00.
$publishedTs  = strtotime((string) $news['published_at']);
$modifiedTs   = max($publishedTs, strtotime((string) ($news['updated_at'] ?? '')) ?: 0);
$publishedIso = date('c', $publishedTs);

$article_data = [
    '@type'     => 'NewsArticle',
    'headline'  => $news['title'],
    'description' => $meta_description,
    'image'     => $og_image,
    'author'    => [
        '@type' => 'Organization',
        'name'  => 'বারিন্দ পোস্ট',
    ],
    'publisher' => [
        '@type' => 'Organization',
        'name'  => 'বারিন্দ পোস্ট',
        'logo'  => ['@type' => 'ImageObject', 'url' => base_url('public/logo.png')],
    ],
    'datePublished'    => $publishedIso,
    'dateModified'     => date('c', $modifiedTs),
    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => current_url()],
];

// Home > section > article.
$crumbs = [['name' => 'প্রচ্ছদ', 'item' => base_url()]];
foreach ($categories ?? [] as $cat) {
    if ((int) $cat['id'] === (int) ($news['category_id'] ?? 0)) {
        $crumbs[] = ['name' => $cat['name'], 'item' => base_url('section/' . rawurlencode($cat['slug']))];
        break;
    }
}
$crumbs[] = ['name' => $news['title'], 'item' => current_url()];

$breadcrumb_data = ['@type' => 'BreadcrumbList', 'itemListElement' => []];
foreach ($crumbs as $i => $crumb) {
    $breadcrumb_data['itemListElement'][] = ['@type' => 'ListItem', 'position' => $i + 1] + $crumb;
}

$structured_data = [
    '@context' => 'https://schema.org',
    '@graph'   => [$article_data, $breadcrumb_data],
];

$customScripts = '<script type="application/ld+json">'
    . json_encode($structured_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG)
    . '</script>';

// Facebook shows the publish time and section from these.
$og_article = array_filter([
    'published_time' => $publishedIso,
    'modified_time'  => date('c', $modifiedTs),
    'section'        => count($crumbs) === 3 ? $crumbs[1]['name'] : '',
]);

// rawurlencode: WhatsApp shows the + that urlencode() writes for a space.
$shareUrl   = rawurlencode(current_url());
$shareTitle = rawurlencode($news['title']);
$readTime   = reading_time($news);

// Sidebar stories, excluding the current article.
$railStories = [];
foreach (($latestNews ?? []) as $item) {
    if ((int) $item['id'] !== (int) $news['id']) {
        $railStories[] = $item;
    }
}
$readNext = array_slice($railStories, 0, 4);
$railList = array_slice($railStories, 4, 8);
?>

<?= $this->extend('public/layout') ?>

<?= $this->section('content') ?>
<div class="container py-4">
    <div class="row g-4 g-lg-5">
        <div class="col-lg-8">
            <article class="article" itemscope itemtype="https://schema.org/NewsArticle">
                <?php if (! empty($news['kicker'])): ?>
                    <?php $tone = kicker_tone($news['kicker'] ?? ''); ?>
                    <span class="kicker kicker--bar article__kicker<?= $tone !== '' ? ' kicker--' . $tone : '' ?>">
                        <?= esc($news['kicker'], 'raw') ?>
                    </span>
                <?php endif; ?>

                <h1 class="article__title" itemprop="headline"><?= esc($news['title'], 'raw') ?></h1>

                <?php if (! empty($news['subtitle'])): ?>
                    <p class="article__standfirst" itemprop="alternativeHeadline description"><?= esc($news['subtitle'], 'raw') ?></p>
                <?php endif; ?>

                <div class="article__byline">
                    <?php if (! empty($news['reporterRole'])): ?>
                        <strong><?= esc($news['reporterRole'], 'raw') ?></strong>
                        <span class="sep">|</span>
                    <?php endif; ?>

                    <?php if (! empty($news['dateline'])): ?>
                        <span><?= esc($news['dateline'], 'raw') ?></span>
                        <span class="sep">|</span>
                    <?php endif; ?>

                    <time datetime="<?= $publishedIso ?>" itemprop="datePublished">
                        <?= esc(format_bangla_date($news['published_at'], false, true), 'raw') ?>
                    </time>

                    <?php if ($readTime !== ''): ?>
                        <span class="sep">|</span>
                        <span><?= esc($readTime, 'raw') ?></span>
                    <?php endif; ?>

                    <div class="share ms-auto">
                        <button class="share__btn share__btn--native" type="button" id="nativeShareBtn" title="শেয়ার করুন" hidden><i class="fas fa-share-nodes"></i><span>শেয়ার</span></button>
                        <a class="share__btn" target="_blank" rel="noopener" title="ফেসবুকে শেয়ার"
                           href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>"><i class="fab fa-facebook-f"></i></a>
                        <a class="share__btn" target="_blank" rel="noopener" title="এক্স-এ শেয়ার"
                           href="https://twitter.com/intent/tweet?url=<?= $shareUrl ?>&text=<?= $shareTitle ?>"><i class="fa-brands fa-x-twitter"></i></a>
                        <a class="share__btn" target="_blank" rel="noopener" title="হোয়াটসঅ্যাপে শেয়ার"
                           href="https://wa.me/?text=<?= $shareTitle ?>%20<?= $shareUrl ?>"><i class="fab fa-whatsapp"></i></a>
                        <button class="share__btn" type="button" id="copyLinkBtn" title="লিংক কপি করুন"><i class="fas fa-link"></i></button>
                        <button class="share__btn share__btn--print" type="button" onclick="window.print()" title="প্রিন্ট করুন"><i class="fas fa-print"></i></button>
                    </div>
                </div>

                <?php if (! empty($news['image_url'])): ?>
                    <figure class="article__figure">
                        <img src="<?= esc(get_image_url($news['image_url']), 'attr') ?>"
                             alt="<?= esc($news['image_alt_text'] ?? $news['title'], 'attr') ?>"
                             itemprop="image">
                        <?php if (! empty($news['image_caption'])): ?>
                            <figcaption>ছবি: <?= esc($news['image_caption'], 'raw') ?></figcaption>
                        <?php endif; ?>
                    </figure>
                <?php endif; ?>

                <?php $points = key_points($news['lead_text'] ?? null); ?>
                <?php if (count($points) >= 2): ?>
                    <aside class="key-points" aria-labelledby="key-points-title">
                        <h2 class="key-points__title" id="key-points-title">এক নজরে</h2>
                        <ul class="key-points__list">
                            <?php foreach ($points as $point): ?>
                                <li><?= esc($point) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </aside>
                <?php elseif (count($points) === 1): ?>
                    <p class="article__standfirst"><?= esc($points[0], 'raw') ?></p>
                <?php endif; ?>

                <div class="prose" itemprop="articleBody">
                    <?= render_article_body($news['content']) ?>
                </div>

                <script>
                    // View-count beacon: the page itself is cached, so counting happens here.
                    (function () {
                        var u = '/news/view/<?= (int) $news['id'] ?>';
                        if (navigator.sendBeacon) { navigator.sendBeacon(u); }
                        else { fetch(u, { method: 'POST', keepalive: true, credentials: 'same-origin' }).catch(function () {}); }
                    })();
                </script>

                <?php if (! empty($news['source'])): ?>
                    <p class="story__meta mt-4 pt-3" style="border-top:1px solid var(--rule);">
                        সূত্র:
                        <?php if (! empty($news['source_url'])): ?>
                            <a href="<?= esc($news['source_url'], 'attr') ?>" target="_blank" rel="noopener nofollow"><?= esc($news['source'], 'raw') ?></a>
                        <?php else: ?>
                            <?= esc($news['source'], 'raw') ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </article>

            <?php if (! empty($readNext)): ?>
                <section class="read-next mt-5">
                    <div class="section-head">
                        <h2 class="section-head__title">আরও পড়ুন<span class="dot"></span></h2>
                    </div>
                    <div class="row g-4 grid-ruled">
                        <?php foreach ($readNext as $item): ?>
                            <div class="col-md-3 col-sm-6">
                                <?= view('public/widgets/news_card_widget', [
                                    'news'     => $item,
                                    'size'     => 'compact',
                                    'showDate' => true,
                                    'showLead' => false,
                                ]) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <aside class="col-lg-4 rail">
            <div class="rail-module">
                <?= view('public/widgets/prayer_times_widget') ?>
            </div>

            <?php if (! empty($railList)): ?>
                <div class="rail-module">
                    <div class="rail-head">সর্বশেষ সংবাদ</div>
                    <?php foreach ($railList as $item): ?>
                        <?= view('public/widgets/single_news_widget', ['news' => $item]) ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (! empty($categories)): ?>
                <div class="rail-module">
                    <div class="rail-head">বিভাগ</div>
                    <div class="chips">
                        <?php foreach (menu_categories($categories) as $cat): ?>
                            <a class="chip" href="/section/<?= esc($cat['slug']) ?>"><?= esc($cat['name'], 'raw') ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </aside>
    </div>
</div>

<script>
// The phone's own share sheet: Messenger, WhatsApp, Telegram, SMS and the rest.
(function () {
    var btn = document.getElementById('nativeShareBtn');
    if (!btn || !navigator.share) return;
    btn.hidden = false;
    btn.addEventListener('click', function () {
        navigator.share({
            title: <?= json_encode($news['title'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
            url: <?= json_encode(current_url(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>
        }).catch(function () {}); // closed without sharing
    });
})();
document.getElementById('copyLinkBtn')?.addEventListener('click', function () {
    var btn = this;
    navigator.clipboard.writeText(window.location.href).then(function () {
        btn.innerHTML = '<i class="fas fa-check"></i>';
        setTimeout(function () { btn.innerHTML = '<i class="fas fa-link"></i>'; }, 1600);
    });
});
</script>
<?= $this->endSection() ?>
<?php
// Locals do not reach the layout; hand them over after the content so widgets never see them.
$this->setData(compact('customScripts', 'og_article'));
?>
