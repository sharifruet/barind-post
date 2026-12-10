<?php
/**
 * Breaking bar, masthead, primary navigation and the latest-headlines strip.
 * Breaking and strip data come from site_ticker(); their behaviour is in
 * public/assets/js/site.js.
 * $categories is supplied by every public controller action.
 */
$sportsNavEvents = [];
try {
    $db = \Config\Database::connect();
    if ($db->tableExists('sports_events')) {
        helper('sports_event');
        $sportsNavEvents = model('App\Models\SportsEventModel')->getActiveNavEvents();
    }
} catch (\Throwable $e) {
    $sportsNavEvents = [];
}

$navCategories     = [];
$specialCategories = [];
foreach (menu_categories($categories ?? []) as $cat) {
    if (! empty($cat['isSpecial'])) {
        $specialCategories[] = $cat;
    } else {
        $navCategories[] = $cat;
    }
}

// Highlight the section currently being viewed.
$activeSlug = $category['slug'] ?? null;
?>
<?php
$ticker     = site_ticker();
$breaking   = $ticker['breaking'];
$stripItems = array_values(array_filter($ticker['latest'], static fn (array $r): bool => (int) $r['id'] !== (int) ($breaking['id'] ?? 0)));
?>
<?php if ($breaking): ?>
<div class="brk" id="brk" data-id="<?= (int) $breaking['id'] ?>" role="region" aria-label="ব্রেকিং নিউজ" data-nosnippet>
    <div class="container brk__inner">
        <span class="brk__pulse" aria-hidden="true"></span>
        <span class="brk__label">ব্রেকিং</span>
        <time datetime="<?= esc($breaking['published_at'], 'attr') ?>"><?= esc(wire_time($breaking['published_at'])) ?></time>
        <a class="brk__headline" href="/news/<?= esc(rawurlencode($breaking['slug']), 'attr') ?>"><?= esc($breaking['title']) ?></a>
        <span class="brk__tools">
            <button type="button" class="iconbtn" data-brk-pin aria-pressed="false" aria-label="উপরে আটকে রাখুন" title="উপরে আটকে রাখুন"><i class="fas fa-thumbtack"></i></button>
            <button type="button" class="iconbtn" data-brk-close aria-label="বন্ধ করুন" title="বন্ধ করুন"><i class="fas fa-xmark"></i></button>
        </span>
    </div>
</div>
<script>
// Hide a breaking story this reader already closed before it paints (site.js handles the buttons).
(function () { var b = document.getElementById('brk'); try { if (localStorage.getItem('bp-brk-closed') === b.dataset.id) b.hidden = true; } catch (e) {} })();
</script>
<?php endif; ?>

<header class="masthead">
    <div class="container">
        <div class="masthead__inner" data-nosnippet>
            <p class="masthead__date"><?= esc(format_bangla_date(date('Y-m-d'), true), 'raw') ?></p>

            <a class="masthead__brand" href="/">
                <img class="masthead__logo" src="<?= base_url('public/logo.png') ?>" alt="">
                <span>
                    <span class="masthead__name">বারিন্দ পোস্ট</span>
                    <span class="masthead__tagline">গোদাগাড়ী · রাজশাহী</span>
                </span>
            </a>

            <div class="masthead__tools">
                <form class="searchbox" method="get" action="/search" role="search">
                    <input type="search" name="q" placeholder="সংবাদ খুঁজুন…" aria-label="সংবাদ খুঁজুন" value="<?= esc($query ?? '', 'attr') ?>">
                    <button type="submit" aria-label="খুঁজুন"><i class="fas fa-search"></i></button>
                </form>
                <a class="iconbtn masthead__search-link" href="/search" aria-label="খুঁজুন"><i class="fas fa-search"></i></a>
                <button type="button" class="iconbtn" data-theme-toggle aria-pressed="false" aria-label="রাতের মোড"><i class="fas fa-moon"></i></button>
            </div>
        </div>
    </div>
</header>

<nav class="mainnav" id="mainnav">
    <div class="container">
        <div class="mainnav__inner" id="mainnavInner" data-nosnippet>
            <a class="mainnav__link mainnav__home" href="/" aria-label="প্রচ্ছদ"><i class="fas fa-home"></i></a>

            <?php foreach ($navCategories as $cat): ?>
                <a class="mainnav__link js-nav-item <?= $activeSlug === $cat['slug'] ? 'is-active' : '' ?>"
                   href="/section/<?= esc($cat['slug']) ?>"><?= esc($cat['name'], 'raw') ?></a>
            <?php endforeach; ?>

            <?php foreach ($sportsNavEvents as $se): ?>
                <a class="mainnav__link mainnav__special js-nav-item" href="<?= esc(sports_event_url($se)) ?>">
                    <i class="fas fa-trophy me-1"></i><?= esc($se['title_bn'], 'raw') ?>
                </a>
            <?php endforeach; ?>

            <?php foreach ($specialCategories as $cat): ?>
                <a class="mainnav__link mainnav__special js-nav-item <?= $activeSlug === $cat['slug'] ? 'is-active' : '' ?>"
                   href="/section/<?= esc($cat['slug']) ?>"><?= esc($cat['name'], 'raw') ?></a>
            <?php endforeach; ?>

            <div class="dropdown mainnav__more" id="navMore" hidden>
                <button class="mainnav__link dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    আরও
                </button>
                <ul class="dropdown-menu dropdown-menu-end" id="navMoreMenu"></ul>
            </div>
        </div>
    </div>
</nav>

<?php if ($stripItems !== []): ?>
<div class="strip" id="strip" role="region" aria-label="সর্বশেষ শিরোনাম" data-nosnippet>
    <div class="container strip__inner">
        <span class="strip__label"><span class="strip__dot" aria-hidden="true"></span>সর্বশেষ</span>
        <div class="strip__viewport">
            <?php foreach ($stripItems as $i => $item): ?>
                <a class="strip__item<?= $i === 0 ? ' is-on' : '' ?>" href="/news/<?= esc(rawurlencode($item['slug']), 'attr') ?>"<?= $i === 0 ? '' : ' tabindex="-1" aria-hidden="true"' ?>>
                    <time datetime="<?= esc($item['published_at'], 'attr') ?>"><?= esc(wire_time($item['published_at'])) ?></time>
                    <span><?= esc($item['title']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if (count($stripItems) > 1): ?>
            <div class="strip__controls">
                <button type="button" class="iconbtn" data-strip-prev aria-label="আগের শিরোনাম"><i class="fas fa-chevron-left"></i></button>
                <button type="button" class="iconbtn" data-strip-play aria-label="থামান"><i class="fas fa-pause"></i></button>
                <button type="button" class="iconbtn" data-strip-next aria-label="পরের শিরোনাম"><i class="fas fa-chevron-right"></i></button>
                <span class="strip__count" data-strip-count></span>
            </div>
            <span class="strip__progress" data-strip-progress></span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
/**
 * Collapse nav items that don't fit into an "আরও" dropdown.
 * Recomputed on resize; items are measured while visible so widths are real.
 */
(function () {
    var inner = document.getElementById('mainnavInner');
    var more = document.getElementById('navMore');
    var menu = document.getElementById('navMoreMenu');
    if (!inner || !more || !menu) return;

    var items = Array.prototype.slice.call(inner.querySelectorAll('.js-nav-item'));
    if (!items.length) return;

    function layout() {
        // Reveal everything, then hide what overflows.
        items.forEach(function (el) { el.hidden = false; });
        more.hidden = true;
        menu.innerHTML = '';

        // Small screens scroll horizontally instead of collapsing.
        if (window.matchMedia('(max-width: 767.98px)').matches) return;

        var available = inner.clientWidth - 90; // leave room for home + "আরও"
        var used = 0;
        var overflow = [];

        var home = inner.querySelector('.mainnav__home');
        if (home) used += home.offsetWidth;

        items.forEach(function (el) {
            used += el.offsetWidth;
            if (used > available) overflow.push(el);
        });

        if (!overflow.length) return;

        overflow.forEach(function (el) {
            el.hidden = true;
            var li = document.createElement('li');
            var a = document.createElement('a');
            a.className = 'dropdown-item';
            a.href = el.getAttribute('href');
            a.textContent = el.textContent.trim();
            li.appendChild(a);
            menu.appendChild(li);
        });

        more.hidden = false;
    }

    layout();
    window.addEventListener('resize', layout);
    window.addEventListener('load', layout);
})();
</script>
