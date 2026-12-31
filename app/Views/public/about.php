<?php
$title = 'আমাদের সম্পর্কে - বারিন্দ পোস্ট';
$meta_description = 'বারিন্দ পোস্ট (Barind Post, barindpost.com) গোদাগাড়ী, রাজশাহী থেকে প্রকাশিত বরেন্দ্র অঞ্চলের অনলাইন সংবাদমাধ্যম। আমাদের লক্ষ্য, মূল্যবোধ, সংবাদ দল ও কার্যালয়ের তথ্য।';
$publisher = config('SiteInfo');
?>

<?= $this->extend('public/layout') ?>

<?= $this->section('content') ?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h1 class="h3 mb-0">বারিন্দ পোস্ট</h1>
                </div>
                <div class="card-body">
                    <div class="mb-4">
                        <p>বারিন্দ পোস্ট (barindpost.com) গোদাগাড়ী, রাজশাহী থেকে প্রকাশিত বরেন্দ্র অঞ্চলের একটি অনলাইন সংবাদমাধ্যম। ২০২৪ সালে প্রতিষ্ঠিত এই পোর্টালের মূল লক্ষ্য হল বরেন্দ্র অঞ্চলের মানুষের কাছে বিশ্বাসযোগ্য, সময়োপযোগী ও নিরপেক্ষ সংবাদ পৌঁছে দেওয়া।</p>
                        <p>আমরা বিশ্বাস করি যে সঠিক তথ্য মানুষের জীবন পরিবর্তন করতে পারে। তাই আমরা সর্বদা সত্যতা যাচাই করে, নিরপেক্ষ দৃষ্টিভঙ্গি নিয়ে সংবাদ প্রকাশ করি।</p>
                    </div>

                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">আমাদের লক্ষ্য</h2>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-bullseye text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">সঠিক তথ্য</h6>
                                        <p class="small text-muted">সময়োপযোগী ও সত্যতা যাচাইকৃত সংবাদ প্রদান</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-balance-scale text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">নিরপেক্ষতা</h6>
                                        <p class="small text-muted">রাজনৈতিক দল বা গোষ্ঠীর প্রতি পক্ষপাতহীন সংবাদ</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-users text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">জনগণের কণ্ঠস্বর</h6>
                                        <p class="small text-muted">স্থানীয় মানুষের সমস্যা ও সাফল্যের কথা তুলে ধরা</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-globe text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">ডিজিটাল বিপ্লব</h6>
                                        <p class="small text-muted">প্রযুক্তির মাধ্যমে সংবাদকে সহজলভ্য করা</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
<!--
                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">আমাদের কভারেজ এলাকা</h2>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="card border-danger h-100">
                                    <div class="card-body text-center">
                                        <i class="fas fa-map-marker-alt text-danger fa-2x mb-2"></i>
                                        <h5 class="card-title">রাজশাহী</h5>
                                        <p class="card-text small">রাজশাহী সিটি কর্পোরেশন ও আশপাশের এলাকা</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="card border-danger h-100">
                                    <div class="card-body text-center">
                                        <i class="fas fa-map-marker-alt text-danger fa-2x mb-2"></i>
                                        <h5 class="card-title">চাঁপাইনবাবগঞ্জ</h5>
                                        <p class="card-text small">চাঁপাইনবাবগঞ্জ জেলা ও উপজেলা</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="card border-danger h-100">
                                    <div class="card-body text-center">
                                        <i class="fas fa-map-marker-alt text-danger fa-2x mb-2"></i>
                                        <h5 class="card-title">নাটোর</h5>
                                        <p class="card-text small">নাটোর জেলা ও আশপাশের এলাকা</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
-->
                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">আমাদের সংবাদ বিভাগ</h2>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-flag text-danger me-2"></i>জাতীয়</span>
                                        <span class="badge bg-danger rounded-pill">প্রধান</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-landmark text-danger me-2"></i>রাজনীতি</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-chart-line text-danger me-2"></i>অর্থনীতি</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-globe text-danger me-2"></i>আন্তর্জাতিক</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                </ul>
                            </div>
                            <div class="col-md-6 mb-3">
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-futbol text-danger me-2"></i>খেলাধুলা</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-film text-danger me-2"></i>বিনোদন</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-graduation-cap text-danger me-2"></i>শিক্ষা</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-heartbeat text-danger me-2"></i>স্বাস্থ্য</span>
                                        <span class="badge bg-danger rounded-pill">নিয়মিত</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">আমাদের দল</h2>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <div class="card text-center h-100">
                                    <div class="card-body">
                                        <i class="fas fa-user-tie text-danger fa-3x mb-3"></i>
                                        <h5 class="card-title">সম্পাদক</h5>
                                        <p class="card-text small">অভিজ্ঞ সাংবাদিক যিনি সংবাদের মান নিশ্চিত করেন</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="card text-center h-100">
                                    <div class="card-body">
                                        <i class="fas fa-camera text-danger fa-3x mb-3"></i>
                                        <h5 class="card-title">ফটোগ্রাফার</h5>
                                        <p class="card-text small">দক্ষ ফটোগ্রাফার যারা ঘটনার ছবি তুলে ধরেন</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-3">
                                <div class="card text-center h-100">
                                    <div class="card-body">
                                        <i class="fas fa-laptop text-danger fa-3x mb-3"></i>
                                        <h5 class="card-title">টেকনিক্যাল টিম</h5>
                                        <p class="card-text small">ওয়েবসাইট ও প্রযুক্তি পরিচালনা করেন</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">আমাদের মূল্যবোধ</h2>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-shield-alt text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">সততা</h6>
                                        <p class="small text-muted">সবসময় সত্য কথা বলি, ভুল তথ্য প্রকাশ করি না</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-handshake text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">বিশ্বাসযোগ্যতা</h6>
                                        <p class="small text-muted">পাঠকদের বিশ্বাস অর্জন আমাদের প্রধান লক্ষ্য</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-clock text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">সময়ানুবর্তিতা</h6>
                                        <p class="small text-muted">সময়মতো সংবাদ প্রকাশ করি</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="d-flex align-items-start">
                                    <i class="fas fa-heart text-danger fa-lg me-3 mt-1"></i>
                                    <div>
                                        <h6 class="fw-bold">মানবিকতা</h6>
                                        <p class="small text-muted">মানুষের কল্যাণে কাজ করি</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <h2 class="h4 text-danger mb-3">যোগাযোগ</h2>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-body">
                                        <h6 class="text-danger">প্রকাশনা তথ্য</h6>
                                        <?php if ($publisher->editorName !== ''): ?>
                                            <p class="mb-1"><strong><?= $publisher->publisherName === '' ? 'সম্পাদক ও প্রকাশক' : 'সম্পাদক' ?>:</strong> <?= esc($publisher->editorName) ?></p>
                                        <?php endif; ?>
                                        <?php if ($publisher->publisherName !== ''): ?>
                                            <p class="mb-1"><strong>প্রকাশক:</strong> <?= esc($publisher->publisherName) ?></p>
                                        <?php endif; ?>
                                        <p class="mb-1"><strong>ঠিকানা:</strong> <?= esc($publisher->address) ?></p>
                                        <?php if ($publisher->phone !== ''): ?>
                                            <p class="mb-1"><strong>ফোন:</strong> <?= esc($publisher->phone) ?></p>
                                        <?php endif; ?>
                                        <p class="mb-1"><strong>ইমেইল:</strong> সম্পাদক: <?= esc($publisher->email) ?><br>বার্তা বিভাগ: <?= esc($publisher->newsEmail) ?></p>
                                        <?php if ($publisher->registration !== ''): ?>
                                            <p class="mb-1"><?= esc($publisher->registration) ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <div class="card">
                                    <div class="card-body">
                                        <h6 class="text-danger">সামাজিক যোগাযোগ</h6>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php foreach ($publisher->socialLinks() as $social): ?>
                                                <a href="<?= esc($social['url'], 'attr') ?>" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm">
                                                    <i class="<?= esc($social['icon'], 'attr') ?>"></i> <?= esc($social['label']) ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>আমাদের সাথে যোগাযোগ:</strong> আপনার মতামত, পরামর্শ বা প্রশ্ন থাকলে আমাদের <a href="/contact" class="alert-link">যোগাযোগ</a> পৃষ্ঠায় জানাতে পারেন।
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?php
// Locals do not reach the layout; hand them over after the content so widgets never see them.
$this->setData(compact('title', 'meta_description'));
?>
