<?php
/**
 * Front-page card: the story's photo when it has one, then kicker · section · time,
 * serif headline, standfirst, then the key points ("এক নজরে") with any beyond $points behind a toggle
 * (public/assets/js/site.js). Used for the lead, top stories, the long-read
 * Spotlight and the section bands on home.php.
 *
 * @param array  $news     News row (with kicker from the *WithKicker queries)
 * @param string $tier     lead | std | long
 * @param int    $points   key points shown before the toggle
 * @param array  $catIndex category_index($categories), for the section name
 */
if (empty($news)) {
    return;
}

$tier     = $tier ?? 'std';
$points   = $points ?? 2;
$catIndex = $catIndex ?? [];

$url      = '/news/' . rawurlencode($news['slug'] ?? '');
$section  = $catIndex[(int) ($news['category_id'] ?? 0)]['name'] ?? '';
$kicker   = trim((string) ($news['kicker'] ?? ''));
$tone     = kicker_tone($kicker);
$allPts   = key_points($news['lead_text'] ?? null);
// A single line is a legacy intro paragraph, not key points (see key_points()).
$allPts   = count($allPts) >= 2 ? $allPts : [];
$standfirst = $news['subtitle'] ?? '';
if ($standfirst === '' && $allPts === []) {
    $standfirst = story_excerpt($news, $tier === 'lead' ? 40 : 26);
}
$hidden   = max(0, count($allPts) - $points);
$hasImage = ! empty($news['image_url']);
$tag      = $tier === 'lead' ? 'h2' : 'h3';
?>
<article class="fc fc--<?= esc($tier, 'attr') ?><?= $hasImage ? ' fc--photo' : '' ?>">
    <?php if ($hasImage): ?>
        <a class="fc__media story__media" href="<?= esc($url, 'attr') ?>" tabindex="-1" aria-hidden="true">
            <img src="<?= esc(get_image_url($news['image_url']), 'attr') ?>" alt="<?= esc($news['image_alt_text'] ?? $news['title'] ?? '', 'attr') ?>"<?= $tier === 'lead' ? '' : ' loading="lazy"' ?>>
        </a>
    <?php endif; ?>

    <p class="fc__meta">
        <?php if ($kicker !== ''): ?>
            <span class="kicker<?= $tone !== '' ? ' kicker--' . $tone : '' ?>"><?= esc($kicker) ?></span>
        <?php endif; ?>
        <?php if ($section !== ''): ?><span class="fc__sec"><?= esc($section) ?></span><?php endif; ?>
        <?php if (! empty($news['published_at'])): ?>
            <time datetime="<?= esc($news['published_at'], 'attr') ?>"><?= esc(wire_time($news['published_at'])) ?></time>
        <?php endif; ?>
    </p>

    <<?= $tag ?> class="fc__title"><a href="<?= esc($url, 'attr') ?>"><?= esc($news['title'] ?? '') ?></a></<?= $tag ?>>

    <?php if ($standfirst !== ''): ?>
        <p class="fc__sub"><?= esc($standfirst) ?></p>
    <?php endif; ?>

    <?php if ($allPts !== []): ?>
        <div class="kp">
            <p class="kp__head">এক নজরে</p>
            <ul class="kp__list">
                <?php foreach ($allPts as $i => $point): ?>
                    <li<?= $i >= $points ? ' class="kp__more-item" hidden' : '' ?>><?= esc($point) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($hidden > 0): ?>
                <button type="button" class="kp__toggle" aria-expanded="false" data-more="আরও <?= esc(bn_number($hidden)) ?>টি পয়েন্ট">আরও <?= esc(bn_number($hidden)) ?>টি পয়েন্ট</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</article>
