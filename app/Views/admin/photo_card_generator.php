<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<style>
    <?php foreach ($fonts as $file => $url): ?>
    @font-face {
        font-family: '<?= str_starts_with($file, 'NotoSerif') ? 'CardSerif' : 'CardSans' ?>';
        font-weight: <?= ['Regular' => 400, 'SemiBold' => 600, 'Bold' => 700, 'ExtraBold' => 800][preg_replace('/^.*-(\w+)\.ttf$/', '$1', $file)] ?>;
        font-display: block;
        src: url('<?= str_replace(["'", '\\', "\n", "\r"], '', $url) /* asset_url() output, not user input */ ?>') format('truetype');
    }
    <?php endforeach; ?>
</style>

<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1"><i class="fas fa-image me-2"></i>Photo Cards</h1>
        <p class="text-muted mb-0">Social cards for Facebook, Instagram and WhatsApp, drawn from the article. Bangla is shaped by your browser, so what you see is what you get.</p>
    </div>
</div>

<div class="pc">
    <div>
        <section class="pc__panel">
            <h2>Article <span class="pc__count" id="pcArticleCount"></span></h2>
            <div class="pc__list bengali-input" id="pcArticles" role="listbox" aria-label="Latest articles"></div>
            <nav class="pc__pager" id="pcPager" aria-label="Article pages"></nav>
            <div class="d-flex justify-content-between align-items-center mt-2">
                <a id="pcArticleLink" class="small" href="#" target="_blank" rel="noopener" hidden>Open article <i class="fas fa-external-link-alt fa-xs"></i></a>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="pcReset"><i class="fas fa-undo me-1"></i>Reset text</button>
            </div>
        </section>

        <section class="pc__panel">
            <h2>Template</h2>
            <div class="pc__choices" id="pcTemplates"></div>
            <h2 class="mt-3">Quote cards</h2>
            <div class="pc__choices" id="pcQuoteTemplates"></div>
            <div data-for="counter">
                <h2 class="mt-3">Divide the card</h2>
                <div class="pc__pills" id="pcSplits"></div>
            </div>
            <h2 class="mt-3" id="pcThemeHeading">Colours</h2>
            <div class="pc__pills" id="pcThemeRow">
                <button type="button" class="pc__pill" data-group="theme" data-value="dark">Dark</button>
                <button type="button" class="pc__pill" data-group="theme" data-value="light">Light</button>
                <button type="button" class="pc__pill" data-group="theme" data-value="red" id="pcThemeRed">Red</button>
            </div>
            <h2 class="mt-3">Format</h2>
            <div class="pc__pills" id="pcFormats"></div>
        </section>

        <section class="pc__panel">
            <h2>Text</h2>
            <p class="small text-muted mb-2">Put stars around words in the headline or a quote to colour them: <code>*এভাবে*</code></p>
            <label class="form-label small mb-1" for="pcTitle">Headline</label>
            <textarea class="form-control bengali-input" id="pcTitle" rows="3"></textarea>
            <label class="form-label small mb-1 mt-2" for="pcKicker">Section / kicker</label>
            <input type="text" class="form-control bengali-input" id="pcKicker">
            <div data-for="photo,text">
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <label class="form-label small mb-1" for="pcSubtitle">Standfirst</label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input" type="checkbox" id="pcShowSubtitle" checked> show</label>
                </div>
                <textarea class="form-control bengali-input" id="pcSubtitle" rows="2"></textarea>
            </div>
            <div data-for="text">
                <div class="d-flex justify-content-between align-items-center mt-2">
                    <label class="form-label small mb-1" for="pcPoints">Key points <span class="text-muted">(one per line)</span></label>
                    <label class="form-check form-check-inline small mb-1"><input class="form-check-input" type="checkbox" id="pcShowPoints" checked> show</label>
                </div>
                <textarea class="form-control bengali-input" id="pcPoints" rows="4"></textarea>
            </div>
            <label class="form-check small mt-2" data-for="counter,remarks,reactions"><input class="form-check-input" type="checkbox" id="pcShowTitle" checked> Show the headline on the card</label>
            <label class="form-label small mb-1 mt-3" for="pcHeadlineScale">Headline / quote size</label>
            <input type="range" class="form-range" id="pcHeadlineScale" min="80" max="125" value="100">
        </section>

        <section class="pc__panel" data-for="quote,block,cutout,topline,shape,frame,counter,remarks,reactions" id="pcSpeakers">
            <?php foreach (['Speaker', 'Second speaker', 'Third speaker'] as $i => $heading): ?>
            <div class="pc__speaker" data-speaker="<?= $i ?>">
                <h2 data-role="heading"><?= $heading ?></h2>
                <div data-role="label-row" hidden>
                    <label class="form-label small mb-1" for="pcLabel<?= $i ?>">Label</label>
                    <input type="text" class="form-control form-control-sm bengali-input mb-2" id="pcLabel<?= $i ?>" data-field="label" maxlength="30">
                </div>
                <div data-role="quote-row">
                    <label class="form-label small mb-1" for="pcQuote<?= $i ?>">Quote <span class="text-muted">(their exact words; the card adds the quotation marks)</span></label>
                    <textarea class="form-control bengali-input" id="pcQuote<?= $i ?>" data-field="quote" rows="3"></textarea>
                </div>
                <?php if ($i === 0): ?>
                <div data-for="remarks">
                    <label class="form-label small mb-1" for="pcRemarks">Statements <span class="text-muted">(one per line, up to four)</span></label>
                    <textarea class="form-control bengali-input" id="pcRemarks" rows="5"></textarea>
                </div>
                <?php endif; ?>
                <div class="pc__speaker-row">
                    <img class="pc__face" data-role="face" alt="" hidden>
                    <span class="pc__face pc__face--empty" data-role="no-face"><i class="fas fa-user"></i></span>
                    <div class="flex-grow-1">
                        <input type="text" class="form-control form-control-sm bengali-input" data-field="name" placeholder="Name" aria-label="Name" maxlength="150">
                        <input type="text" class="form-control form-control-sm bengali-input mt-1" data-field="title" placeholder="Title / position" aria-label="Title or position" maxlength="200">
                    </div>
                </div>
                <div class="pc__pills mt-2">
                    <button type="button" class="pc__pill" data-act="choose"><i class="fas fa-users me-1"></i>Choose photo</button>
                    <label class="pc__pill mb-0"><i class="fas fa-upload me-1"></i>Upload<input type="file" class="visually-hidden" accept="image/*" data-role="file"></label>
                    <button type="button" class="pc__pill" data-act="article">Article photo</button>
                    <button type="button" class="pc__pill" data-act="clear" hidden>Remove</button>
                </div>
                <div class="pc__crop" data-role="crop" hidden>
                    <label class="small">Left ↔ right<input type="range" class="form-range" data-crop="focalX" min="0" max="100"></label>
                    <label class="small">Top ↔ bottom<input type="range" class="form-range" data-crop="focalY" min="0" max="100"></label>
                    <label class="small">Zoom<input type="range" class="form-range" data-crop="zoom" min="100" max="300"></label>
                </div>
            </div>
            <?php endforeach; ?>
            <label class="form-check small mt-3 mb-0"><input class="form-check-input" type="checkbox" id="pcRemember" checked> Keep new people for future quote cards <span class="text-muted">(saved when you download, save or post the card)</span></label>
        </section>

        <section class="pc__panel" data-for="photo,panel,quote">
            <h2 id="pcPhotoHeading">Photo</h2>
            <div class="pc__pills">
                <button type="button" class="pc__pill" data-group="photo" data-value="article" id="pcPhotoArticle" disabled>Article photo</button>
                <button type="button" class="pc__pill" data-group="photo" data-value="upload" id="pcPhotoUpload" disabled>Uploaded</button>
                <button type="button" class="pc__pill" data-group="photo" data-value="none">None</button>
            </div>
            <input type="file" class="form-control form-control-sm mt-2" id="pcUpload" accept="image/*">
            <p class="small text-muted mt-1 mb-0" id="pcPhotoNote"></p>
            <div data-for="panel,quote">
                <label class="form-label small mb-1 mt-2" for="pcFocal">Crop position (top ↔ bottom)</label>
                <input type="range" class="form-range" id="pcFocal" min="0" max="100" value="50">
            </div>
            <div data-for="quote">
                <label class="form-label small mb-1" for="pcDarken">Darken for legibility</label>
                <input type="range" class="form-range" id="pcDarken" min="0" max="100" value="50">
            </div>
        </section>

        <section class="pc__panel">
            <h2>Options</h2>
            <label class="form-check small"><input class="form-check-input" type="checkbox" id="pcBreaking"> Breaking-news band</label>
            <div class="d-flex align-items-center gap-2" data-for="panel">
                <label class="form-check small mb-0 flex-shrink-0"><input class="form-check-input" type="checkbox" id="pcShowCta"> Pill under the headline</label>
                <input type="text" class="form-control form-control-sm bengali-input" id="pcCta" value="বিস্তারিত কমেন্টে" aria-label="Pill text" maxlength="40">
            </div>
            <label class="form-check small"><input class="form-check-input" type="checkbox" id="pcShowLogo" checked> Show logo</label>
        </section>
    </div>

    <div>
        <div class="pc__stage">
            <canvas id="pcCanvas" width="1200" height="630" aria-label="Card preview"></canvas>
        </div>
        <div class="pc__actions">
            <span class="small text-muted me-auto" id="pcFormatNote"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="pcDownloadPng"><i class="fas fa-download me-1"></i>PNG</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="pcDownloadJpg"><i class="fas fa-download me-1"></i>JPG</button>
            <label class="form-check form-check-inline small mb-0 ms-2"><input class="form-check-input" type="checkbox" id="pcShareImage" disabled> Use as this article's share image</label>
            <button type="button" class="btn btn-sm btn-accent" id="pcSave"><i class="fas fa-cloud-upload-alt me-1"></i>Save to site</button>
        </div>
        <p class="pc__note is-error" id="pcClipped" hidden></p>
        <p class="pc__note" id="pcNote" hidden></p>
        <p class="pc__note" id="pcKept" hidden></p>
        <div class="pc__result" id="pcResult" hidden>
            <i class="fas fa-link me-1"></i><a id="pcResultUrl" href="#" target="_blank" rel="noopener"></a>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-2" id="pcCopyUrl"><i class="fas fa-copy me-1"></i>Copy URL</button>
            <span class="badge text-bg-success ms-2" id="pcShareDone" hidden>share image</span>
        </div>

        <section class="pc__panel pc__fb">
            <h2><i class="fab fa-facebook-f me-1"></i>Post to Facebook</h2>
            <label class="form-label small mb-1" for="pcFbMessage">Message <span class="text-muted">(starts as the article's standfirst and key points)</span></label>
            <textarea class="form-control bengali-input" id="pcFbMessage" rows="5"></textarea>
            <p class="small text-muted mt-1 mb-2">The article link is added on its own line at the end: <span class="pc__fb-link" id="pcFbLink"></span></p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-primary" id="pcFbPost"<?= $facebook['configured'] ? '' : ' disabled' ?>><i class="fab fa-facebook-f me-1"></i>Post card to the Facebook page</button>
                <a class="small" id="pcFbResult" href="#" target="_blank" rel="noopener" hidden>View post <i class="fas fa-external-link-alt fa-xs"></i></a>
            </div>
            <?php if (! $facebook['configured']): ?>
            <p class="small text-muted mt-2 mb-0">Not set up yet: add <code>facebook.pageId</code> and <code>facebook.pageToken</code> (a Page access token with <code>pages_manage_posts</code>) to the server's <code>.env</code>.</p>
            <?php endif; ?>

            <hr class="my-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" id="pcFbShare"><i class="fas fa-share me-1"></i>Share to your timeline, a Page or a group</button>
            </div>
            <p class="small text-muted mt-2 mb-0">Saves this card as the article's share image, copies the message above (with the link) to your clipboard, and opens Facebook's Share dialog, where you choose your own timeline, a group, or a Page you manage. Paste the message there: Facebook does not let sites fill it in. The link preview shows the card at 1200×630, so the <em>Link share</em> format fits best.</p>
        </section>
    </div>
</div>

<dialog class="pc__picker" id="pcPicker" aria-labelledby="pcPickerTitle">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 mb-0" id="pcPickerTitle">Choose a photo</h2>
        <button type="button" class="btn-close" id="pcPickerClose" aria-label="Close"></button>
    </div>
    <div class="pc__pills mb-2">
        <button type="button" class="pc__pill" data-group="picker" data-value="people">Quoted people</button>
        <button type="button" class="pc__pill" data-group="picker" data-value="images">Site images</button>
    </div>
    <input type="search" class="form-control form-control-sm bengali-input" id="pcPickerSearch" placeholder="Search" aria-label="Search">
    <p class="small text-muted my-2" id="pcPickerNote" aria-live="polite"></p>
    <div class="pc__faces" id="pcPickerGrid"></div>
</dialog>

<script type="application/json" id="pc-config"><?= json_encode(['articles' => $articles, 'brand' => $brand, 'saveUrl' => $saveUrl, 'speakersUrl' => $speakersUrl, 'speakersReady' => $speakersReady, 'imagesUrl' => $imagesUrl, 'facebook' => $facebook], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= asset_url('assets/js/photo-card-admin.js') ?>"></script>

<?= $this->endSection() ?>
