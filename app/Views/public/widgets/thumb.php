<?php
/**
 * Small square photo beside a headline in the front page's lists (wire, most read,
 * in brief, section lists). Renders nothing for a story without a photo, so text
 * rows stay as they are. The `story__media` class lets the layout's image-error
 * handler collapse it if the file is gone.
 *
 * @param array $news
 */
if (empty($news['image_url'])) {
    return;
}
?>
<a class="thumb story__media" href="/news/<?= esc(rawurlencode($news['slug'] ?? ''), 'attr') ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc(get_image_url($news['image_url']), 'attr') ?>" alt="" loading="lazy"></a>
