<?php
$title = 'যোগাযোগ - বারিন্দ পোস্ট';
$meta_description = 'বারিন্দ পোস্টের (Barind Post) সম্পাদক ও বার্তা বিভাগের সঙ্গে যোগাযোগের ঠিকানা, ফোন ও ইমেইল। সংবাদ, মতামত বা সংশোধনের অনুরোধ পাঠান।';
$publisher = config('SiteInfo');
?>

<?= $this->extend('public/layout') ?>

<?= $this->section('content') ?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h1 class="h3 mb-0">যোগাযোগ করুন</h1>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <h3 class="h5 text-danger mb-3">আমাদের সাথে যোগাযোগ</h3>
                            <?php if ($publisher->editorName !== ''): ?>
                            <div class="mb-3">
                                <i class="fas fa-user-tie text-danger me-2"></i>
                                <strong><?= $publisher->publisherName === '' ? 'সম্পাদক ও প্রকাশক' : 'সম্পাদক' ?>:</strong><br>
                                <?= esc($publisher->editorName) ?>
                                <?php if ($publisher->publisherName !== ''): ?>
                                    <br><strong>প্রকাশক:</strong> <?= esc($publisher->publisherName) ?>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <i class="fas fa-map-marker-alt text-danger me-2"></i>
                                <strong>ঠিকানা:</strong><br>
                                <?= esc($publisher->address) ?>
                            </div>
                            <?php if ($publisher->phone !== ''): ?>
                            <div class="mb-3">
                                <i class="fas fa-phone text-danger me-2"></i>
                                <strong>ফোন:</strong><br>
                                <a href="tel:<?= esc(preg_replace('/[^0-9+]/', '', $publisher->phone), 'attr') ?>"><?= esc($publisher->phone) ?></a>
                            </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <i class="fas fa-envelope text-danger me-2"></i>
                                <strong>ইমেইল:</strong><br>
                                সম্পাদক: <a href="mailto:<?= esc($publisher->email, 'attr') ?>"><?= esc($publisher->email) ?></a><br>
                                বার্তা বিভাগ: <a href="mailto:<?= esc($publisher->newsEmail, 'attr') ?>"><?= esc($publisher->newsEmail) ?></a>
                            </div>
                            <?php if ($publisher->registration !== ''): ?>
                            <div class="mb-3">
                                <i class="fas fa-id-card text-danger me-2"></i>
                                <?= esc($publisher->registration) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6 mb-4">
                            <h3 class="h5 text-danger mb-3">সামাজিক যোগাযোগ</h3>
                            <?php foreach ($publisher->socialLinks() as $social): ?>
                            <div class="mb-2">
                                <a href="<?= esc($social['url'], 'attr') ?>" target="_blank" rel="noopener" class="text-decoration-none">
                                    <i class="<?= esc($social['icon'], 'attr') ?> text-danger me-2"></i>
                                    <?= esc($social['label']) ?>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="mb-4">
                        <h3 class="h5 text-danger mb-3">যোগাযোগ ফর্ম</h3>
                        <form id="contactForm" action="/contact" method="POST"><?= csrf_field() ?>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="name" class="form-label">নাম *</label>
                                    <input type="text" class="form-control" id="name" name="name" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">ইমেইল *</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="phone" class="form-label">ফোন নম্বর</label>
                                <input type="tel" class="form-control" id="phone" name="phone">
                            </div>
                            <div class="mb-3">
                                <label for="subject" class="form-label">বিষয় *</label>
                                <select class="form-select" id="subject" name="subject" required>
                                    <option value="">বিষয় নির্বাচন করুন</option>
                                    <option value="general">সাধারণ প্রশ্ন</option>
                                    <option value="news">সংবাদ সম্পর্কিত</option>
                                    <option value="advertising">বিজ্ঞাপন</option>
                                    <option value="technical">টেকনিক্যাল সমস্যা</option>
                                    <option value="feedback">মতামত</option>
                                    <option value="other">অন্যান্য</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="message" class="form-label">বার্তা *</label>
                                <textarea class="form-control" id="message" name="message" rows="5" required placeholder="আপনার বার্তা লিখুন..."></textarea>
                            </div>
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="newsletter" name="newsletter">
                                    <label class="form-check-label" for="newsletter">
                                        নিউজলেটার সাবস্ক্রাইব করতে চাই
                                    </label>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-danger" id="submitBtn">
                                <i class="fas fa-paper-plane me-2"></i>
                                <span id="submitText">বার্তা পাঠান</span>
                                <span id="submitSpinner" class="spinner-border spinner-border-sm ms-2 d-none" role="status"></span>
                            </button>
                        </form>
                        
                        <!-- Alert for form response -->
                        <div id="formAlert" class="alert mt-3 d-none"></div>
                    </div>

                    <hr class="my-4">

                    <div class="mb-4">
                        <h3 class="h5 text-danger mb-3">অন্যান্য যোগাযোগ</h3>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <h6 class="text-danger">বিজ্ঞাপন বিভাগ</h6>
                                <p class="small mb-1">বিজ্ঞাপন দিতে চাইলে</p>
                                <p class="small mb-1"><strong>ইমেইল:</strong> <?= esc($publisher->email) ?></p>
                            </div>
                            <div class="col-md-6 mb-3">
                                <h6 class="text-danger">সম্পাদকীয় বিভাগ</h6>
                                <p class="small mb-1">সংবাদ পাঠাতে চাইলে</p>
                                <p class="small mb-1"><strong>ইমেইল:</strong> <?= esc($publisher->newsEmail) ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>দ্রষ্টব্য:</strong> আমরা ২৪ ঘণ্টার মধ্যে আপনার বার্তার উত্তর দেবার চেষ্টা করব।
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const contactForm = document.getElementById('contactForm');
    const submitBtn = document.getElementById('submitBtn');
    const submitText = document.getElementById('submitText');
    const submitSpinner = document.getElementById('submitSpinner');
    const formAlert = document.getElementById('formAlert');

    contactForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Show loading state
        submitBtn.disabled = true;
        submitText.textContent = 'পাঠানো হচ্ছে...';
        submitSpinner.classList.remove('d-none');
        
        // Hide any previous alerts
        formAlert.classList.add('d-none');
        
        // Get form data
        const formData = new FormData(contactForm);
        
        // Send AJAX request
        fetch('/contact', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            // Reset button state
            submitBtn.disabled = false;
            submitText.textContent = 'বার্তা পাঠান';
            submitSpinner.classList.add('d-none');
            
            // Show response message
            formAlert.classList.remove('d-none');
            formAlert.className = `alert mt-3 ${data.success ? 'alert-success' : 'alert-danger'}`;
            formAlert.innerHTML = `
                <i class="fas ${data.success ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
                ${data.message}
            `;
            
            // If successful, reset form
            if (data.success) {
                contactForm.reset();
                
                // Scroll to alert
                formAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        })
        .catch(error => {
            // Reset button state
            submitBtn.disabled = false;
            submitText.textContent = 'বার্তা পাঠান';
            submitSpinner.classList.add('d-none');
            
            // Show error message
            formAlert.classList.remove('d-none');
            formAlert.className = 'alert alert-danger mt-3';
            formAlert.innerHTML = `
                <i class="fas fa-exclamation-circle me-2"></i>
                নেটওয়ার্ক সমস্যা। অনুগ্রহ করে আবার চেষ্টা করুন।
            `;
            
            console.error('Error:', error);
        });
    });
});
</script>

<?= $this->endSection() ?>
<?php
// Locals do not reach the layout; hand them over after the content so widgets never see them.
$this->setData(compact('title', 'meta_description'));
?>
