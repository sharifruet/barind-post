<?php
$userRole   = session('user_role');
$isReporter = $userRole === 'reporter';
$title      = 'Dashboard';
?>

<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="page-header">
    <div>
        <div class="page-header__eyebrow">Newsroom</div>
        <h1 class="page-header__title">Welcome, <?= esc(session('user_name')) ?></h1>
        <p class="page-header__sub">
            <?= $isReporter
                ? 'You can create and edit your own articles as drafts; an editor reviews them before publication.'
                : 'Create, edit and publish articles for Barind Post.' ?>
        </p>
    </div>
    <div class="page-header__actions">
        <a href="/admin/news/create" class="btn btn-accent"><i class="fas fa-plus me-1"></i> New article</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4 col-md-6">
        <a class="tile" href="/admin/news">
            <div class="tile__icon"><i class="fas fa-newspaper"></i></div>
            <div class="tile__title">News</div>
            <p class="tile__text"><?= $isReporter ? 'Draft and edit your stories.' : 'Manage, review and publish every story.' ?></p>
            <span class="tile__go">Open <i class="fas fa-arrow-right ms-1"></i></span>
        </a>
    </div>

    <div class="col-lg-4 col-md-6">
        <a class="tile" href="/admin/prayer-times">
            <div class="tile__icon"><i class="fas fa-mosque"></i></div>
            <div class="tile__title">Prayer Times</div>
            <p class="tile__text">Fetch and manage prayer times for every city.</p>
            <span class="tile__go">Open <i class="fas fa-arrow-right ms-1"></i></span>
        </a>
    </div>

    <?php if (! $isReporter): ?>
        <div class="col-lg-4 col-md-6">
            <a class="tile" href="/admin/users">
                <div class="tile__icon"><i class="fas fa-users"></i></div>
                <div class="tile__title">Users</div>
                <p class="tile__text">Accounts, permissions and reporter roles.</p>
                <span class="tile__go">Open <i class="fas fa-arrow-right ms-1"></i></span>
            </a>
        </div>
        <div class="col-lg-4 col-md-6">
            <a class="tile" href="/admin/categories">
                <div class="tile__icon"><i class="fas fa-folder"></i></div>
                <div class="tile__title">Categories & Tags</div>
                <p class="tile__text">Organise the sections and tags stories are filed under.</p>
                <span class="tile__go">Open <i class="fas fa-arrow-right ms-1"></i></span>
            </a>
        </div>
        <div class="col-lg-4 col-md-6">
            <a class="tile" href="/admin/contacts">
                <div class="tile__icon"><i class="fas fa-envelope"></i></div>
                <div class="tile__title">Contact Messages</div>
                <p class="tile__text">Messages sent through the public contact form.</p>
                <span class="tile__go">Open <i class="fas fa-arrow-right ms-1"></i></span>
            </a>
        </div>
    <?php endif; ?>
</div>

<?php $peakViews = max(1, ...array_values($monthlyViews)); ?>
<section class="panel mt-3" aria-labelledby="monthlyViewsTitle">
    <div class="panel__head">
        <h2 class="panel__title" id="monthlyViewsTitle">Views per month</h2>
        <span class="panel__hint">All articles, last <?= count($monthlyViews) ?> months, latest first</span>
    </div>
    <div class="panel__body">
        <ol class="month-chart">
            <?php foreach ($monthlyViews as $month => $views): ?>
                <li class="month-chart__row">
                    <span class="month-chart__label">
                        <?= date('M Y', strtotime($month . '-01')) ?>
                        <?php if ($month === date('Y-m')): ?><small>so far</small><?php endif; ?>
                    </span>
                    <span class="month-chart__plot">
                        <span class="month-chart__bar" style="--share: <?= round($views / $peakViews, 4) ?>"></span>
                        <span class="month-chart__value"><?= number_format($views) ?></span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>

<?php if (($countryViews ?? null) !== null): ?>
<?php
    $countryTotal = array_sum(array_column($countryViews, 'views'));
    $countryTop   = array_slice($countryViews, 0, 10);
    $countryRest  = $countryTotal - array_sum(array_column($countryTop, 'views'));
?>
<section class="panel mt-3" aria-labelledby="countryViewsTitle">
    <div class="panel__head">
        <h2 class="panel__title" id="countryViewsTitle">Views by country</h2>
        <span class="panel__hint">All articles, last 30 days</span>
    </div>
    <div class="panel__body">
        <?php if ($countryTotal === 0): ?>
            <p class="mb-0">No views in the last 30 days.</p>
        <?php else: ?>
            <table class="table table-sm mb-2">
                <thead>
                    <tr><th scope="col">Country</th><th scope="col" class="text-end">Views</th><th scope="col" class="text-end">Share</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($countryTop as $row): ?>
                        <tr>
                            <td><?= $row['country'] === null ? 'Unknown' : esc(\Locale::getDisplayRegion('-' . $row['country'], 'en')) ?></td>
                            <td class="text-end"><?= number_format($row['views']) ?></td>
                            <td class="text-end"><?= number_format($row['views'] / $countryTotal * 100, 1) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($countryRest > 0): ?>
                        <tr>
                            <td>Other countries</td>
                            <td class="text-end"><?= number_format($countryRest) ?></td>
                            <td class="text-end"><?= number_format($countryRest / $countryTotal * 100, 1) ?>%</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p class="panel__hint mb-0">
            “Unknown” includes views counted before countries were recorded.
            <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>
        </p>
        <?php if ($userRole === 'admin' && ! is_file(config('Visitors')->geoFile)): ?>
            <p class="text-danger small mt-2 mb-0">The country file is missing, so new views have no country. Run <code>php spark geo:update</code>.</p>
        <?php endif; ?>
        <?php if ($userRole === 'admin' && config('Visitors')->hashKey === ''): ?>
            <p class="text-danger small mt-2 mb-0">Readers’ IP addresses are stored unhashed. Set <code>visitors.hashKey</code> in <code>.env</code>.</p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
<?= $this->endSection() ?>
