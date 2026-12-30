/**
 * Admin → Photo Cards page: wires the controls to the renderer (photo-card.js),
 * keeps a live preview on the canvas, and exports or saves the finished card.
 * Expects a <script type="application/json" id="pc-config"> with
 * { articles: {items, page, pages, total, url}, brand: {name, url, handle, logo}, saveUrl,
 *   speakersUrl, speakersReady, imagesUrl, facebook: {url, configured, page} } and the fonts
 * CardSerif / CardSans declared with @font-face on the page.
 */
import { renderCard, cardSize, FORMATS, TEMPLATES, COUNTER_LABELS, SPLITS, banglaDate, bareQuote } from './photo-card.js';

const cfg = JSON.parse(document.getElementById('pc-config').textContent);
const $ = (id) => document.getElementById(id);

const canvas = $('pcCanvas');
const ctx = canvas.getContext('2d');

const state = {
    articleId: null, template: 'photo', split: 'diagonal', theme: 'dark', format: 'link',
    title: '', kicker: '', subtitle: '', points: [], remarks: [], date: '',
    photoSource: 'none', focalY: 0.5, darken: 0.5,
    cta: '', breaking: false, showLogo: true, showSubtitle: true, showPoints: true, showTitle: true, headlineScale: 1,
};
let article = null;          // the picked article (an item from the picker page)
let listing = cfg.articles;  // the picker page on screen: {items, page, pages, total, url}
let logo = null;
let articlePhoto = null;
let uploadPhoto = null;
let photoMessage = '';
const hasRed = () => state.template === 'panel' || !!TEMPLATES[state.template].speakers;
let themeChosen = false;     // the editor clicked a theme
let formatChosen = '';       // the format the editor clicked, if any

/** The whole-photo format exists only for a Photo card with a photo, and is its default. */
function settleFormat() {
    const full = state.template === 'photo' && !!spec().photo;
    state.format = formatChosen || (full ? 'full' : 'link');
    if (state.format === 'full' && !full) state.format = 'link';
    document.querySelector('[data-group="format"][data-value="full"]').hidden = !full;
    select('format', state.format);
}

// The people on a quote card. `photo` is an Image; `savedId` is set once the person is in the
// saved list, `kept` when this page put them there (so a corrected name updates that entry).
const newSpeaker = () => ({ quote: '', name: '', title: '', label: '', photo: null, cutout: false, focalX: 50, focalY: 25, zoom: 100, savedId: 0, kept: '' });
let speakers = [newSpeaker(), newSpeaker(), newSpeaker()];

const loadImage = (src) => new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error(`Could not load ${src}`));
    img.src = src;
});

async function loadFonts() {
    if (!document.fonts) return;
    const faces = ['700 24px CardSerif', '800 24px CardSerif', '400 24px CardSans', '600 24px CardSans', '700 24px CardSans'];
    await Promise.all(faces.map((f) => document.fonts.load(f).catch(() => null)));
}

/* ---------------------------------------------------------------- preview */

function spec() {
    const photo = state.photoSource === 'upload' ? uploadPhoto : state.photoSource === 'article' ? articlePhoto : null;
    return {
        format: FORMATS[state.format], template: state.template, split: state.split,
        theme: state.theme === 'red' && !hasRed() ? 'dark' : state.theme,
        title: state.title, kicker: state.kicker, subtitle: state.subtitle, points: state.points,
        remarks: state.remarks, date: state.date, showTitle: state.showTitle,
        speakers: speakers.slice(0, TEMPLATES[state.template].speakers || 0).map((s) => ({
            quote: s.quote, name: s.name, title: s.title, label: s.label,
            photo: s.photo ? { image: s.photo, focalX: s.focalX / 100, focalY: s.focalY / 100, zoom: s.zoom / 100, cutout: s.cutout } : null,
        })),
        url: cfg.brand.url, handle: cfg.brand.handle, brandName: cfg.brand.name, logo,
        showLogo: state.showLogo, showSubtitle: state.showSubtitle, showPoints: state.showPoints,
        breaking: state.breaking, headlineScale: state.headlineScale, cta: state.cta,
        photo: photo ? { image: photo, focalY: state.focalY, darken: state.darken } : null,
    };
}

let frame = 0;
function draw() {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(render);
}

function render() {
    const s = spec();
    s.format = cardSize(ctx, s);
    if (canvas.width !== s.format.w || canvas.height !== s.format.h) {
        canvas.width = s.format.w;
        canvas.height = s.format.h;
    }
    const { clipped } = renderCard(ctx, s);
    $('pcClipped').hidden = !clipped.length;
    $('pcClipped').textContent = clipped.length
        ? `Too long for this format, cut with “…”: ${clipped.map((t) => `${t.slice(0, 40)}…`).join(' / ')}. Shorten it or pick a taller format, so nobody is misquoted.`
        : '';
    $('pcFormatNote').textContent = `${s.format.w} × ${s.format.h}`;
    if (refusal && missing() !== refusal) note('');
}

/** Link previews are cut to 1200×630, which would lose the text under a whole photo. */
function useShareFormat() {
    if (state.format !== 'full') return;
    formatChosen = 'link';
    settleFormat();
    render();
}

let refusal = '';   // what the card on show was refused for; draw() takes it down once fixed
function note(text, isError = false) {
    const el = $('pcNote');
    el.textContent = text;
    el.className = `pc__note${isError ? ' is-error' : ''}`;
    el.hidden = !text;
    refusal = isError && text.endsWith(missing()) ? missing() : '';
}

/* ---------------------------------------------------------------- controls */

function select(group, value) {
    document.querySelectorAll(`[data-group="${group}"]`).forEach((el) => {
        el.classList.toggle('is-selected', el.dataset.value === value);
        el.setAttribute('aria-pressed', el.dataset.value === value ? 'true' : 'false');
    });
}

function showFor() {
    settleFormat();
    document.querySelectorAll('[data-for]').forEach((el) => {
        el.hidden = !el.dataset.for.split(',').includes(state.template);
    });
    $('pcThemeRow').hidden = state.template === 'photo';
    $('pcThemeHeading').hidden = state.template === 'photo';
    $('pcThemeRed').hidden = !hasRed();
    select('theme', spec().theme);
    $('pcPhotoNote').textContent = photoMessage;
    $('pcPhotoHeading').textContent = state.template === 'quote' ? 'Background photo (dark and red themes)' : 'Photo';
    showSpeakers();
}

function readFields() {
    state.title = $('pcTitle').value.trim();
    state.kicker = $('pcKicker').value.trim();
    state.subtitle = $('pcSubtitle').value.trim();
    state.points = $('pcPoints').value.split('\n').map((p) => p.trim()).filter(Boolean);
    state.remarks = $('pcRemarks').value.split('\n').map((p) => p.trim()).filter(Boolean);
    state.showTitle = $('pcShowTitle').checked;
    state.showSubtitle = $('pcShowSubtitle').checked;
    state.showPoints = $('pcShowPoints').checked;
    state.cta = $('pcShowCta').checked ? $('pcCta').value.trim() : '';
    state.breaking = $('pcBreaking').checked;
    state.showLogo = $('pcShowLogo').checked;
    state.headlineScale = Number($('pcHeadlineScale').value) / 100;
    state.focalY = Number($('pcFocal').value) / 100;
    state.darken = Number($('pcDarken').value) / 100;
    draw();
}

async function useArticle(a) {
    article = a || null;
    state.articleId = a ? a.id : null;
    markSelected();
    $('pcTitle').value = a ? a.title : '';
    $('pcKicker').value = a ? a.category : '';
    $('pcSubtitle').value = a ? a.subtitle : '';
    $('pcPoints').value = a ? a.points.join('\n') : '';
    keptNote('');
    // Quotes start empty: the standfirst is our wording, not the speaker's.
    speakers = [newSpeaker(), newSpeaker(), newSpeaker()];
    $('pcRemarks').value = '';
    showSpeakers();
    state.date = a ? banglaDate(a.date) : banglaDate(new Date());
    $('pcShareImage').disabled = !a;
    $('pcShareImage').checked = false;
    $('pcArticleLink').hidden = !a;
    if (a) $('pcArticleLink').href = a.url;
    $('pcFbMessage').value = a ? facebookMessage(a) : '';
    $('pcFbLink').textContent = a ? a.url : '—';
    $('pcFbResult').hidden = true;
    $('pcFbPost').disabled = !cfg.facebook.configured || !a || a.status !== 'published';
    $('pcFbPost').title = a && a.status !== 'published' ? 'Publish the article first' : '';
    $('pcFbShare').disabled = !a || a.status !== 'published';
    $('pcFbShare').title = $('pcFbPost').title;

    articlePhoto = null;
    photoMessage = '';
    if (a && a.image) {
        try {
            const src = new URL(a.image, location.origin);
            if (src.origin !== location.origin) throw new Error('hosted on another site');
            articlePhoto = await loadImage(src.href);
            state.photoSource = 'article';
        } catch (e) {
            photoMessage = `The article photo could not be used (${e.message}).`;
            state.photoSource = uploadPhoto ? 'upload' : 'none';
        }
    } else {
        photoMessage = a ? 'This article has no photo.' : '';
        state.photoSource = uploadPhoto ? 'upload' : 'none';
    }
    $('pcPhotoArticle').disabled = !articlePhoto;
    document.querySelectorAll('[data-act="article"]').forEach((b) => { b.disabled = !articlePhoto; });
    select('photo', state.photoSource);
    showFor();
    readFields();
}

/* ---------------------------------------------------------------- speakers */

const speakerBox = (i) => document.querySelector(`[data-speaker="${i}"]`);

/** Puts the speakers' state into their form blocks and shows the blocks this template uses. */
function showSpeakers() {
    const { template } = state;
    const count = TEMPLATES[template].speakers || 0;
    speakers.forEach((s, i) => {
        const box = speakerBox(i);
        const part = (role) => box.querySelector(`[data-role="${role}"]`);
        box.hidden = i >= count;
        part('label-row').hidden = template !== 'counter';
        part('quote-row').hidden = template === 'remarks';
        box.querySelector('[data-field="label"]').placeholder = COUNTER_LABELS[i] || '';
        part('heading').textContent = template === 'counter'
            ? ['Statement', 'Counter statement'][i] || ''
            : template === 'reactions' ? `Person ${i + 1}${i === 2 ? ' (optional)' : ''}` : 'Speaker';
        for (const el of box.querySelectorAll('[data-field]')) {
            if (el !== document.activeElement) el.value = s[el.dataset.field];
        }
        for (const el of box.querySelectorAll('[data-crop]')) el.value = s[el.dataset.crop];
        part('face').hidden = !s.photo;
        part('no-face').hidden = !!s.photo;
        part('crop').hidden = !s.photo;
        box.querySelector('[data-act="clear"]').hidden = !s.photo;
        if (s.photo) part('face').src = s.photo.src;
    });
}

/** True when the image has a transparent background (a cut-out), judged on a small copy. */
function isCutout(img) {
    const c = document.createElement('canvas');
    c.width = c.height = 40;
    const x = c.getContext('2d');
    x.drawImage(img, 0, 0, 40, 40);
    const { data } = x.getImageData(0, 0, 40, 40);
    let clear = 0;
    for (let i = 3; i < data.length; i += 4) if (data[i] < 40) clear++;
    return clear > 1600 * 0.05;
}

function setSpeakerPhoto(s, photo, extra = {}) {
    Object.assign(s, { photo, cutout: !!photo && isCutout(photo), focalX: 50, focalY: 25, zoom: 100, savedId: 0, kept: '' }, extra);
    showSpeakers();
    draw();
}

/** What the card still needs before it may leave this page, or ''. */
function missing() {
    const { speakers: count = 0, needs = 0 } = TEMPLATES[state.template];
    const words = (s) => (state.template === 'remarks' ? state.remarks.map(bareQuote).some(Boolean) : !!bareQuote(s.quote));
    const used = speakers.slice(0, count).filter((s) => words(s) || s.name || s.photo);
    if (used.some((s) => !words(s))) return 'Type the quote for every person on the card.';
    // The plain quote card may go out unattributed, unless it shows someone's face.
    if (used.some((s) => !s.name && (needs || s.photo))) return 'Every quote needs the name of the person who said it.';
    if (used.length < needs) return needs === 1 ? 'Add the quote and the name of the person who said it.' : 'This card needs at least two people, each with a quote and a name.';
    return '';
}

/** The finished card as a file; refuses an incomplete quote card. */
async function exportCard(type, quality) {
    const problem = missing();
    if (problem) throw new Error(problem);
    const blob = await toBlob(type, quality);
    keepSpeakers();
    return blob;
}

/** Smaller copy of a photo for the saved list: JPEG, or PNG when it is a cut-out. */
function shrink(img, cutout) {
    const scale = Math.min(1, (cutout ? 1100 : 1400) / Math.max(img.naturalWidth, img.naturalHeight));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(img.naturalWidth * scale));
    c.height = Math.max(1, Math.round(img.naturalHeight * scale));
    const x = c.getContext('2d');
    x.drawImage(img, 0, 0, c.width, c.height);
    return new Promise((resolve, reject) => {
        c.toBlob((b) => (b ? resolve(b) : reject(new Error('the photo could not be converted'))), cutout ? 'image/png' : 'image/jpeg', 0.88);
    });
}

/** Outcome of keeping a person, apart from the export's own note so neither hides the other. */
function keptNote(text, isError = false) {
    const el = $('pcKept');
    el.textContent = text;
    el.className = `pc__note${isError ? ' is-error' : ''}`;
    el.hidden = !text;
}

/** Adds the card's new people to the saved list. Never holds up or fails the export itself. */
let keeping = Promise.resolve();
function keepSpeakers() {
    if (!$('pcRemember').checked || !peopleAvailable) return;
    const used = speakers.slice(0, TEMPLATES[state.template].speakers || 0).filter((s) => s.photo && s.name);
    keeping = keeping.then(async () => {
        const kept = [];
        const failed = [];
        for (const s of used) {
            const { photo } = s;
            const stamp = JSON.stringify([s.name, s.title, s.focalX, s.focalY, s.zoom]);
            if (s.savedId && (!s.kept || s.kept === stamp)) continue;   // picked from the list, or unchanged
            try {
                const body = new FormData();
                if (s.savedId) body.append('id', s.savedId);
                body.append('name', s.name);
                body.append('title', s.title);
                body.append('focal_x', s.focalX);
                body.append('focal_y', s.focalY);
                body.append('zoom', s.zoom);
                if (!s.savedId) body.append('photo', await shrink(photo, s.cutout), 'speaker');
                const person = await requestJson(cfg.speakersUrl, { method: 'POST', body });
                if (s.photo === photo) Object.assign(s, { savedId: person.id, kept: stamp });
                people = null;   // reload the list next time it opens
                kept.push(person.name);
            } catch (e) {
                failed.push(`${s.name} (${e.message})`);
            }
        }
        if (!kept.length && !failed.length) return;
        keptNote([
            kept.length ? `In Quoted people for your next card: ${kept.join(', ')}.` : '',
            failed.length ? `The card is fine, but these people could not be kept for later: ${failed.join(', ')}.` : '',
        ].filter(Boolean).join(' '), failed.length > 0);
    });
}

async function requestJson(url, options = {}) {
    const res = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.success === false) throw new Error(data.error || data.message || `HTTP ${res.status}`);
    return data;
}

/* ---- the "Choose photo" dialog: people from earlier quote cards, or the site's images */

let people = null;           // null = not loaded yet
let peopleAvailable = cfg.speakersReady;  // false until the quote_speakers table exists
let siteImages = null;
let pickerTab = 'people';
let pickerFor = null;        // the speaker being given a photo

async function openPicker(s) {
    pickerFor = s;
    $('pcPickerSearch').value = '';
    if (!$('pcPicker').open) $('pcPicker').showModal();
    await showPickerTab(pickerTab);
}

async function showPickerTab(tab) {
    pickerTab = tab;
    select('picker', tab);
    $('pcPickerGrid').replaceChildren();
    $('pcPickerNote').textContent = 'Loading…';
    try {
        if (tab === 'people' && !people) {
            await keeping;
            const data = await requestJson(cfg.speakersUrl);
            people = data.items;
            peopleAvailable = data.available;
        }
        if (tab === 'images' && !siteImages) {
            siteImages = (await requestJson(cfg.imagesUrl)).images
                .filter((i) => i.image_path && !/^https?:/i.test(i.image_path))
                .map((i) => ({ name: i.caption || i.alt_text || '', title: '', image: `/${i.image_path.replace(/^\/+/, '')}` }));
        }
        if (tab === pickerTab) renderPicker();
    } catch (e) {
        $('pcPickerNote').textContent = `Could not load the list: ${e.message}`;
    }
}

function renderPicker() {
    const mine = pickerTab === 'people';
    const all = (mine ? people : siteImages) || [];
    const words = $('pcPickerSearch').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const found = all.filter((p) => words.every((w) => `${p.name} ${p.title}`.toLowerCase().includes(w)));
    const grid = $('pcPickerGrid');
    grid.replaceChildren();
    for (const p of found.slice(0, 200)) {
        const cell = document.createElement('div');
        cell.className = 'pc__person';
        cell.innerHTML = '<button type="button" class="pc__person-pick"><img loading="lazy" alt=""><span></span><small></small></button>';
        cell.querySelector('img').src = p.image;
        if (mine) cell.querySelector('img').style.objectPosition = `${p.focal_x}% ${p.focal_y}%`;
        cell.querySelector('span').textContent = p.name;
        cell.querySelector('small').textContent = p.title;
        cell.querySelector('.pc__person-pick').addEventListener('click', () => pick(p, mine));
        if (mine) {
            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'pc__person-del';
            del.title = `Delete ${p.name}`;
            del.setAttribute('aria-label', del.title);
            del.innerHTML = '<i class="fas fa-trash"></i>';
            del.addEventListener('click', () => deletePerson(p));
            cell.appendChild(del);
        }
        grid.appendChild(cell);
    }
    $('pcPickerNote').textContent = mine && !peopleAvailable
        ? 'Saved people are not set up on this server yet (the quote_speakers migration is pending). Upload a photo or use Site images.'
        : !all.length
            ? (mine ? 'Nobody saved yet. People you upload are kept here after you download, save or post a card.' : 'No images on the site yet.')
            : !found.length ? 'Nothing matches.' : found.length > 200 ? `Showing 200 of ${found.length}; search to narrow it down.` : '';
}

async function pick(p, person) {
    const s = pickerFor;
    try {
        const photo = await loadImage(p.image);
        if (!speakers.includes(s)) return;   // another article was picked meanwhile
        $('pcPicker').close();
        // Focus is back on the form, so showSpeakers() may refresh the name fields.
        setSpeakerPhoto(s, photo, person
            ? { name: p.name, title: p.title, focalX: p.focal_x, focalY: p.focal_y, zoom: p.zoom, savedId: p.id }
            : {});
    } catch (e) {
        $('pcPickerNote').textContent = e.message;
    }
}

async function deletePerson(p) {
    if (!confirm(`Delete ${p.name} and the photo from the saved people? Cards already made are not affected.`)) return;
    try {
        await requestJson(`${cfg.speakersUrl}/delete/${p.id}`, { method: 'POST' });
        people = people.filter((x) => x.id !== p.id);
        for (const s of speakers) if (s.savedId === p.id) Object.assign(s, { savedId: 0, kept: '' });
        renderPicker();
    } catch (e) {
        $('pcPickerNote').textContent = `Could not delete: ${e.message}`;
    }
}

function wireSpeakers() {
    if (!peopleAvailable) {
        $('pcRemember').checked = false;
        $('pcRemember').disabled = true;
    }
    speakers.forEach((_, i) => {
        const box = speakerBox(i);
        for (const el of box.querySelectorAll('[data-field]')) {
            el.addEventListener('input', () => { speakers[i][el.dataset.field] = el.value.trim(); draw(); });
        }
        for (const el of box.querySelectorAll('[data-crop]')) {
            el.addEventListener('input', () => { speakers[i][el.dataset.crop] = Number(el.value); draw(); });
        }
        box.querySelector('[data-act="choose"]').addEventListener('click', () => openPicker(speakers[i]));
        box.querySelector('[data-act="article"]').addEventListener('click', () => articlePhoto && setSpeakerPhoto(speakers[i], articlePhoto));
        box.querySelector('[data-act="clear"]').addEventListener('click', () => setSpeakerPhoto(speakers[i], null));
        box.querySelector('[data-role="file"]').addEventListener('change', async (ev) => {
            const file = ev.target.files && ev.target.files[0];
            ev.target.value = '';   // so the same file can be picked again
            const s = speakers[i];
            if (!file) return;
            try {
                setSpeakerPhoto(s, await loadImage(URL.createObjectURL(file)));
            } catch {
                note('Could not read that image. Use a JPG, PNG or WebP file.', true);
            }
        });
    });
    $('pcPickerClose').addEventListener('click', () => $('pcPicker').close());
    $('pcPickerSearch').addEventListener('input', renderPicker);
}

/* ---------------------------------------------------------------- article picker */

function markSelected() {
    for (const el of $('pcArticles').querySelectorAll('.pc__item')) {
        const on = Number(el.dataset.id) === state.articleId;
        el.classList.toggle('is-selected', on);
        el.setAttribute('aria-selected', on ? 'true' : 'false');
    }
}

function renderArticles() {
    const list = $('pcArticles');
    list.replaceChildren();
    for (const a of listing.items) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'pc__item';
        b.dataset.id = a.id;
        b.setAttribute('role', 'option');
        b.innerHTML = '<span class="pc__item-title"></span><span class="pc__item-meta"></span>';
        b.querySelector('.pc__item-title').textContent = a.title;
        const meta = b.querySelector('.pc__item-meta');
        if (a.status === 'draft') {
            const d = document.createElement('span');
            d.className = 'pc__item-draft';
            d.textContent = 'Draft · ';
            meta.appendChild(d);
        }
        meta.append([banglaDate(a.date), a.category].filter(Boolean).join(' · '));
        b.addEventListener('click', () => useArticle(a));
        list.appendChild(b);
    }
    if (!listing.items.length) {
        list.innerHTML = '<p class="pc__empty mb-0">No articles yet.</p>';
    }
    $('pcArticleCount').textContent = listing.total ? `· ${listing.total} total` : '';
    markSelected();
    renderPager();
}

// Page numbers: first, last, and two either side of the current page, with gaps as "…".
function renderPager() {
    const nav = $('pcPager');
    nav.replaceChildren();
    const { page, pages } = listing;
    nav.hidden = pages <= 1;
    const button = (label, target, opts = {}) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.disabled = !!opts.disabled;
        if (opts.current) {
            b.className = 'is-current';
            b.setAttribute('aria-current', 'page');
        }
        if (opts.title) b.title = opts.title;
        b.addEventListener('click', () => loadPage(target));
        nav.appendChild(b);
    };
    button('‹', page - 1, { disabled: page <= 1, title: 'Newer' });
    let last = 0;
    for (let p = 1; p <= pages; p++) {
        if (p !== 1 && p !== pages && Math.abs(p - page) > 2) continue;
        if (p - last > 1) nav.appendChild(Object.assign(document.createElement('span'), { textContent: '…' }));
        button(String(p), p, { current: p === page });
        last = p;
    }
    button('›', page + 1, { disabled: page >= pages, title: 'Older' });
}

async function loadPage(n) {
    const list = $('pcArticles');
    list.classList.add('is-loading');
    try {
        const res = await fetch(`${listing.url}?page=${encodeURIComponent(n)}`, { headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        listing = { ...data, url: listing.url };
        renderArticles();
    } catch (e) {
        note(`Could not load that page of articles: ${e.message}`, true);
    } finally {
        list.classList.remove('is-loading');
    }
}

/* ---------------------------------------------------------------- export */

const toBlob = (type, quality) => new Promise((resolve, reject) => {
    try {
        canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('The browser could not export the canvas.'))), type, quality);
    } catch (e) {
        reject(e);
    }
});

const filename = (ext) => `barindpost-${state.articleId || 'card'}-${state.template}-${state.format}.${ext}`;

async function download(type, ext, quality) {
    try {
        const blob = await exportCard(type, quality);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = filename(ext);
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    } catch (e) {
        note(`Download failed: ${e.message}`, true);
    }
}

async function save() {
    const btn = $('pcSave');
    btn.disabled = true;
    note('Saving…');
    try {
        if ($('pcShareImage').checked && state.articleId) useShareFormat();
        const blob = await exportCard('image/png');
        const body = new FormData();
        body.append('image', blob, filename('png'));
        body.append('news_id', state.articleId || 0);
        body.append('format', state.format);
        body.append('template', state.template);
        body.append('share_image', $('pcShareImage').checked && state.articleId ? '1' : '0');
        const res = await fetch(cfg.saveUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        $('pcResultUrl').href = data.url;
        $('pcResultUrl').textContent = data.url;
        $('pcResult').hidden = false;
        $('pcShareDone').hidden = !data.share_image_url;
        note(data.share_image_url
            ? 'Saved. It is now this article\'s share image — if the link was shared before, ask Facebook to re-scrape it.'
            : 'Saved.');
    } catch (e) {
        note(`Save failed: ${e.message}`, true);
    } finally {
        btn.disabled = false;
    }
}

/* ---------------------------------------------------------------- facebook */

// Standfirst, then the key points (news.lead_text) as bullets. The server appends the link.
const facebookMessage = (a) => [a.subtitle, a.points.map((p) => `• ${p}`).join('\n')].filter(Boolean).join('\n\n');

async function postToFacebook() {
    const a = article;
    if (!a) return;
    if (!confirm('Post this card to the Barind Post Facebook page now? It will be public immediately.')) return;
    const btn = $('pcFbPost');
    btn.disabled = true;
    note('Posting to Facebook…');
    try {
        const blob = await exportCard('image/png');
        const body = new FormData();
        body.append('image', blob, filename('png'));
        body.append('news_id', a.id);
        body.append('message', $('pcFbMessage').value);
        const res = await fetch(cfg.facebook.url, { method: 'POST', body, headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        $('pcFbResult').href = data.post_url;
        $('pcFbResult').hidden = false;
        note('Posted to Facebook.');
    } catch (e) {
        note(`Facebook post failed: ${e.message}`, true);
    } finally {
        btn.disabled = false;
    }
}

// Facebook's Share dialog lets the editor pick their own timeline, a group or a Page they
// manage — the only way to reach those, since the Graph API cannot post to profiles or
// groups. It shares a link, so the card becomes the article's og:image first (the server
// also asks Facebook to re-scrape), and the message goes to the clipboard to paste.
async function shareViaDialog() {
    const a = article;
    if (!a) return;
    // Opened now, inside the click, so the popup blocker allows it; pointed at Facebook below.
    const popup = window.open('', 'barindpost-fb-share', 'width=640,height=640');
    const btn = $('pcFbShare');
    btn.disabled = true;
    note('Saving the card as the share image…');
    try {
        useShareFormat();
        const blob = await exportCard('image/png');
        const body = new FormData();
        body.append('image', blob, filename('png'));
        body.append('news_id', a.id);
        body.append('format', state.format);
        body.append('template', state.template);
        body.append('share_image', '1');
        const res = await fetch(cfg.saveUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
        $('pcShareImage').checked = true;

        let copied = true;
        try {
            await navigator.clipboard.writeText(`${$('pcFbMessage').value.trim()}\n\nবিস্তারিত: ${a.url}`.trim());
        } catch {
            copied = false;
        }

        const share = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(a.url)}`;
        if (popup && !popup.closed) {
            popup.opener = null;   // Facebook's page gets no handle on the admin page
            popup.location.href = share;
        }
        else window.open(share, '_blank', 'noopener');

        note([
            copied ? 'Message copied — paste it into the Share dialog.' : 'Could not copy the message; copy it from the box above.',
            data.rescraped ? '' : 'If the preview still shows an old picture, re-scrape the link in Facebook\'s Sharing Debugger.',
        ].filter(Boolean).join(' '));
    } catch (e) {
        if (popup && !popup.closed) popup.close();
        note(`Share failed: ${e.message}`, true);
    } finally {
        btn.disabled = false;
    }
}

/* ---------------------------------------------------------------- boot */

async function boot() {
    renderArticles();

    const pills = (group, options, box) => {
        for (const [key, o] of Object.entries(options)) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'pc__pill';
            b.dataset.group = group;
            b.dataset.value = key;
            b.title = o.note || '';
            b.textContent = o.label;
            box.appendChild(b);
        }
    };
    pills('format', FORMATS, $('pcFormats'));
    pills('split', SPLITS, $('pcSplits'));
    for (const [key, t] of Object.entries(TEMPLATES)) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'pc__choice';
        b.dataset.group = 'template';
        b.dataset.value = key;
        b.innerHTML = `<strong></strong><small></small>`;
        b.querySelector('strong').textContent = t.label;
        b.querySelector('small').textContent = t.note;
        $(t.speakers ? 'pcQuoteTemplates' : 'pcTemplates').appendChild(b);
    }

    document.addEventListener('click', (ev) => {
        const el = ev.target.closest('[data-group]');
        if (!el || el.disabled) return;
        const { group, value } = el.dataset;
        if (group === 'template') {
            state.template = value;
            // The large-photo quote cards are designed on brand red; an explicit choice wins.
            if (!themeChosen) state.theme = ['block', 'cutout', 'topline', 'shape', 'frame'].includes(value) ? 'red' : 'dark';
        }
        if (group === 'theme') { state.theme = value; themeChosen = true; }
        if (group === 'format') formatChosen = value;
        if (group === 'split') state.split = value;
        if (group === 'photo') state.photoSource = value;
        if (group === 'picker') { showPickerTab(value); return; }
        select(group, value);
        showFor();
        draw();
    });
    select('template', state.template);
    select('theme', state.theme);
    select('format', state.format);
    select('split', state.split);
    select('photo', state.photoSource);

    for (const id of ['pcTitle', 'pcKicker', 'pcSubtitle', 'pcPoints', 'pcRemarks', 'pcCta', 'pcHeadlineScale', 'pcFocal', 'pcDarken']) {
        $(id).addEventListener('input', readFields);
    }
    for (const id of ['pcShowSubtitle', 'pcShowPoints', 'pcShowTitle', 'pcShowCta', 'pcBreaking', 'pcShowLogo']) {
        $(id).addEventListener('change', readFields);
    }
    wireSpeakers();
    $('pcReset').addEventListener('click', () => useArticle(article));
    $('pcUpload').addEventListener('change', async (ev) => {
        const file = ev.target.files && ev.target.files[0];
        if (!file) return;
        try {
            uploadPhoto = await loadImage(URL.createObjectURL(file));
            state.photoSource = 'upload';
            $('pcPhotoUpload').disabled = false;
            select('photo', 'upload');
            showFor();
            draw();
        } catch (e) {
            note(`Could not read that image: ${e.message}`, true);
        }
    });
    $('pcDownloadPng').addEventListener('click', () => download('image/png', 'png'));
    $('pcDownloadJpg').addEventListener('click', () => download('image/jpeg', 'jpg', 0.92));
    $('pcSave').addEventListener('click', save);
    $('pcFbPost').addEventListener('click', postToFacebook);
    $('pcFbShare').addEventListener('click', shareViaDialog);
    $('pcCopyUrl').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText($('pcResultUrl').href);
            note('URL copied.');
        } catch {
            note('Copy failed — select the URL and copy it by hand.', true);
        }
    });

    try {
        logo = await loadImage(cfg.brand.logo);
    } catch {
        logo = null;
    }
    await loadFonts();
    if (listing.items.length) {
        await useArticle(listing.items[0]);
    } else {
        readFields();
    }
    showFor();
    draw();
}

boot().catch((e) => note(`The card tool could not start: ${e.message}`, true));
