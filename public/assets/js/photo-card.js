/**
 * Barind Post photo-card renderer: draws a social card on a 2D canvas context.
 *
 * The same module runs unchanged in the browser (admin → Photo Cards) and in Node
 * with @napi-rs/canvas (design checks), so what the editor previews is exactly what
 * is exported. Bangla is shaped by the canvas text engine (HarfBuzz/Skia), which
 * PHP's GD cannot do — that is why cards are drawn client-side and only uploaded.
 *
 * Fonts: the caller registers 'CardSerif' (Noto Serif Bengali 700/800) and
 * 'CardSans' (Noto Sans Bengali 400/600/700) from public/assets/fonts before drawing.
 */

export const BRAND = {
    name: 'বারিন্দ পোস্ট',
    url: 'barindpost.com',
    ink: '#14140f',
    paper: '#ffffff',
    accent: '#c8102e',
    accentDark: '#9d0c24',
    handle: '@barindpost',
    highlight: '#ffdf4f',   // highlighted words on dark or red
    rule: '#e0dfd8',
    muted: '#6b6a62',
    serif: 'CardSerif',
    sans: 'CardSans',
};

export const FORMATS = {
    // Photo card with a photo only; the height comes from cardSize().
    full:     { w: 1080, h: 1080, full: true, label: 'Full photo', note: '1080 wide · the whole photo, with the text added below it' },
    link:     { w: 1200, h: 630,  label: 'Link share',    note: '1200×630 · Facebook/WhatsApp link preview' },
    square:   { w: 1080, h: 1080, label: 'Square post',   note: '1080×1080 · Facebook/Instagram feed' },
    portrait: { w: 1080, h: 1350, label: 'Portrait post', note: '1080×1350 · Facebook/Instagram feed' },
    story:    { w: 1080, h: 1920, label: 'Story',         note: '1080×1920 · Stories/Reels cover' },
};

export const TEMPLATES = {
    photo: { label: 'Photo',    note: 'The whole photo, uncropped, with the text in a section below' },
    text:  { label: 'Headline', note: 'Headline, standfirst and key points' },
    panel: { label: 'Photo + panel', note: 'Photo above, centred headline on a colour panel' },
    // Quote cards: `speakers` is how many people the card holds, `needs` how many of them must
    // be complete (quote + name) before the card may be exported.
    quote:     { label: 'Quote',          note: 'A pulled quote, small round photo', speakers: 1, needs: 0 },
    block:     { label: 'Quote block',    note: 'Tall photo, quote on a solid speech block', speakers: 1, needs: 1 },
    cutout:    { label: 'Cut-out',        note: 'Speaker on solid colour; best with a background-free PNG', speakers: 1, needs: 1 },
    topline:   { label: 'Quote on top',   note: 'Full-width quote, speaker standing below; best for long quotes', speakers: 1, needs: 1 },
    shape:     { label: 'Shaped photo',   note: 'Photo in a quote-mark shape beside the quote', speakers: 1, needs: 1 },
    frame:     { label: 'Framed',         note: 'Photo melting into a colour panel, name on a pill', speakers: 1, needs: 1 },
    counter:   { label: 'Counter quote',  note: 'Statement and reply, split 50/50', speakers: 2, needs: 2 },
    remarks:   { label: 'Key remarks',    note: 'One person, up to four statements', speakers: 1, needs: 1 },
    reactions: { label: 'Reactions',      note: 'Two or three people on one story', speakers: 3, needs: 2 },
};

/** Labels above the two halves of a counter-quote card, unless the editor types others. */
export const COUNTER_LABELS = ['বক্তব্য', 'পাল্টা বক্তব্য'];

/** How the counter-quote card is divided; each gives the two sides the same area. */
export const SPLITS = {
    diagonal: { label: 'Diagonal' },
    sides:    { label: 'Left | right' },
    stacked:  { label: 'Top / bottom' },
    speech:   { label: 'Speech tails' },
};

const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
const BN_MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

export const toBanglaDigits = (value) => String(value).replace(/\d/g, (d) => BN_DIGITS[d]);

/** "2026-10-22 15:25:00" → "২২ অক্টোবর ২০২৬" */
export function banglaDate(value) {
    const d = value instanceof Date ? value : new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return '';
    return `${toBanglaDigits(d.getDate())} ${BN_MONTHS[d.getMonth()]} ${toBanglaDigits(d.getFullYear())}`;
}

const font = (weight, size, family) => `${weight} ${Math.round(size)}px ${family}`;

/** Width of a text as drawn, i.e. without the *stars* that mark highlighted words. */
const textWidth = (ctx, text) => ctx.measureText(String(text).replaceAll('*', '')).width;

/** Letters as a reader counts them: a Bangla conjunct with its vowel signs is one. */
const letters = (text) => String(text ?? '').match(/(?:\P{M}[\p{M}\u200C\u200D]*\u09CD)*\P{M}[\p{M}\u200C\u200D]*|\p{M}/gu) || [];

/** A word wider than the line, in pieces that fit it. */
function breakWord(ctx, word, maxWidth) {
    const pieces = [''];
    for (const letter of letters(word)) {
        if (pieces.at(-1) && textWidth(ctx, pieces.at(-1) + letter) > maxWidth) pieces.push('');
        pieces[pieces.length - 1] += letter;
    }
    return pieces;
}

/**
 * Greedy word wrap; the last line gets an ellipsis when the text does not fit in maxLines.
 * `broken` tells that a word alone is wider than maxWidth; it is split, or with `split` off
 * the wrapping stops there (for callers that will try a smaller font anyway).
 */
export function wrapText(ctx, text, maxWidth, maxLines = Infinity, split = true) {
    let words = String(text ?? '').trim().split(/\s+/).filter(Boolean);
    const broken = words.some((w) => textWidth(ctx, w) > maxWidth);
    if (broken && !split) return { lines: [], overflow: true, broken };
    if (broken) words = words.flatMap((w) => breakWord(ctx, w, maxWidth));
    const lines = [];
    let line = '';
    let overflow = false;
    for (const word of words) {
        const candidate = line ? `${line} ${word}` : word;
        if (line && textWidth(ctx, candidate) > maxWidth) {
            lines.push(line);
            line = word;
            if (lines.length === maxLines) { overflow = true; break; }
        } else {
            line = candidate;
        }
    }
    if (!overflow && line) lines.push(line);
    if (overflow) {
        let last = lines[maxLines - 1];
        while (last && textWidth(ctx, `${last}…`) > maxWidth) {
            last = /\s/.test(last) ? last.replace(/\s*\S+$/, '') : letters(last).slice(0, -1).join('');
        }
        lines[maxLines - 1] = `${last || ''}…`;
    }
    return { lines, overflow, broken };
}

/**
 * Largest font size (maxSize → minSize) at which the text fits maxLines × maxWidth and,
 * if given, maxHeight, without splitting a word. Returns the lines and the line height;
 * leaves ctx.font set.
 */
export function fitText(ctx, text, { family, weight, maxWidth, maxLines, maxSize, minSize, step = 2, lineHeight = 1.38, maxHeight = Infinity }) {
    let result = null;
    for (let size = maxSize; size >= minSize; size -= step) {
        ctx.font = font(weight, size, family);
        const { lines, overflow, broken } = wrapText(ctx, text, maxWidth, maxLines, size - step < minSize);
        result = { size, lines, lineHeight: size * lineHeight };
        if (!overflow && !broken && lines.length * result.lineHeight <= maxHeight) return result;
    }
    return result;
}

/**
 * Draws wrapped lines; words between *stars* are painted in `highlight` (or like the rest
 * without one). With centerWidth each line is centred in that width.
 */
function drawLines(ctx, lines, x, baseline, lineHeight, highlight = null, centerWidth = 0) {
    const color = ctx.fillStyle;
    let y = baseline;
    let on = false;
    for (const line of lines) {
        let cx = x + (centerWidth ? (centerWidth - textWidth(ctx, line)) / 2 : 0);
        line.split('*').forEach((part, i) => {
            if (i > 0) on = !on;
            if (!part) return;
            ctx.fillStyle = on && highlight ? highlight : color;
            ctx.fillText(part, cx, y);
            cx += ctx.measureText(part).width;
        });
        y += lineHeight;
    }
    ctx.fillStyle = color;
    return y;
}

/**
 * Scale-to-cover crop of img into the box; focalX/focalY (0–1) choose which part survives
 * the crop, zoom (≥ 1) crops tighter.
 */
export function drawCover(ctx, img, x, y, w, h, focalX = 0.5, focalY = 0.5, zoom = 1) {
    const iw = img.naturalWidth || img.width;
    const ih = img.naturalHeight || img.height;
    const scale = Math.max(w / iw, h / ih) * Math.max(1, zoom);
    const sw = w / scale;
    const sh = h / scale;
    ctx.drawImage(img, (iw - sw) * focalX, (ih - sh) * focalY, sw, sh, x, y, w, h);
}

function rgba(hex, alpha) {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
}

/** Logo chip + wordmark. Returns the x where the brand block ends. */
function drawBrand(ctx, spec, x, y, size, color) {
    let cx = x;
    if (spec.showLogo !== false && spec.logo) {
        ctx.save();
        ctx.beginPath();
        ctx.roundRect(x, y, size, size, size * 0.18);
        ctx.clip();
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(x, y, size, size);
        ctx.drawImage(spec.logo, x, y, size, size);
        ctx.restore();
        cx = x + size + size * 0.28;
    }
    const name = spec.brandName || BRAND.name;
    ctx.fillStyle = color;
    ctx.font = font(700, size * 0.5, BRAND.sans);
    ctx.fillText(name, cx, y + size * 0.67);
    return cx + ctx.measureText(name).width;
}

/** Red tag with white text, e.g. the section name. Returns its width. */
function drawTag(ctx, text, x, y, u, fill = BRAND.accent, color = '#ffffff') {
    ctx.font = font(700, 26 * u, BRAND.sans);
    const padX = 18 * u;
    const w = ctx.measureText(text).width + padX * 2;
    const h = 46 * u;
    ctx.fillStyle = fill;
    ctx.beginPath();
    ctx.roundRect(x, y, w, h, 6 * u);
    ctx.fill();
    ctx.fillStyle = color;
    ctx.fillText(text, x + padX, y + h * 0.7);
    return w;
}

/** Thin rule with a text at each end (either may be empty). */
function drawFooter(ctx, spec, m, u, ruleY, textColor, ruleColor, left, right) {
    const W = spec.format.w;
    ctx.fillStyle = ruleColor;
    ctx.fillRect(m, ruleY, W - 2 * m, Math.max(2, 2 * u));
    const baseline = ruleY + 46 * u;
    ctx.fillStyle = textColor;
    ctx.font = font(600, 26 * u, BRAND.sans);
    if (left) ctx.fillText(left, m, baseline);
    ctx.font = font(700, 26 * u, BRAND.sans);
    if (right) ctx.fillText(right, W - m - ctx.measureText(right).width, baseline);
    return baseline;
}

/** Red "breaking news" band across the top. Returns its height. */
function drawBreakingBand(ctx, spec, u, fill = BRAND.accent) {
    const W = spec.format.w;
    const h = 64 * u;
    ctx.fillStyle = fill;
    ctx.fillRect(0, 0, W, h);
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.arc(64 * u, h / 2, 9 * u, 0, Math.PI * 2);
    ctx.fill();
    ctx.font = font(700, 28 * u, BRAND.sans);
    ctx.fillText(spec.breakingLabel || 'ব্রেকিং নিউজ', 88 * u, h * 0.68);
    return h;
}

/* ------------------------------------------------------------------ templates */

/** Texts of the Photo card's section, fitted into `most` (its largest height). */
function layPhotoText(ctx, spec, W, u, m, most, { headMax, headLines, subLines, compact }) {
    const maxWidth = W - 2 * m;
    const rule = 8 * u;
    const pad = (compact ? 24 : 40) * u;
    const footH = (compact ? 72 : 96) * u;
    const kickerH = spec.kicker ? (compact ? 60 : 70) * u : 0;
    const subSize = Math.max(compact ? 28 : 30, headMax * 0.42) * u;
    const subLH = subSize * 1.5;
    const subGap = (compact ? 6 : 14) * u;
    let sub = [];
    if (spec.showSubtitle !== false && spec.subtitle) {
        ctx.font = font(400, subSize, BRAND.sans);
        sub = wrapText(ctx, spec.subtitle, maxWidth, subLines).lines;
    }
    const fitHead = (subH) => fitText(ctx, spec.title, {
        family: BRAND.serif, weight: 800, maxWidth, maxLines: headLines,
        maxSize: headMax * u * (spec.headlineScale || 1), minSize: 38 * u, lineHeight: 1.34,
        maxHeight: most - rule - 2 * pad - footH - kickerH - subH,
    });
    let head = fitHead(sub.length ? subGap + sub.length * subLH : 0);
    if (sub.length && (wasCut(head, spec.title) || head.lines.length * head.lineHeight > most || head.size < 46 * u)) {
        sub = [];   // a long headline needs the standfirst's room
        head = fitHead(0);
    }
    const textH = kickerH + head.lines.length * head.lineHeight + (sub.length ? subGap + sub.length * subLH : 0);
    return { maxWidth, rule, pad, footH, kickerH, subSize, subLH, subGap, sub, head, textH, height: rule + 2 * pad + textH + footH };
}

const FULL_TEXT = { headMax: 66, headLines: 6, subLines: 4, compact: false };

/**
 * The spec's format with its real height. `full` is as tall as the whole photo plus the
 * text section under it; the others are fixed.
 */
export function cardSize(ctx, spec) {
    const { format } = spec;
    if (!format.full || !spec.photo?.image) return format;
    const u = format.w / 1080;
    const text = layPhotoText(ctx, spec, format.w, u, Math.round(64 * u), Infinity, FULL_TEXT);
    const photoH = Math.round(format.w / photoAspect(spec));
    return { ...format, h: (spec.breaking ? Math.round(64 * u) : 0) + photoH + Math.ceil(text.height) };
}

/**
 * News card that never crops or prints on the photo: the whole picture, then a solid section
 * with headline, standfirst, brand and date.
 */
function renderPhoto(ctx, spec, u, m) {
    if (!spec.photo?.image) {
        renderNoPhoto(ctx, spec, u, m);
        return;
    }
    const { w: W, h: H, full } = spec.format;
    const landscape = !full && H / W < 0.8;
    const tall = H / W > 1.2;
    const band = spec.breaking ? Math.round(64 * u) : 0;
    const aspect = photoAspect(spec);
    const room = H - band - W / aspect;   // what a full-width photo leaves for the text
    const text = full
        ? layPhotoText(ctx, spec, W, u, m, Infinity, FULL_TEXT)
        : layPhotoText(ctx, spec, W, u, m, Math.max(H * (landscape ? 0.46 : 0.42), room), {
            headMax: landscape ? 60 : H / W > 1.5 ? 96 : tall ? 80 : 66,
            headLines: landscape ? 2 : tall ? 6 : 4, subLines: landscape ? 1 : tall ? 4 : 2, compact: landscape,
        });
    const { maxWidth, rule, footH, kickerH, sub, head } = text;
    if (wasCut(head, spec.title)) clipped.push(spec.title);

    // The photo is as large as fits whole; a fixed size leaves the rest to the section.
    const ph = Math.round(Math.min(W / aspect, H - band - text.height));
    const pw = Math.min(W, ph * aspect);
    const seam = band + ph;
    ctx.fillStyle = BRAND.ink;
    ctx.fillRect(0, 0, W, H);
    if (pw < W - 2) {
        // Too tall for the width: the same photo, faint, fills the sides.
        drawCover(ctx, spec.photo.image, 0, band, W, ph, 0.5, 0.5);
        ctx.fillStyle = rgba(BRAND.ink, 0.82);
        ctx.fillRect(0, band, W, ph);
        ctx.drawImage(spec.photo.image, (W - pw) / 2, band, pw, ph);
    } else {
        ctx.drawImage(spec.photo.image, 0, band, W, ph);
    }
    if (band) drawBreakingBand(ctx, spec, u);
    ctx.fillStyle = BRAND.accent;
    ctx.fillRect(0, seam, W, rule);

    const footY = H - footH;
    let y = seam + rule + (footY - seam - rule - text.textH) / 2;
    if (kickerH) {
        drawTag(ctx, spec.kicker, m, y, u);
        y += kickerH;
    }
    ctx.fillStyle = '#ffffff';
    ctx.font = font(800, head.size, BRAND.serif);
    drawLines(ctx, head.lines, m, y + head.size * 0.95, head.lineHeight, BRAND.highlight);
    y += head.lines.length * head.lineHeight;
    if (sub.length) {
        ctx.fillStyle = 'rgba(255,255,255,0.82)';
        ctx.font = font(400, text.subSize, BRAND.sans);
        drawLines(ctx, sub, m, y + text.subGap + text.subSize, text.subLH);
    }

    // Foot: brand on the left, date and address on the right.
    ctx.fillStyle = 'rgba(255,255,255,0.22)';
    ctx.fillRect(m, footY, maxWidth, Math.max(1, 2 * u));
    const brandSize = (landscape ? 50 : 56) * u;
    drawBrand(ctx, spec, m, footY + (footH - brandSize) / 2, brandSize, '#ffffff');
    ctx.font = font(600, 25 * u, BRAND.sans);
    ctx.fillStyle = 'rgba(255,255,255,0.78)';
    const ends = [spec.date, spec.url || BRAND.url].filter(Boolean).join('  ·  ');
    ctx.fillText(ends, W - m - ctx.measureText(ends).width, footY + footH / 2 + 9 * u);
}

/** The Photo card of a story without one: headline on deep ink. */
function renderNoPhoto(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    ctx.fillStyle = BRAND.ink;
    ctx.fillRect(0, 0, W, H);
    // A warm accent glow under a dark shade, so the card still has depth.
    const glow = ctx.createRadialGradient(W * 0.15, H * 0.95, 0, W * 0.15, H * 0.95, Math.max(W, H) * 0.9);
    glow.addColorStop(0, rgba(BRAND.accentDark, 0.55));
    glow.addColorStop(1, rgba(BRAND.ink, 0));
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, H);
    const top = ctx.createLinearGradient(0, 0, 0, H * 0.3);
    top.addColorStop(0, 'rgba(0,0,0,0.55)');
    top.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = top;
    ctx.fillRect(0, 0, W, H * 0.3);
    const bottom = ctx.createLinearGradient(0, H * 0.3, 0, H);
    bottom.addColorStop(0, rgba(BRAND.ink, 0));
    bottom.addColorStop(0.55, rgba(BRAND.ink, 0.625));
    bottom.addColorStop(1, rgba(BRAND.ink, 0.925));
    ctx.fillStyle = bottom;
    ctx.fillRect(0, H * 0.3, W, H * 0.7);

    let headerTop = m;
    if (spec.breaking) headerTop = drawBreakingBand(ctx, spec, u) + m * 0.75;
    drawBrand(ctx, spec, m, headerTop, 72 * u, '#ffffff');

    // Bottom block, measured first so it sits on the footer.
    const maxWidth = W - 2 * m;
    const landscape = H / W < 0.8;
    const head = fitText(ctx, spec.title, {
        family: BRAND.serif, weight: 800, maxWidth, maxLines: landscape ? 3 : 4,
        maxSize: (landscape ? 66 : 76) * u * (spec.headlineScale || 1), minSize: 40 * u, maxHeight: H * 0.5,
    });
    const headLH = head.lineHeight;
    let sub = null;
    if (spec.showSubtitle !== false && spec.subtitle) {
        ctx.font = font(400, 30 * u, BRAND.sans);
        sub = wrapText(ctx, spec.subtitle, maxWidth, landscape ? 1 : 2).lines;
    }
    const subLH = 30 * u * 1.5;
    const footerRuleY = H - m - 46 * u;
    const kickerH = spec.kicker ? 46 * u + 24 * u : 0;
    const blockH = kickerH + head.lines.length * headLH + (sub ? 18 * u + sub.length * subLH : 0);
    let y = footerRuleY - 40 * u - blockH;

    if (spec.kicker) {
        drawTag(ctx, spec.kicker, m, y, u);
        y += kickerH;
    }
    ctx.fillStyle = '#ffffff';
    ctx.font = font(800, head.size, BRAND.serif);
    ctx.shadowColor = 'rgba(0,0,0,0.45)';
    ctx.shadowBlur = 18 * u;
    ctx.shadowOffsetY = 2 * u;
    y = drawLines(ctx, head.lines, m, y + head.size * 0.85, headLH, BRAND.highlight) - headLH + head.size * 0.45;
    ctx.shadowColor = 'transparent';
    ctx.shadowBlur = 0;
    ctx.shadowOffsetY = 0;
    if (sub) {
        ctx.fillStyle = 'rgba(255,255,255,0.82)';
        ctx.font = font(400, 30 * u, BRAND.sans);
        drawLines(ctx, sub, m, y + 18 * u + 30 * u, subLH);
    }
    drawFooter(ctx, spec, m, u, footerRuleY, 'rgba(255,255,255,0.78)', 'rgba(255,255,255,0.28)', spec.date, spec.url || BRAND.url);
}

function renderText(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    const dark = spec.theme === 'dark';
    const fg = dark ? '#ffffff' : BRAND.ink;
    const mutedFg = dark ? 'rgba(255,255,255,0.72)' : BRAND.muted;
    const ruleColor = dark ? 'rgba(255,255,255,0.22)' : BRAND.rule;
    const landscape = H / W < 0.8;
    const tall = H / W > 1.5;

    ctx.fillStyle = dark ? BRAND.ink : BRAND.paper;
    ctx.fillRect(0, 0, W, H);
    if (dark) {
        const glow = ctx.createRadialGradient(W, 0, 0, W, 0, Math.max(W, H));
        glow.addColorStop(0, rgba(BRAND.accentDark, 0.35));
        glow.addColorStop(1, rgba(BRAND.ink, 0));
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, H);
    }
    let top = 0;
    if (spec.breaking) {
        top = drawBreakingBand(ctx, spec, u);
    } else {
        ctx.fillStyle = BRAND.accent;
        ctx.fillRect(0, 0, W, 14 * u);
        top = 14 * u;
    }

    const headerTop = top + m * 0.9;
    drawBrand(ctx, spec, m, headerTop, 64 * u, fg);
    if (spec.date) {
        ctx.fillStyle = mutedFg;
        ctx.font = font(600, 26 * u, BRAND.sans);
        ctx.fillText(spec.date, W - m - ctx.measureText(spec.date).width, headerTop + 64 * u * 0.67);
    }

    const maxWidth = W - 2 * m;
    const footerRuleY = H - m - 46 * u;
    const bodyTop = headerTop + 64 * u + m * 0.9;
    const bodyBottom = footerRuleY - m * 0.7;

    // Measure everything first, then centre the block when it is short.
    const kickerH = spec.kicker ? 30 * u + 30 * u : 0;
    const head = fitText(ctx, spec.title, {
        family: BRAND.serif, weight: 800, maxWidth, maxLines: landscape ? 3 : tall ? 6 : 4,
        maxSize: (landscape ? 70 : 80) * u * (spec.headlineScale || 1), minSize: 42 * u,
        maxHeight: bodyBottom - bodyTop - kickerH,
    });
    const headLH = head.lineHeight;
    let sub = null;
    if (spec.showSubtitle !== false && spec.subtitle) {
        ctx.font = font(400, 32 * u, BRAND.sans);
        sub = wrapText(ctx, spec.subtitle, maxWidth, landscape ? 2 : 3).lines;
    }
    const subLH = 32 * u * 1.5;
    const points = [];
    if (spec.showPoints !== false && Array.isArray(spec.points) && !landscape) {
        ctx.font = font(500, 30 * u, BRAND.sans);
        for (const p of spec.points.filter(Boolean).slice(0, tall ? 5 : 4)) {
            points.push(wrapText(ctx, p, maxWidth - 44 * u, 2).lines);
        }
    }
    const pointLH = 30 * u * 1.45;
    const avail = bodyBottom - bodyTop;
    const measure = () => {
        let h = kickerH + head.lines.length * headLH;
        if (sub) h += 24 * u + sub.length * subLH;
        if (points.length) h += 36 * u + points.reduce((n, p) => n + p.length * pointLH + 16 * u, 0);
        return h;
    };
    // Too much copy for the format: drop key points from the end, then the standfirst.
    let blockH = measure();
    while (blockH > avail && points.length) { points.pop(); blockH = measure(); }
    if (blockH > avail && sub) { sub = null; blockH = measure(); }
    let y = bodyTop + Math.max(0, (avail - blockH) * 0.42);

    if (spec.kicker) {
        ctx.fillStyle = BRAND.accent;
        ctx.fillRect(m, y, 64 * u, 6 * u);
        ctx.font = font(700, 30 * u, BRAND.sans);
        ctx.fillText(spec.kicker, m, y + 6 * u + 36 * u);
        y += kickerH + 18 * u;
    }
    ctx.fillStyle = fg;
    ctx.font = font(800, head.size, BRAND.serif);
    y = drawLines(ctx, head.lines, m, y + head.size * 0.85, headLH, dark ? BRAND.highlight : BRAND.accent) - headLH + head.size * 0.45;
    if (sub) {
        y += 24 * u;
        ctx.fillStyle = mutedFg;
        ctx.font = font(400, 32 * u, BRAND.sans);
        y = drawLines(ctx, sub, m, y + 32 * u, subLH) - subLH + 32 * u * 0.45;
    }
    if (points.length) {
        y += 36 * u;
        for (const lines of points) {
            ctx.fillStyle = BRAND.accent;
            ctx.fillRect(m + 2 * u, y + 30 * u * 0.42, 14 * u, 14 * u);
            ctx.fillStyle = fg;
            ctx.font = font(500, 30 * u, BRAND.sans);
            y = drawLines(ctx, lines, m + 44 * u, y + 30 * u, pointLH) - pointLH + 30 * u * 0.45 + 16 * u;
        }
    }
    drawFooter(ctx, spec, m, u, footerRuleY, mutedFg, ruleColor, spec.url || BRAND.url, spec.handle || BRAND.handle);
}

/* ---------------------------------------------------------------- quote cards */

// Texts that had to be cut with "…" in the card being drawn; renderCard returns them so the
// page can warn, because a shortened quote can change what the person said.
let clipped = [];

/** The words without the quotation marks an editor may have typed; the card adds its own. */
export const bareQuote = (text) => String(text ?? '').trim().replace(/^[“”"‘’']+\s*/, '').replace(/\s*[“”"‘’']+$/, '').trim();

const quoted = (text) => `“${bareQuote(text)}”`;

/** fitText for several texts that must share one font size. Boxes: [{text, maxWidth, maxHeight}]. */
function fitTogether(ctx, boxes, opts) {
    const fit = (b, maxSize) => fitText(ctx, b.text, {
        ...opts, maxSize, maxWidth: b.maxWidth, maxHeight: b.maxHeight, step: 1, maxLines: Infinity,
    });
    const size = Math.min(...boxes.map((b) => fit(b, opts.maxSize).size));
    return boxes.map((b) => {
        const lineHeight = size * opts.lineHeight;
        ctx.font = font(opts.weight, size, opts.family);
        const { lines, overflow } = wrapText(ctx, b.text, b.maxWidth, Math.max(1, Math.floor(b.maxHeight / lineHeight)));
        if (overflow) clipped.push(b.text);
        return { size, lines, lineHeight };
    });
}

/** One line that shrinks to 75 % before it is cut. */
function fitLine(ctx, text, weight, size, family, maxWidth) {
    const fit = fitText(ctx, text, { family, weight, maxWidth, maxLines: 1, maxSize: size, minSize: size * 0.75, step: 1 });
    if (fit.lines[0] && fit.lines[0].endsWith('…') && !String(text).trim().endsWith('…')) clipped.push(text);
    return fit;
}

/** Re-wraps centred text so its lines are about equally long, without adding a line. */
function balance(ctx, text, fit, weight, family, maxWidth) {
    if (fit.lines.length < 2 || wasCut(fit, text)) return fit;
    ctx.font = font(weight, fit.size, family);
    let low = maxWidth / 2;
    let high = maxWidth;
    for (let i = 0; i < 8; i++) {
        const mid = (low + high) / 2;
        const tried = wrapText(ctx, text, mid, Infinity, false);
        if (!tried.broken && tried.lines.length <= fit.lines.length) high = mid;
        else low = mid;
    }
    return { ...fit, lines: wrapText(ctx, text, high).lines };
}

const firstLetter = (name) => letters(String(name ?? '').trim())[0] || '“';

const hasPhoto = (speaker) => !!(speaker && speaker.photo && speaker.photo.image);

/** Width ÷ height of the photo of a speaker (or of the card's spec); 1 without one. */
function photoAspect(speaker) {
    if (!hasPhoto(speaker)) return 1;
    const img = speaker.photo.image;
    return (img.naturalWidth || img.width) / (img.naturalHeight || img.height);
}

function drawSpeakerPhoto(ctx, speaker, x, y, w, h) {
    const p = speaker.photo;
    drawCover(ctx, p.image, x, y, w, h, p.focalX ?? 0.5, p.focalY ?? 0.25, p.zoom ?? 1);
}

/** Round portrait with an accent ring; the first letter of the name when there is no photo. */
function drawPortrait(ctx, speaker, cx, cy, r, u, ring = BRAND.accent) {
    ctx.save();
    ctx.beginPath();
    ctx.arc(cx, cy, r, 0, Math.PI * 2);
    ctx.fillStyle = ring;
    ctx.fill();
    ctx.beginPath();
    ctx.arc(cx, cy, r - 5 * u, 0, Math.PI * 2);
    ctx.clip();
    if (hasPhoto(speaker)) {
        ctx.fillStyle = '#d9d8d0';
        ctx.fillRect(cx - r, cy - r, 2 * r, 2 * r);
        drawSpeakerPhoto(ctx, speaker, cx - r, cy - r, 2 * r, 2 * r);
    } else {
        ctx.fillStyle = '#3a3932';
        ctx.fillRect(cx - r, cy - r, 2 * r, 2 * r);
        ctx.fillStyle = '#ffffff';
        ctx.font = font(700, r * 0.8, BRAND.serif);
        const letter = firstLetter(speaker.name);
        ctx.fillText(letter, cx - ctx.measureText(letter).width / 2, cy + r * 0.26);
    }
    ctx.restore();
}

const wasCut = (fit, text) => !!fit.lines.at(-1)?.endsWith('…') && !String(text).trim().endsWith('…');

/** Name and title as they fit maxWidth: a line each, or two where one would cut them short. */
function measureName(ctx, speaker, size, maxWidth) {
    const fit = (text, opts, twoLineMin) => {
        const base = { family: BRAND.sans, maxWidth, step: 1, ...opts };
        let result = fitText(ctx, text, { ...base, maxLines: 1 });
        if (wasCut(result, text)) result = fitText(ctx, text, { ...base, maxLines: 2, minSize: twoLineMin });
        if (wasCut(result, text)) clipped.push(text);
        ctx.font = font(opts.weight, result.size, BRAND.sans);
        result.width = Math.max(0, ...result.lines.map((l) => ctx.measureText(l).width));
        return result;
    };
    const name = fit(speaker.name || '', { weight: 700, maxSize: size, minSize: size * 0.75, lineHeight: 1.3 }, size * 0.75);
    const title = speaker.title
        ? fit(speaker.title, { weight: 400, maxSize: size * 0.78, minSize: size * 0.68, lineHeight: 1.35 }, size * 0.6)
        : null;
    const titleH = title ? title.lines.length * title.lineHeight : 0;
    return {
        name, title, titleH,
        width: Math.max(name.width, title ? title.width : 0),
        height: size * 1.35 + (name.lines.length > 1 ? name.lineHeight : 0) + titleH,
    };
}

const nameHeight = (ctx, speaker, size, maxWidth) => measureName(ctx, speaker, size, maxWidth).height;

/** Name in bold with the title under it, vertically centred on cy (or centred on x). */
function drawName(ctx, speaker, x, cy, maxWidth, size, pal, align = 'left') {
    const { name, title, titleH, height } = measureName(ctx, speaker, size, maxWidth);
    const top = cy - height / 2;
    const put = (text, weight, fontSize, color, baseline) => {
        ctx.font = font(weight, fontSize, BRAND.sans);
        ctx.fillStyle = color;
        ctx.fillText(text, align === 'center' ? x - ctx.measureText(text).width / 2 : x, baseline);
    };
    name.lines.forEach((line, i) => put(line, 700, name.size, pal.fg, top + size * 0.98 + i * name.lineHeight));
    title?.lines.forEach((line, i) => {
        put(line, 400, title.size, pal.muted, top + height - titleH + title.size * 0.98 + i * title.lineHeight);
    });
}

const inlineTitle = (speaker) => (speaker.title ? `, ${speaker.title}` : '');

function inlineNameWidth(ctx, speaker, size) {
    ctx.font = font(700, size, BRAND.sans);
    const name = ctx.measureText(speaker.name || '').width;
    ctx.font = font(400, size * 0.84, BRAND.sans);
    return name + ctx.measureText(inlineTitle(speaker)).width;
}

/** "Name, title" on one line, vertically centred on cy. */
function drawInlineName(ctx, speaker, x, cy, size, pal) {
    const baseline = cy + size * 0.3;
    ctx.font = font(700, size, BRAND.sans);
    ctx.fillStyle = pal.fg;
    ctx.fillText(speaker.name || '', x, baseline);
    const dx = ctx.measureText(speaker.name || '').width;
    ctx.font = font(400, size * 0.84, BRAND.sans);
    ctx.fillStyle = pal.muted;
    ctx.fillText(inlineTitle(speaker), x + dx, baseline);
}

/**
 * Colours of a quote card. `block` is the solid contrast field (text on it: onBlock,
 * onBlockMuted), `mark` the quotation marks and rules on the background.
 */
function quotePalette(spec) {
    if (spec.theme === 'red') {
        return {
            dark: true, bg: BRAND.accent, fg: '#ffffff', muted: 'rgba(255,255,255,0.82)', rule: 'rgba(255,255,255,0.38)',
            panel: 'rgba(0,0,0,0.18)', mark: '#ffffff', onMark: BRAND.accent, band: BRAND.ink,
            block: '#ffffff', onBlock: BRAND.ink, onBlockMuted: BRAND.muted, blockMark: BRAND.accent,
            hi: BRAND.highlight, onBlockHi: BRAND.accent,
        };
    }
    const dark = spec.theme !== 'light';
    return {
        dark,
        bg: dark ? BRAND.ink : BRAND.paper,
        fg: dark ? '#ffffff' : BRAND.ink,
        muted: dark ? 'rgba(255,255,255,0.72)' : BRAND.muted,
        rule: dark ? 'rgba(255,255,255,0.22)' : BRAND.rule,
        panel: dark ? 'rgba(255,255,255,0.1)' : '#f1f0e9',
        mark: BRAND.accent, onMark: '#ffffff', band: BRAND.accent,
        block: BRAND.accent, onBlock: '#ffffff', onBlockMuted: 'rgba(255,255,255,0.84)', blockMark: '#ffffff',
        hi: dark ? BRAND.highlight : BRAND.accent, onBlockHi: BRAND.highlight,
    };
}

const blockPalette = (pal) => ({ fg: pal.onBlock, muted: pal.onBlockMuted, hi: pal.onBlockHi });

/** Outline of one chunky opening quotation mark in the box; also the shape of the quote block. */
function markPath(ctx, x, y, w, h) {
    ctx.beginPath();
    ctx.moveTo(x + w, y);
    ctx.bezierCurveTo(x + w * 0.42, y, x, y + h * 0.24, x, y + h * 0.58);
    ctx.lineTo(x, y + h);
    ctx.lineTo(x + w, y + h);
    ctx.lineTo(x + w, y + h * 0.5);
    ctx.lineTo(x + w * 0.52, y + h * 0.5);
    ctx.bezierCurveTo(x + w * 0.52, y + h * 0.34, x + w * 0.74, y + h * 0.27, x + w, y + h * 0.27);
    ctx.closePath();
}

/** Opening quotation mark (two of them) of height h. Returns its width. */
function drawMark(ctx, x, y, h, color) {
    const w = h * 0.72;
    ctx.fillStyle = color;
    for (const dx of [0, w * 1.16]) {
        markPath(ctx, x + dx, y, w, h);
        ctx.fill();
    }
    return w * 2.16;
}

/**
 * Background, top band, brand row, the optional headline and the footer shared by the
 * remarks and reactions cards. Returns the box left for the content.
 */
function quoteFrame(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    const pal = quotePalette(spec);
    const landscape = H / W < 0.8;
    ctx.fillStyle = pal.bg;
    ctx.fillRect(0, 0, W, H);
    if (pal.bg === BRAND.ink) {
        const glow = ctx.createRadialGradient(W, 0, 0, W, 0, Math.max(W, H));
        glow.addColorStop(0, rgba(BRAND.accentDark, 0.35));
        glow.addColorStop(1, rgba(BRAND.ink, 0));
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, H);
    }
    let y;
    if (spec.breaking) {
        y = drawBreakingBand(ctx, spec, u, pal.band);
    } else {
        ctx.fillStyle = pal.mark;
        ctx.fillRect(0, 0, W, 14 * u);
        y = 14 * u;
    }
    y += m * (landscape ? 0.55 : 0.8);
    const brandEnd = drawBrand(ctx, spec, m, y, 60 * u, pal.fg);
    if (spec.kicker) {
        const kicker = fitLine(ctx, spec.kicker, 700, 28 * u, BRAND.sans, W - m - brandEnd - 40 * u);
        ctx.fillStyle = pal.dark ? '#ffffff' : BRAND.accent;
        ctx.fillText(kicker.lines[0], W - m - ctx.measureText(kicker.lines[0]).width, y + 40 * u);
    }
    y += 60 * u + m * (landscape ? 0.35 : 0.6);

    if (spec.showTitle !== false && spec.title) {
        const tall = H / W > 1.2;
        const head = fitText(ctx, spec.title, {
            family: BRAND.serif, weight: 800, maxWidth: W - 2 * m, maxLines: landscape ? 1 : tall ? 3 : 2,
            maxSize: (landscape ? 46 : tall ? 60 : 50) * u * (spec.headlineScale || 1), minSize: 34 * u, lineHeight: 1.36,
        });
        if (head.lines.at(-1)?.endsWith('…')) clipped.push(spec.title);
        ctx.fillStyle = pal.fg;
        ctx.font = font(800, head.size, BRAND.serif);
        drawLines(ctx, head.lines, m, y + head.size * 0.95, head.lineHeight, pal.hi);
        y += head.lines.length * head.lineHeight + m * (landscape ? 0.25 : 0.4);
    }

    const footerRuleY = H - m * (landscape ? 0.6 : 1) - 46 * u;
    drawFooter(ctx, spec, m, u, footerRuleY, pal.muted, pal.rule, spec.date, spec.url || BRAND.url);
    return { x: m, y, w: W - 2 * m, h: footerRuleY - m * (landscape ? 0.4 : 0.5) - y, pal, landscape };
}

function renderQuote(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    const { dark, bg, fg, muted: mutedFg, rule: ruleColor, mark, hi } = quotePalette(spec);
    const landscape = H / W < 0.8;
    const tall = H / W > 1.5;

    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);
    if (spec.photo && spec.photo.image && dark) {
        // Photo as a muted backdrop: cover, then a wash of the background colour so the quote stays readable.
        drawCover(ctx, spec.photo.image, 0, 0, W, H, 0.5, spec.photo.focalY ?? 0.5);
        ctx.fillStyle = rgba(bg, 0.82 + 0.15 * (spec.photo.darken ?? 0.5));
        ctx.fillRect(0, 0, W, H);
    }
    ctx.fillStyle = mark;
    ctx.fillRect(0, 0, 14 * u, H);

    const left = m + 14 * u;
    const maxWidth = W - left - m;
    const footerRuleY = H - m - 46 * u;

    // Opening quotation mark as a large accent ornament.
    drawMark(ctx, left, m, 92 * u, mark);

    const speaker = spec.speakers?.[0] || {};
    const portrait = hasPhoto(speaker);
    const attribution = [speaker.name, speaker.title].map((t) => String(t ?? '').trim()).filter(Boolean).join(', ');
    const r = (tall ? 96 : 78) * u;
    // "— Name, title" on one line if it fits, else the title goes under the name.
    ctx.font = font(600, 30 * u, BRAND.sans);
    const oneLine = ctx.measureText(`— ${attribution}`).width <= maxWidth;
    const credit = speaker.name ? speaker : { name: speaker.title };
    const creditH = portrait || oneLine ? 32 * u : nameHeight(ctx, credit, 34 * u, maxWidth - 24 * u);
    const attributionH = portrait ? 34 * u + 2 * r : attribution ? 36 * u + creditH : 0;
    const bodyTop = m + 124 * u;
    const bodyBottom = footerRuleY - 64 * u - 28 * u - m * 0.8;
    // Without a named speaker the standfirst may stand in; it must never be put in someone's mouth.
    const words = bareQuote(speaker.quote) || (attribution || portrait ? 'উদ্ধৃতি লিখুন' : spec.subtitle || spec.title);
    const quote = fitText(ctx, words, {
        family: BRAND.serif, weight: 700, maxWidth, maxLines: landscape ? 4 : tall ? 9 : 6,
        maxSize: (landscape ? 70 : 84) * u * (spec.headlineScale || 1), minSize: 36 * u, lineHeight: 1.42,
        maxHeight: bodyBottom - bodyTop - attributionH,
    });
    if (quote.lines.at(-1)?.endsWith('…') && !words.endsWith('…')) clipped.push(words);
    const qLH = quote.lineHeight;
    const blockH = quote.lines.length * qLH + attributionH;
    let y = bodyTop + Math.max(0, (bodyBottom - bodyTop - blockH) * 0.3);

    ctx.fillStyle = fg;
    ctx.font = font(700, quote.size, BRAND.serif);
    y = drawLines(ctx, quote.lines, left, y + quote.size * 0.85, qLH, hi) - qLH + quote.size * 0.45;
    if (portrait) {
        y += 34 * u;
        drawPortrait(ctx, speaker, left + r, y + r, r, u, mark);
        drawName(ctx, speaker, left + 2 * r + 26 * u, y + r, maxWidth - 2 * r - 26 * u, 36 * u, { fg, muted: mutedFg });
    } else if (attribution) {
        y += 36 * u;
        ctx.fillStyle = mark;
        if (oneLine) {
            ctx.font = font(600, 30 * u, BRAND.sans);
            ctx.fillText(`— ${attribution}`, left, y + 30 * u);
        } else {
            ctx.fillRect(left, y + 4 * u, 7 * u, creditH - 8 * u);
            drawName(ctx, credit, left + 24 * u, y + creditH / 2, maxWidth - 24 * u, 34 * u, { fg, muted: mutedFg });
        }
    }

    drawBrand(ctx, spec, left, footerRuleY - 64 * u - 28 * u, 64 * u, fg);
    drawFooter(ctx, spec, m, u, footerRuleY, mutedFg, ruleColor, spec.kicker || spec.date, spec.url || BRAND.url);
}

/* The four single-speaker layouts below share these pieces. */

/** The speaker's photo cropped to the box, or a tinted field with a large mark without one. */
function fillPhoto(ctx, speaker, box, pal) {
    if (hasPhoto(speaker)) {
        ctx.fillStyle = '#d9d8d0';   // shows through a transparent cut-out
        ctx.fillRect(box.x, box.y, box.w, box.h);
        drawSpeakerPhoto(ctx, speaker, box.x, box.y, box.w, box.h);
        return;
    }
    ctx.fillStyle = pal.dark ? 'rgba(0,0,0,0.28)' : '#e9e7dd';
    ctx.fillRect(box.x, box.y, box.w, box.h);
    const h = Math.min(box.w, box.h) * 0.4;
    drawMark(ctx, box.x + (box.w - h * 1.56) / 2, box.y + (box.h - h) * 0.35, h, pal.dark ? 'rgba(255,255,255,0.22)' : rgba(BRAND.accent, 0.35));
}

/** Gradient of one colour, transparent → solid, from (x0,y0) to (x1,y1), painted over the box. */
function fadeTo(ctx, color, box, x0, y0, x1, y1) {
    const g = ctx.createLinearGradient(x0, y0, x1, y1);
    g.addColorStop(0, rgba(color, 0));
    g.addColorStop(1, rgba(color, 1));
    ctx.fillStyle = g;
    ctx.fillRect(box.x - 1, box.y - 1, box.w + 2, box.h + 2);   // and the soft edge of the photo below
}

/** Brand block whose right edge is at `right`. */
function drawBrandRight(ctx, spec, right, y, size, color) {
    ctx.font = font(700, size * 0.5, BRAND.sans);
    const logo = spec.showLogo !== false && spec.logo ? size * 1.28 : 0;
    drawBrand(ctx, spec, right - logo - ctx.measureText(spec.brandName || BRAND.name).width, y, size, color);
}

/** Date on the left and site address on the right of one line. */
function drawEnds(ctx, spec, x, w, baseline, u, color) {
    const url = spec.url || BRAND.url;
    ctx.fillStyle = color;
    ctx.font = font(600, 25 * u, BRAND.sans);
    if (spec.date) ctx.fillText(spec.date, x, baseline);
    ctx.font = font(700, 25 * u, BRAND.sans);
    ctx.fillText(url, x + w - ctx.measureText(url).width, baseline);
}

/** Text fitted into maxWidth × maxHeight at up to maxSize; the quote of a single-speaker card. */
function fitWords(ctx, spec, u, maxWidth, maxHeight, maxSize) {
    const text = bareQuote(spec.speakers?.[0]?.quote) || 'উদ্ধৃতি লিখুন';
    const [fit] = fitTogether(ctx, [{ text, maxWidth, maxHeight }], {
        family: BRAND.serif, weight: 700, maxSize: maxSize * u * (spec.headlineScale || 1), minSize: 30 * u, lineHeight: 1.42,
    });
    fit.height = fit.lines.length * fit.lineHeight;
    fit.text = text;
    return fit;
}

function drawWords(ctx, fit, x, y, color, highlight, centerWidth = 0) {
    ctx.fillStyle = color;
    ctx.font = font(700, fit.size, BRAND.serif);
    drawLines(ctx, fit.lines, x, y + fit.size * 0.95, fit.lineHeight, highlight, centerWidth);
}

/**
 * A background-free photo standing on `floor`, whole and bottom-anchored in the box; the
 * crop sliders move and enlarge it. It steps right, partly off the card if need be, to leave
 * the text that ends at `clear` alone.
 */
function drawFigure(ctx, photo, box, floor, maxWidth, clear = -Infinity) {
    const iw = photo.image.naturalWidth || photo.image.width;
    const ih = photo.image.naturalHeight || photo.image.height;
    const scale = Math.min(maxWidth / iw, box.h / ih) * (photo.zoom ?? 1);
    const w = iw * scale;
    const h = ih * scale;
    ctx.save();
    ctx.beginPath();
    ctx.rect(-1e4, box.y, 2e4, floor - box.y);   // may overhang sideways, never below the floor
    ctx.clip();
    const drop = Math.max(0, h - box.h) * (1 - (photo.focalY ?? 0.25));
    const shift = ((photo.focalX ?? 0.5) - 0.5) * box.w * 0.6;
    const left = box.x + (box.w - w) / 2;
    const aside = Math.min(Math.max(0, clear - left), w * 0.18);
    ctx.drawImage(photo.image, left + aside + shift, floor - h + drop, w, h);
    ctx.restore();
}

function startQuoteCard(ctx, spec, u) {
    const { w: W, h: H } = spec.format;
    const pal = quotePalette(spec);
    ctx.fillStyle = pal.bg;
    ctx.fillRect(0, 0, W, H);
    return {
        W, H, pal, landscape: H / W < 0.8, tall: H / W > 1.2,
        speaker: spec.speakers?.[0] || {},
        band: spec.breaking ? 64 * u : 0,
        nameSize: 36 * u,
    };
}

/** Tall photo with the quote on a solid block that is itself shaped like a quotation mark. */
function renderBlock(ctx, spec, u, m) {
    const { W, H, pal, landscape, tall, speaker, band, nameSize } = startQuoteCard(ctx, spec, u);
    // The words cover the lower right, so the speaker is framed up and to the left of them.
    const photo = landscape
        ? { x: 0, y: band, w: W * 0.5, h: H - band }
        : { x: -W * 0.1, y: band, w: W * 0.72, h: (H - band) * (tall ? 0.84 : 0.8) };
    fillPhoto(ctx, speaker, photo, pal);
    // The photo melts into the colour before the footer.
    const footY = H - 34 * u;
    const photoEnd = landscape ? H - 40 * u : photo.y + photo.h;
    const fade = landscape ? 190 * u : photo.h * 0.3;
    fadeTo(ctx, pal.bg, { ...photo, y: photoEnd - fade, h: photo.y + photo.h - photoEnd + fade }, 0, photoEnd - fade, 0, photoEnd);

    const right = W - m;
    const left = W * (landscape ? 0.36 : tall ? 0.27 : 0.34);
    const w = right - left;
    const pad = 38 * u;
    const nameH = nameHeight(ctx, speaker, nameSize, w - 2 * pad - 24 * u);
    const bottom = H - 100 * u;
    const tailW = Math.min(w * (landscape || tall ? 0.44 : 0.34), 300 * u);
    const tailH = tailW * (landscape ? 0.62 : 0.86);
    const headerBottom = band + m * 0.8 + 56 * u;
    const top = landscape ? headerBottom + 6 * u : tall ? H * 0.36 : H * 0.27;
    const fit = fitWords(ctx, spec, u, w - 2 * pad, bottom - top - tailH - 2 * pad - 24 * u - nameH, tall ? 66 : 56);
    const bodyH = 2 * pad + fit.height + 24 * u + nameH;
    const y = bottom - bodyH;

    // Body plus the curved tail rising from its left edge.
    ctx.fillStyle = pal.block;
    ctx.beginPath();
    ctx.moveTo(left + tailW, y - tailH);
    ctx.bezierCurveTo(left + tailW * 0.42, y - tailH, left, y - tailH * 0.55, left, y);
    ctx.lineTo(left, bottom);
    ctx.lineTo(right, bottom);
    ctx.lineTo(right, y);
    ctx.lineTo(left + tailW * 0.56, y);
    ctx.bezierCurveTo(left + tailW * 0.56, y - tailH * 0.32, left + tailW * 0.74, y - tailH * 0.46, left + tailW, y - tailH * 0.46);
    ctx.closePath();
    ctx.fill();
    drawWords(ctx, fit, left + pad, y + pad, pal.onBlock, pal.onBlockHi);
    const ny = bottom - pad - nameH;
    ctx.fillStyle = pal.blockMark;
    ctx.fillRect(left + pad, ny + 4 * u, 7 * u, nameH - 8 * u);
    drawName(ctx, speaker, left + pad + 24 * u, ny + nameH / 2, w - 2 * pad - 24 * u, nameSize, blockPalette(pal));

    if (band) drawBreakingBand(ctx, spec, u, pal.band);
    drawBrandRight(ctx, spec, right, band + m * 0.8, 56 * u, pal.fg);
    drawEnds(ctx, spec, m, W - 2 * m, footY, u, pal.fg);
}

/** Speaker standing on a solid colour field, cut out when the photo has no background. */
function renderCutout(ctx, spec, u, m) {
    const { W, H, pal, landscape, tall, speaker, band, nameSize } = startQuoteCard(ctx, spec, u);
    const barH = 76 * u;
    const barY = H - barH - m * (landscape ? 0.35 : 0.6);
    const headY = band + m * (landscape ? 0.7 : 0.9);
    const colW = W * (landscape ? 0.53 : 0.52) - m;
    const box = landscape
        ? { x: W * 0.54, y: band + m * 0.4, w: W * 0.46, h: barY - band - m * 0.4 }
        : { x: W * 0.46, y: H * (tall ? 0.3 : 0.2), w: W * 0.54, h: barY - H * (tall ? 0.3 : 0.2) };
    const photo = speaker.photo;
    if (hasPhoto(speaker) && photo.cutout) {
        const { width } = measureName(ctx, speaker, nameSize, colW - 24 * u);
        drawFigure(ctx, photo, box, barY + 2, box.w * (tall ? 1.25 : 1.15), m + width + 44 * u);
    } else {
        // An ordinary photo: bleed off the right edge and melt into the colour instead.
        const bleed = landscape ? { ...box, y: band, h: barY - band } : { ...box };
        if (!landscape) {
            bleed.w = W * 0.62;
            // A close-up is not enlarged until the head no longer fits.
            const aspect = photoAspect(speaker);
            if (aspect < 1.05) bleed.h = Math.min(box.h, bleed.w / (0.8 * aspect));
            bleed.y = barY - bleed.h;
        }
        const soft = bleed.w * (landscape ? 0.4 : 0.3);
        fillPhoto(ctx, speaker, bleed, pal);
        if (landscape && hasPhoto(speaker)) fadeTo(ctx, BRAND.ink, { ...bleed, h: 130 * u }, 0, bleed.y + 130 * u, 0, bleed.y - 130 * u);
        fadeTo(ctx, pal.bg, { ...bleed, w: soft + 2 }, bleed.x + soft, 0, bleed.x, 0);
        if (!landscape) fadeTo(ctx, pal.bg, { ...bleed, h: bleed.h * 0.18 }, 0, bleed.y + bleed.h * 0.17, 0, bleed.y);
    }

    const markH = (landscape ? 74 : 104) * u;
    drawMark(ctx, m, headY, markH, pal.mark);
    drawBrandRight(ctx, spec, W - m, headY, 56 * u, landscape && hasPhoto(speaker) && !photo.cutout ? '#ffffff' : pal.fg);

    const top = headY + markH + 26 * u;
    const nameH = nameHeight(ctx, speaker, nameSize, colW - 24 * u);
    const bottom = barY - 30 * u;
    const fit = fitWords(ctx, spec, u, colW, bottom - top - nameH - 30 * u, tall ? 64 : 56);
    const y = top + Math.max(0, (bottom - top - fit.height - nameH - 30 * u) * (tall ? 0.35 : 0.4));
    drawWords(ctx, fit, m, y, pal.fg, pal.hi);
    const ny = y + fit.height + 30 * u;
    ctx.fillStyle = pal.mark;
    ctx.fillRect(m, ny + 4 * u, 7 * u, nameH - 8 * u);
    drawName(ctx, speaker, m + 24 * u, ny + nameH / 2, colW - 24 * u, nameSize, pal);

    // Solid bar across the foot, with a short piece returning at the left edge.
    ctx.fillStyle = pal.block;
    ctx.fillRect(0, barY, m * 0.6, barH);
    ctx.fillRect(m, barY, W - m, barH);
    drawEnds(ctx, spec, m + 28 * u, W - 2 * m - 28 * u, barY + barH * 0.62, u, pal.onBlock);
    if (band) drawBreakingBand(ctx, spec, u, pal.band);
}

/** Photo cropped to a square with a curved tail, fading into the block colour. */
function renderShape(ctx, spec, u, m) {
    const { W, H, pal, landscape, tall, speaker, band, nameSize } = startQuoteCard(ctx, spec, u);
    const footY = H - m * 0.75;
    const top = band + m;
    const w = W * (landscape ? 0.36 : tall ? 0.56 : 0.44);
    const h = landscape ? footY - 60 * u - top : tall ? H * (H / W > 1.5 ? 0.46 : 0.52) : footY - 80 * u - top;
    const knee = 0.68;      // where the square ends and the tail begins
    const tailRight = 0.8;
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(m, top);
    ctx.lineTo(m + w, top);
    ctx.lineTo(m + w, top + h * knee);
    ctx.lineTo(m + w * tailRight, top + h * knee);
    ctx.lineTo(m + w * tailRight, top + h);
    ctx.bezierCurveTo(m + w * 0.36, top + h, m, top + h * 0.86, m, top + h * knee);
    ctx.closePath();
    ctx.clip();
    const box = { x: m, y: top, w, h };
    fillPhoto(ctx, speaker, box, pal);
    fadeTo(ctx, pal.block, box, 0, top + h * 0.55, 0, top + h * 1.05);
    ctx.restore();

    const x = m + w * (tall ? tailRight : 1) + 40 * u;
    const colW = W - m - x;
    drawBrandRight(ctx, spec, W - m, top, 56 * u, pal.fg);

    const markH = (landscape ? 62 : 84) * u;
    const nameH = nameHeight(ctx, speaker, nameSize, colW);
    const y0 = tall ? top + h * knee + 36 * u : top + 56 * u + 34 * u;
    const y1 = footY - (landscape ? 56 : 76) * u;
    const rest = markH + 24 * u + 54 * u + nameH;
    const fit = fitWords(ctx, spec, u, colW, y1 - y0 - rest, tall ? 58 : 54);
    let y = y0 + Math.max(0, (y1 - y0 - rest - fit.height) * (tall ? 0.3 : 0.5));
    drawMark(ctx, x, y, markH, pal.mark);
    y += markH + 24 * u;
    drawWords(ctx, fit, x, y, pal.fg, pal.hi);
    y += fit.height + 26 * u;
    ctx.fillStyle = pal.mark;
    ctx.fillRect(x, y, colW, 3 * u);
    drawName(ctx, speaker, x, y + 28 * u + nameH / 2, colW, nameSize, pal);

    if (band) drawBreakingBand(ctx, spec, u, pal.band);
    drawEnds(ctx, spec, m, W - 2 * m, footY + 8 * u, u, pal.muted);
}

/** Full-width quote with the speaker standing under it on a slanted colour field. */
function renderTopline(ctx, spec, u, m) {
    const { W, H, pal, landscape, tall, speaker, band, nameSize } = startQuoteCard(ctx, spec, u);
    const nameW = W * (landscape ? 0.55 : 0.46) - m;
    const nameH = nameHeight(ctx, speaker, nameSize, nameW);
    const slantL = H - Math.max((landscape ? 170 : 215) * u, nameH + 84 * u);
    const slantR = slantL - W * 0.09;
    const headY = band + m * (landscape ? 0.6 : 0.8);
    const slant = () => {
        ctx.fillStyle = pal.block;
        ctx.beginPath();
        ctx.moveTo(0, slantL);
        ctx.lineTo(W, slantR);
        ctx.lineTo(W, H);
        ctx.lineTo(0, H);
        ctx.closePath();
        ctx.fill();
    };

    // The words come first: the speaker gets the height the quote leaves, within limits.
    const markH = (landscape ? 52 : 70) * u;
    const top = headY + 56 * u + (landscape ? 18 : 34) * u;
    const colW = landscape ? W * 0.58 - m : W - 2 * m;
    const minPhoto = landscape ? 0 : H * (tall ? 0.4 : 0.36);
    const lowest = landscape ? slantL - W * 0.05 - 8 * u : H - 76 * u - minPhoto;
    const fit = fitWords(ctx, spec, u, colW, lowest - top - markH - 20 * u, tall ? 70 : 60);
    const textEnd = top + markH + 20 * u + fit.height;

    const photoTop = landscape ? band + m * 0.4 : Math.max(textEnd + 10 * u, H * 0.36);
    const box = { x: W * (landscape ? 0.6 : 0.44), y: photoTop, w: W * (landscape ? 0.4 : 0.56), h: H - photoTop };
    if (hasPhoto(speaker) && speaker.photo.cutout) {
        slant();
        drawFigure(ctx, speaker.photo, box, H, box.w * 1.2, m + measureName(ctx, speaker, nameSize, nameW).width + 20 * u);
    } else {
        // Only the part above the colour field shows, so the photo is framed for that part.
        const h = slantL - W * 0.06 - photoTop + 24 * u;
        const w = Math.min(box.w, h * Math.max(1.2, photoAspect(speaker)));
        const seen = { x: W - w, y: photoTop, w, h };
        fillPhoto(ctx, speaker, seen, pal);
        fadeTo(ctx, pal.bg, { ...seen, x: seen.x - 1, w: w * 0.3 }, seen.x + w * 0.28, 0, seen.x, 0);
        if (!landscape) fadeTo(ctx, pal.bg, { ...seen, y: photoTop - 1, h: h * 0.14 }, 0, photoTop + h * 0.13, 0, photoTop);
        slant();
    }

    drawMark(ctx, m, top, markH, pal.mark);
    drawWords(ctx, fit, m, top + markH + 20 * u, pal.fg, pal.hi);

    // Header: date on a short rule, brand on the left.
    drawBrand(ctx, spec, m, headY, 56 * u, pal.fg);
    if (spec.date && !landscape) {
        ctx.font = font(600, 26 * u, BRAND.sans);
        const w = ctx.measureText(spec.date).width;
        ctx.fillStyle = pal.fg;
        ctx.fillText(spec.date, W - m - w, headY + 34 * u);
        ctx.fillStyle = pal.mark;
        ctx.fillRect(W - m - w, headY + 48 * u, w * 0.45, 5 * u);
    }

    // Name and address on the colour field, clear of the speaker.
    const ny = slantL + 14 * u;
    drawName(ctx, speaker, m, ny + nameH / 2, nameW, nameSize, blockPalette(pal));
    ctx.fillStyle = pal.onBlockMuted;
    ctx.font = font(600, 25 * u, BRAND.sans);
    ctx.fillText(spec.url || BRAND.url, m, H - 30 * u);
    if (band) drawBreakingBand(ctx, spec, u, pal.band);
}

/** News card: photo above (left on a landscape card), centred headline on a solid panel. */
function renderPanel(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    const pal = quotePalette(spec);
    const landscape = H / W < 0.8;
    const tall = H / W > 1.2;
    const band = spec.breaking ? 64 * u : 0;
    ctx.fillStyle = pal.bg;
    ctx.fillRect(0, 0, W, H);
    const photo = landscape ? { x: 0, y: band, w: W * 0.48, h: H - band } : { x: 0, y: band, w: W, h: H * (tall ? 0.56 : 0.52) - band };
    const pictured = !!(spec.photo && spec.photo.image);
    if (pictured) {
        fillPhoto(ctx, { photo: { image: spec.photo.image, focalY: spec.photo.focalY ?? 0.5 } }, photo, pal);
    } else {
        // Most agency stories have no photo: the section name takes the field instead.
        ctx.save();
        ctx.beginPath();
        ctx.rect(photo.x, photo.y - 1, photo.w, photo.h + 1);
        ctx.clip();
        ctx.fillStyle = pal.block;
        ctx.fillRect(photo.x, photo.y - 1, photo.w, photo.h + 1);
        ctx.fillStyle = rgba(pal.onBlock, 0.07);
        for (const r of [0.75, 0.48]) {
            ctx.beginPath();
            ctx.arc(photo.x + photo.w, photo.y + photo.h, photo.w * r, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.restore();
        const label = fitLine(ctx, spec.kicker || spec.brandName || BRAND.name, 800, 130 * u, BRAND.serif, photo.w - 2 * m);
        ctx.fillStyle = pal.onBlock;
        const text = label.lines[0] || '';
        ctx.fillText(text, photo.x + (photo.w - ctx.measureText(text).width) / 2, photo.y + photo.h * (landscape ? 0.5 : 0.45) + label.size * 0.3);
    }
    if (band) drawBreakingBand(ctx, spec, u, pal.band);

    const px = landscape ? photo.w : 0;
    const pw = W - px;
    const inner = pw - 2 * m;
    const brandSize = 62 * u;
    ctx.font = font(700, brandSize * 0.5, BRAND.sans);
    const logo = spec.showLogo !== false && spec.logo ? brandSize * 1.28 : 0;
    const brandW = logo + ctx.measureText(spec.brandName || BRAND.name).width;
    const brandY = landscape ? band + m * 0.8 : photo.y + photo.h - brandSize / 2 - 14 * u;
    if (landscape) {
        ctx.fillStyle = pal.mark;
        ctx.fillRect(photo.w, band, 10 * u, H - band);
    } else {
        // The brand sits on the seam, on a plate of the panel colour between two rules.
        ctx.fillStyle = pal.mark;
        ctx.fillRect(0, photo.y + photo.h, W, 8 * u);
        ctx.fillStyle = pal.bg;
        ctx.beginPath();
        ctx.roundRect((W - brandW) / 2 - 32 * u, brandY - 14 * u, brandW + 64 * u, brandSize + 36 * u, 18 * u);
        ctx.fill();
    }
    drawBrand(ctx, spec, px + (pw - brandW) / 2, brandY, brandSize, pal.fg);

    const footY = H - m * 0.7;
    const top = brandY + brandSize + (landscape ? 24 : 40) * u;
    const bottom = footY - 56 * u;
    const cta = spec.cta ? 58 * u : 0;
    const kickerH = spec.kicker && pictured ? 46 * u : 0;
    const gap = cta ? 30 * u : 0;
    const head = fitText(ctx, spec.title, {
        family: BRAND.serif, weight: 800, maxWidth: inner, maxLines: landscape ? 5 : tall ? 5 : 3,
        maxSize: (landscape ? 76 : H / W > 1.5 ? 98 : tall ? 80 : 68) * u * (spec.headlineScale || 1), minSize: 34 * u,
        maxHeight: bottom - top - cta - gap - kickerH,
    });
    if (head.lines.at(-1)?.endsWith('…')) clipped.push(spec.title);
    const headH = head.lines.length * head.lineHeight;
    let y = top + Math.max(0, (bottom - top - headH - cta - gap - kickerH) / 2);
    if (kickerH) {
        ctx.font = font(700, 29 * u, BRAND.sans);
        ctx.fillStyle = pal.hi;
        ctx.fillText(spec.kicker, px + (pw - ctx.measureText(spec.kicker).width) / 2, y + 28 * u);
        y += kickerH;
    }
    ctx.fillStyle = pal.fg;
    ctx.font = font(800, head.size, BRAND.serif);
    drawLines(ctx, balance(ctx, spec.title, head, 800, BRAND.serif, inner).lines, px + m, y + head.size * 0.95, head.lineHeight, pal.hi, inner);
    y += headH + gap;
    if (cta) {
        ctx.font = font(700, 28 * u, BRAND.sans);
        const w = ctx.measureText(spec.cta).width + 64 * u;
        ctx.fillStyle = pal.block;
        ctx.beginPath();
        ctx.roundRect(px + (pw - w) / 2, y, w, cta, cta / 2);
        ctx.fill();
        ctx.fillStyle = pal.onBlock;
        ctx.fillText(spec.cta, px + (pw - w) / 2 + 32 * u, y + cta * 0.67);
    }
    drawEnds(ctx, spec, px + m, inner, footY + 8 * u, u, pal.muted);
}

/** Rounded photo panel that turns into solid colour under a centred quote; name on a pill. */
function renderFrame(ctx, spec, u, m) {
    const { W, H, pal, landscape, tall, speaker, band, nameSize } = startQuoteCard(ctx, spec, u);
    const headY = band + m * 0.65;
    const textW = landscape ? (W - 2 * m) * 0.58 - 40 * u : W - 2 * m - 96 * u;
    const label = measureName(ctx, speaker, nameSize, textW - 84 * u);
    const pillH = label.height + 26 * u;
    const footY = H - m * 0.6;
    const box = { x: m, y: headY + 56 * u + 26 * u, w: W - 2 * m, h: 0 };
    box.h = footY - (landscape ? 34 : 48) * u - pillH / 2 - box.y;

    ctx.save();
    ctx.beginPath();
    ctx.roundRect(box.x, box.y, box.w, box.h, 44 * u);
    ctx.clip();
    ctx.fillStyle = pal.block;
    ctx.fillRect(box.x, box.y, box.w, box.h);
    const text = landscape
        ? { x: box.x + box.w * 0.42, w: textW, top: box.y + 26 * u }
        : { x: box.x + 48 * u, w: textW, top: box.y + box.h * 0.52 };
    const photo = landscape ? { ...box, w: box.w * 0.46 } : { ...box, h: box.h * (tall ? 0.68 : 0.66) };
    if (!landscape && hasPhoto(speaker)) {
        // An upright photo stays narrower than the panel, which keeps the head whole.
        photo.w = Math.min(box.w, photo.h * Math.max(1.15, photoAspect(speaker)));
        photo.x += (box.w - photo.w) / 2;
    }
    fillPhoto(ctx, speaker, photo, pal);
    if (landscape) {
        fadeTo(ctx, pal.block, { ...photo, w: photo.w + 2 }, photo.x + photo.w * 0.6, 0, photo.x + photo.w * 0.98, 0);
    } else {
        fadeTo(ctx, pal.block, { ...photo, h: photo.h + 2 }, 0, photo.y + photo.h * 0.64, 0, photo.y + photo.h * 0.96);
        const side = photo.w * 0.18;
        if (photo.w < box.w - 2) {
            fadeTo(ctx, pal.block, { ...photo, w: side }, photo.x + side, 0, photo.x, 0);
            fadeTo(ctx, pal.block, { ...photo, x: photo.x + photo.w - side, w: side }, photo.x + photo.w - side, 0, photo.x + photo.w, 0);
        }
    }
    ctx.restore();

    const markH = (landscape ? 60 : 88) * u;
    const bottom = box.y + box.h - pillH / 2 - 18 * u;
    const fit = fitWords(ctx, spec, u, text.w, bottom - text.top - markH - 18 * u, tall ? 64 : 56);
    const y = text.top + Math.max(0, (bottom - text.top - markH - 18 * u - fit.height) / 2);
    drawMark(ctx, text.x + (text.w - markH * 1.555) / 2, y, markH, pal.blockMark);
    drawWords(ctx, balance(ctx, fit.text, fit, 700, BRAND.serif, text.w), text.x, y + markH + 18 * u, pal.onBlock, pal.onBlockHi, text.w);

    // The pill straddles the panel's lower edge, centred under the quote.
    const pillW = label.width + 84 * u;
    const cx = text.x + text.w / 2;
    const cy = box.y + box.h;
    const onInk = pal.bg === BRAND.ink;
    ctx.fillStyle = onInk ? '#ffffff' : BRAND.ink;
    ctx.strokeStyle = pal.bg;
    ctx.lineWidth = 6 * u;
    ctx.beginPath();
    ctx.roundRect(cx - pillW / 2, cy - pillH / 2, pillW, pillH, pillH / 2);
    if (speaker.name) {
        ctx.stroke();
        ctx.fill();
        drawName(ctx, speaker, cx, cy, textW - 84 * u, nameSize, onInk ? { fg: BRAND.ink, muted: BRAND.muted } : { fg: '#ffffff', muted: 'rgba(255,255,255,0.78)' }, 'center');
    }

    drawBrand(ctx, spec, m, headY, 56 * u, pal.fg);
    if (spec.kicker) {
        ctx.fillStyle = pal.fg;
        ctx.font = font(700, 27 * u, BRAND.sans);
        ctx.fillText(spec.kicker, W - m - ctx.measureText(spec.kicker).width, headY + 38 * u);
    }
    if (band) drawBreakingBand(ctx, spec, u, pal.band);
    drawEnds(ctx, spec, m, W - 2 * m, footY + 8 * u, u, pal.muted);
}

/**
 * Two or three people, one panel each: columns on a landscape card, rows otherwise. All
 * quotes share one font size so no side looks louder than the other.
 */
function renderPanels(ctx, spec, u, m) {
    const all = spec.speakers || [];
    // Grows with the people filled in, but always shows at least two.
    const filled = all.filter((s) => s.quote || s.name || hasPhoto(s));
    const people = filled.length >= 2 ? filled : [all[0] || {}, all[1] || {}];
    const { x, y, w, h, pal, landscape } = quoteFrame(ctx, spec, u, m);
    const n = people.length;
    const gap = 22 * u;
    const pw = landscape ? (w - gap * (n - 1)) / n : w;
    const ph = landscape ? h : (h - gap * (n - 1)) / n;
    const portraits = people.some(hasPhoto);
    // Side by side (portrait left, words right) only in a wide, low panel.
    const wide = portraits && ph < pw * 0.5;
    const pad = (n === 3 && wide ? 15 : n === 3 || wide ? 22 : 32) * u;
    const footGap = (n === 3 && wide ? 8 : 16) * u;
    const r = !portraits ? 0 : wide ? Math.min((ph - 2 * pad) / 2, 92 * u) : (n === 3 && landscape ? 44 : landscape ? 56 : 72) * u;

    const compose = (nameSize) => people.map((s, i) => {
        const px = landscape ? x + i * (pw + gap) : x;
        const py = landscape ? y : y + i * (ph + gap);
        const tx = px + pad + (wide ? 2 * r + 28 * u : 0);
        const maxWidth = px + pw - pad - tx;
        const nameW = portraits && !wide ? maxWidth - 2 * r - 18 * u : maxWidth;
        // A low panel puts name and title on one line when they fit, leaving height for the quote.
        const inline = !landscape && ph < pw * 0.5 && inlineNameWidth(ctx, s, nameSize) <= maxWidth;
        const nameH = inline ? nameSize * 1.35 : nameHeight(ctx, s, nameSize, nameW);
        const footH = wide ? nameH : Math.max(nameH, 2 * r);
        return { s, px, py, tx, inline, nameW, footH, text: s.quote ? quoted(s.quote) : 'উদ্ধৃতি লিখুন', maxWidth, maxHeight: ph - 2 * pad - footH - footGap };
    });
    const fitWith = (nameSize) => {
        const layout = compose(nameSize);
        const fits = fitTogether(ctx, layout, {
            family: BRAND.serif, weight: 700, maxSize: 44 * u * (spec.headlineScale || 1), minSize: 25 * u, lineHeight: 1.42,
        });
        return { nameSize, layout, fits };
    };
    // Three people get smaller names, unless their quotes leave room for full-size ones.
    const kept = clipped.length;
    let chosen = fitWith(32 * u);
    if (n === 3 && !(landscape && chosen.fits[0].size >= 40 * u)) {
        clipped.length = kept;
        chosen = fitWith(28 * u);
    }
    const { nameSize, layout, fits } = chosen;

    layout.forEach((b, i) => {
        ctx.save();
        ctx.beginPath();
        ctx.roundRect(b.px, b.py, pw, ph, 14 * u);
        ctx.clip();
        ctx.fillStyle = pal.panel;
        ctx.fillRect(b.px, b.py, pw, ph);
        ctx.fillStyle = pal.mark;
        if (landscape) ctx.fillRect(b.px, b.py, pw, 7 * u);
        else ctx.fillRect(b.px, b.py, 8 * u, ph);
        ctx.restore();

        const quote = fits[i];
        const quoteH = quote.lines.length * quote.lineHeight;
        // Columns pin the names to the bottom so they line up; rows centre the whole block.
        const slack = ph - 2 * pad - quoteH - footGap - b.footH;
        const ty = b.py + pad + (landscape ? 0 : Math.max(0, slack / 2));
        ctx.fillStyle = b.s.quote ? pal.fg : pal.muted;
        ctx.font = font(700, quote.size, BRAND.serif);
        drawLines(ctx, quote.lines, b.tx, ty + quote.size * 0.95, quote.lineHeight, pal.hi);
        const footTop = landscape ? b.py + ph - pad - b.footH : ty + quoteH + footGap;
        const footMid = footTop + b.footH / 2;
        if (wide) drawPortrait(ctx, b.s, b.px + pad + r, b.py + ph / 2, r, u, pal.mark);
        if (b.inline) {
            drawInlineName(ctx, b.s, b.tx, footMid, nameSize, pal);
        } else if (portraits && !wide) {
            drawPortrait(ctx, b.s, b.tx + r, footMid, r, u, pal.mark);
            drawName(ctx, b.s, b.tx + 2 * r + 18 * u, footMid, b.nameW, nameSize, pal);
        } else {
            drawName(ctx, b.s, b.tx, footMid, b.nameW, nameSize, pal);
        }
    });
}

/**
 * A statement and its reply, each on its own half of the card. Every divider (spec.split) is
 * symmetric about the centre, so both sides get exactly the same area, and the two quotes
 * share one font size: the layout itself never takes a side.
 */
function renderCounter(ctx, spec, u, m) {
    const { w: W, h: H } = spec.format;
    const pal = quotePalette(spec);
    const landscape = H / W < 0.8;
    const tall = H / W > 1.2;
    const story = H / W > 1.5;
    const split = SPLITS[spec.split] ? spec.split : 'diagonal';
    // Headline and footer strips, in the colour that neither half uses.
    const strip = pal.bg === BRAND.ink
        ? { bg: '#ffffff', fg: BRAND.ink, muted: BRAND.muted, hi: BRAND.accent }
        : { bg: BRAND.ink, fg: '#ffffff', muted: 'rgba(255,255,255,0.75)', hi: BRAND.highlight };

    ctx.fillStyle = strip.bg;   // under everything, so no seam between the fields can show through
    ctx.fillRect(0, 0, W, H);
    let top = spec.breaking ? drawBreakingBand(ctx, spec, u, pal.band) : 0;
    if (spec.showTitle !== false && spec.title) {
        const head = fitText(ctx, spec.title, {
            family: BRAND.serif, weight: 800, maxWidth: W - 2 * m, maxLines: landscape ? 1 : 2,
            maxSize: (landscape || !tall ? 46 : 54) * u, minSize: 32 * u, lineHeight: 1.36,
        });
        if (wasCut(head, spec.title)) clipped.push(spec.title);
        const pad = (landscape ? 14 : tall ? 28 : 20) * u;
        const kickerH = spec.kicker && !landscape ? 40 * u : 0;
        const h = 2 * pad + kickerH + head.lines.length * head.lineHeight;
        ctx.fillStyle = strip.bg;
        ctx.fillRect(0, top, W, h);
        if (kickerH) {
            ctx.font = font(700, 27 * u, BRAND.sans);
            ctx.fillStyle = strip.hi;
            ctx.fillText(spec.kicker, (W - ctx.measureText(spec.kicker).width) / 2, top + pad + 25 * u);
        }
        ctx.fillStyle = strip.fg;
        ctx.font = font(800, head.size, BRAND.serif);
        drawLines(ctx, balance(ctx, spec.title, head, 800, BRAND.serif, W - 2 * m).lines, m, top + pad + kickerH + head.size * 0.97, head.lineHeight, strip.hi, W - 2 * m);
        top += h;
    }
    const footH = (landscape ? 66 : 84) * u;
    const bottom = H - footH;
    ctx.fillStyle = strip.bg;
    ctx.fillRect(0, bottom, W, footH);
    const brandSize = 50 * u;
    drawBrand(ctx, spec, m, bottom + (footH - brandSize) / 2, brandSize, strip.fg);
    const url = spec.url || BRAND.url;
    const baseline = bottom + footH / 2 + 9 * u;
    ctx.font = font(700, 25 * u, BRAND.sans);
    ctx.fillStyle = strip.fg;
    const urlX = W - m - ctx.measureText(url).width;
    ctx.fillText(url, urlX, baseline);
    if (spec.date) {
        ctx.font = font(400, 25 * u, BRAND.sans);
        ctx.fillStyle = strip.muted;
        const date = `${spec.date}  ·  `;
        ctx.fillText(date, urlX - ctx.measureText(date).width, baseline);
    }

    // The divider. `upright` runs top → bottom (halves side by side), else left → right.
    const S = bottom - top;
    const upright = split === 'sides' || (landscape && split !== 'stacked');
    const tilt = split === 'diagonal' ? (upright || !tall ? 0.08 : 0.095) : 0;
    const seamX = (y) => W / 2 + tilt * W * (1 - (2 * (y - top)) / S);
    const seamY = (x) => top + S / 2 + tilt * S * (1 - (2 * x) / W);
    // Beside the words, under (or over) the photo: 0.4–0.45 of the width is photo when stacked.
    const tail = split === 'speech' ? { at: tall ? 0.355 : 0.305, base: 92 * u, tip: (upright ? 46 : 62) * u } : null;
    let seam;
    if (upright) {
        seam = [[seamX(top), top], [seamX(bottom), bottom]];
        if (tail) {
            const a = top + S * 0.2;
            const b = bottom - S * 0.2;
            const x = W / 2;
            seam.splice(1, 0, [x, a], [x + tail.tip, a + tail.base * 0.12], [x, a + tail.base], [x, b - tail.base], [x - tail.tip, b - tail.base * 0.12], [x, b]);
        }
    } else {
        seam = [[0, seamY(0)], [W, seamY(W)]];
        if (tail) {
            const a = W * tail.at;
            const y = top + S / 2;
            seam.splice(1, 0, [a, y], [a + tail.base * 0.12, y - tail.tip], [a + tail.base, y], [W - a - tail.base, y], [W - a - tail.base * 0.12, y + tail.tip], [W - a, y]);
        }
    }
    const tracePath = (points) => {
        ctx.beginPath();
        points.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
    };

    const people = [spec.speakers?.[0] || {}, spec.speakers?.[1] || {}];
    const photos = people.some(hasPhoto);
    const sides = [
        { color: pal.bg, mark: pal.mark, fg: pal.fg, muted: pal.muted, hi: pal.hi },
        { color: pal.block, mark: pal.blockMark, ...blockPalette(pal) },
    ];
    const pw = photos ? W * (landscape ? 0.28 : tall ? 0.45 : 0.4) : 0;     // photo width when stacked
    const photoH = photos ? S * (landscape ? 0.54 : 0.5) : 0;               // photo height when side by side
    const pad = (landscape ? 32 : tall || !tilt ? 48 : 38) * u;   // clears the arrows on the divider
    const quoteGap = (landscape ? 14 : tall ? 24 : 18) * u;
    // Tags naming the two statements: by the divider when side by side, on the photo's outer
    // corner when stacked. Without photos: above the words, or beside the name (stacked
    // halves are too low for another row).
    const tagRow = photos || !upright ? 0 : 64 * u;
    const tags = people.map((s, i) => {
        const fit = fitLine(ctx, s.label || COUNTER_LABELS[i], 700, 25 * u, BRAND.sans, (upright ? W / 2 : pw || W / 2) - 100 * u);
        ctx.font = font(700, fit.size, BRAND.sans);
        return { text: fit.lines[0], size: fit.size, w: ctx.measureText(fit.lines[0]).width + 36 * u, h: 44 * u };
    });

    /** The part of a side-by-side half its photo gets: no wider than suits the picture. */
    const photoBox = (s, first) => {
        const middle = seamX(top + photoH / 2);
        const full = first ? { x: 0, w: seamX(top) } : { x: seamX(top + photoH), w: W - seamX(top + photoH) };
        const plain = hasPhoto(s) && !s.photo.cutout;
        const w = Math.min(full.w, photoH * Math.max(1.2, plain ? photoAspect(s) : 1));
        // A photo runs off the outer edge; a cut-out (or the mark standing in) is centred.
        const centred = (first ? middle : middle + W) / 2 - w / 2;
        const x = plain ? (first ? 0 : W - w) : Math.min(W - w, Math.max(0, centred));
        return { x, y: top, w, h: photoH, soft: w < full.w - 2 };
    };

    const kept = clipped.length;
    const compose = (nameSize) => {
        clipped.length = kept;   // forget what an earlier, larger attempt had to cut
        const halves = people.map((s, i) => {
            const first = i === 0;
            let photo;
            let text;
            if (upright) {
                photo = photoBox(s, first);
                const margin = landscape ? m : m * 0.75;
                const width = seamX(bottom) - margin - (photos ? 34 : 46) * u - (tail ? tail.tip : 0);
                text = { x: first ? margin : W - margin - width, w: width, y0: top + (photos ? photoH * 0.94 : pad), y1: bottom - (landscape ? 20 : 40) * u };
            } else {
                photo = first ? { x: 0, y: top, w: pw, h: seamY(0) - top } : { x: W - pw, y: seamY(W), w: pw, h: bottom - seamY(W) };
                const poke = tail && !photos ? tail.tip * 0.6 : 0;
                text = {
                    x: first && photos ? pw + 4 * u : m,
                    w: W - m - (photos ? pw + 4 * u : m),
                    y0: first ? top + pad : seamY(m) + pad + poke,
                    y1: first ? seamY(W - m) - pad - poke : bottom - pad,
                };
            }
            const nameW = text.w - 24 * u - (photos || upright ? 0 : tags[i].w + 20 * u);
            const nameH = nameHeight(ctx, s, nameSize, nameW);
            return {
                s, side: sides[i], photo, x: text.x, w: text.w, y0: text.y0 + tagRow, y1: text.y1, nameW, nameH,
                text: s.quote ? quoted(s.quote) : 'উদ্ধৃতি লিখুন',
                maxWidth: text.w, maxHeight: text.y1 - text.y0 - tagRow - quoteGap - nameH,
            };
        });
        if (upright) {
            // The names share a line, so the taller one sets the room both quotes have.
            const tallest = Math.max(...halves.map((b) => b.nameH));
            for (const b of halves) b.maxHeight = b.y1 - b.y0 - quoteGap - tallest;
        }
        const fits = fitTogether(ctx, halves, {
            family: BRAND.serif, weight: 700, minSize: 24 * u, lineHeight: 1.42,
            maxSize: (story ? 70 : upright ? 50 : 58) * u * (spec.headlineScale || 1),
        });
        return { nameSize, halves, fits };
    };
    // The words have to stay larger than the names, so the names give way first.
    let layout = compose(34 * u);
    for (const size of [30 * u, 26 * u]) {
        if (layout.fits[0].size >= layout.nameSize * 1.15) break;
        layout = compose(size);
    }
    const { nameSize, halves, fits } = layout;
    const quoteH = fits.map((f) => f.lines.length * f.lineHeight);

    // Colour fields with the photos, each clipped to its own half.
    halves.forEach((b, i) => {
        const corners = upright
            ? (i === 0 ? [[0, top], ...seam, [0, bottom]] : [[W, top], ...seam, [W, bottom]])
            : (i === 0 ? [[0, top], ...seam, [W, top]] : [[0, bottom], ...seam, [W, bottom]]);
        ctx.save();
        tracePath(corners);
        ctx.closePath();
        ctx.clip();
        const { color } = b.side;
        ctx.fillStyle = color;
        ctx.fillRect(0, top, W, S);
        const p = b.photo;
        if (!hasPhoto(b.s)) {
            if (photos) {
                // The other side has a photo: a pale quotation mark holds this one's place.
                const h = Math.min(p.w, p.h) * 0.42;
                drawMark(ctx, p.x + (p.w - h * 1.555) / 2, p.y + (p.h - h) * 0.45, h, rgba(b.side.fg, 0.18));
            }
        } else {
            const cut = b.s.photo.cutout;
            if (cut) {
                const out = upright ? 0 : (i === 0 ? -1 : 1) * p.w * 0.05;   // leans off the card, not into the words
                drawFigure(ctx, b.s.photo, { ...p, x: p.x + out, y: p.y + p.h * 0.07, h: p.h * 0.93 }, p.y + p.h, p.w * 1.1);
            } else {
                ctx.save();
                ctx.beginPath();
                ctx.rect(p.x, p.y, p.w, p.h);
                ctx.clip();
                drawSpeakerPhoto(ctx, b.s, p.x, p.y, p.w, p.h);
                ctx.restore();
            }
            // Photos melt into the colour towards the words (and towards the divider, if short of it).
            const fadeX = (from, to) => fadeTo(ctx, color, { x: Math.min(from, to) - 1, y: p.y, w: Math.abs(to - from) + 2, h: p.h + 1 }, from, 0, to, 0);
            if (upright) {
                fadeTo(ctx, color, { x: p.x - 2, y: p.y + p.h * 0.6, w: p.w + 4, h: p.h * 0.4 + 2 }, 0, p.y + p.h * 0.66, 0, p.y + p.h * 0.98);
                if (p.soft && !cut) {
                    if (i === 0) fadeX(p.x + p.w * 0.74, p.x + p.w);
                    else fadeX(p.x + p.w * 0.26, p.x);
                }
            } else if (!cut) {
                if (i === 0) fadeX(p.x + p.w * 0.72, p.x + p.w);
                else fadeX(p.x + p.w * 0.28, p.x);
            }
        }
        ctx.restore();
    });

    tracePath(seam);
    ctx.strokeStyle = strip.bg;
    ctx.lineWidth = 9 * u;
    ctx.lineJoin = 'round';
    ctx.lineCap = 'butt';
    ctx.stroke();

    halves.forEach((b, i) => {
        const { side } = b;
        // Side by side, both quotes start on one line and both names sit on another.
        const wordsH = upright ? Math.max(...quoteH) : quoteH[i];
        const namesH = upright ? Math.max(...halves.map((l) => l.nameH)) : b.nameH;
        const y = b.y0 + Math.max(0, (b.y1 - b.y0 - wordsH - quoteGap - namesH) / 2);
        ctx.fillStyle = b.s.quote ? side.fg : side.muted;
        ctx.font = font(700, fits[i].size, BRAND.serif);
        drawLines(ctx, fits[i].lines, b.x, y + fits[i].size * 0.95, fits[i].lineHeight, side.hi);
        const ny = y + wordsH + quoteGap;
        ctx.fillStyle = side.mark;
        if (b.s.name) ctx.fillRect(b.x, ny + 4 * u, 7 * u, b.nameH - 8 * u);
        drawName(ctx, b.s, b.x + 24 * u, ny + b.nameH / 2, b.nameW, nameSize, side);

        const tag = tags[i];
        let tx = i === 0 ? 24 * u : W - tag.w - 24 * u;
        if (upright) tx = i === 0 ? seamX(top + 66 * u) - tag.w - 22 * u : seamX(top + 22 * u) + 22 * u;
        let ty = i === 0 || upright ? top + 22 * u : bottom - tag.h - 22 * u;
        if (!photos) {
            tx = upright ? b.x : b.x + b.w - tag.w;
            ty = upright ? y - tagRow + 4 * u : ny + (nameSize * 1.35 - tag.h) / 2;
        }
        ctx.fillStyle = side.fg;
        ctx.beginPath();
        ctx.roundRect(tx, ty, tag.w, tag.h, tag.h / 2);
        ctx.fill();
        ctx.fillStyle = side.color;
        ctx.font = font(700, tag.size, BRAND.sans);
        ctx.fillText(tag.text, tx + 18 * u, ty + tag.h * 0.68);
    });

    if (!tail) {
        // Two opposing arrows on the divider: one statement answers the other.
        const cy = upright ? top + (photos ? photoH * 0.5 : 62 * u) : top + S / 2;
        const cx = upright ? seamX(cy) : W / 2;
        const r = (landscape && !upright ? 25 : 34) * u;
        ctx.beginPath();
        ctx.arc(cx, cy, r, 0, Math.PI * 2);
        ctx.fillStyle = strip.bg;
        ctx.fill();
        ctx.strokeStyle = strip.fg;
        ctx.lineWidth = r * 0.13;
        ctx.lineCap = 'round';
        for (const d of [-1, 1]) {
            const ay = cy + d * r * 0.22;
            const tip = cx + d * r * 0.5;
            tracePath([[cx - d * r * 0.45, ay], [tip, ay], [tip - d * r * 0.26, ay + d * r * 0.26]]);
            ctx.stroke();
        }
    }
}

/** One person and up to four of their statements. */
function renderRemarks(ctx, spec, u, m) {
    const speaker = spec.speakers?.[0] || {};
    const { x, y, w, h, pal, landscape } = quoteFrame(ctx, spec, u, m);
    const remarks = (spec.remarks || []).map(bareQuote).filter(Boolean).slice(0, 4);
    if (!remarks.length) remarks.push('উদ্ধৃতি লিখুন');

    let list;
    if (landscape) {
        const side = w * 0.29;
        const nameSize = 34 * u;
        const nameH = nameHeight(ctx, speaker, nameSize, side);
        const r = hasPhoto(speaker) ? Math.min(side / 2, (h - nameH - 18 * u) / 2) : 0;
        const top = y + Math.max(0, (h - 2 * r - nameH - 18 * u) / 2);
        if (r) drawPortrait(ctx, speaker, x + side / 2, top + r, r, u, pal.mark);
        drawName(ctx, speaker, x + side / 2, top + 2 * r + 18 * u + nameH / 2, side, nameSize, pal, 'center');
        ctx.fillStyle = pal.rule;
        ctx.fillRect(x + side + 28 * u, y, Math.max(2, 2 * u), h);
        list = { x: x + side + 58 * u, y, w: w - side - 58 * u, h };
    } else {
        const nameSize = 42 * u;
        const r = hasPhoto(speaker) ? (h > w ? 130 : 92) * u : 0;
        const nx = x + (r ? 2 * r + 30 * u : 0);
        const headH = Math.max(2 * r, nameHeight(ctx, speaker, nameSize, x + w - nx));
        if (r) drawPortrait(ctx, speaker, x + r, y + r, r, u, pal.mark);
        drawName(ctx, speaker, nx, y + headH / 2, x + w - nx, nameSize, pal);
        list = { x, y: y + headH + 26 * u, w, h: h - headH - 26 * u };
    }

    const indent = 58 * u;
    const gap = 30 * u;
    const base = { family: BRAND.serif, weight: 700, lineHeight: 1.4 };
    const maxWidth = list.w - indent;
    // The largest size at which all the statements fit the list together.
    let size = (landscape ? 44 : h > w ? 64 : 50) * u * (spec.headlineScale || 1);
    const min = 26 * u;
    const wrapAll = () => {
        ctx.font = font(base.weight, size, base.family);
        return remarks.map((t) => wrapText(ctx, t, maxWidth, Infinity, size <= min));
    };
    const height = (sets) => sets.reduce((sum, l) => sum + l.length * size * base.lineHeight, 0) + gap * (sets.length - 1);
    let wrapped = wrapAll();
    let sets = wrapped.map((w) => w.lines);
    while ((height(sets) > list.h || wrapped.some((w) => w.broken)) && size > min) {
        size = Math.max(min, size - 1);
        wrapped = wrapAll();
        sets = wrapped.map((w) => w.lines);
    }
    if (height(sets) > list.h) {
        const per = Math.max(1, Math.floor((list.h - gap * (sets.length - 1)) / sets.length / (size * base.lineHeight)));
        sets = remarks.map((t) => {
            const { lines, overflow } = wrapText(ctx, t, maxWidth, per);
            if (overflow) clipped.push(t);
            return lines;
        });
    }
    let ty = list.y + Math.max(0, (list.h - height(sets)) * (h > w ? 0.25 : 0.5));
    sets.forEach((lines, i) => {
        if (i > 0) {
            ctx.fillStyle = pal.rule;
            ctx.fillRect(list.x + indent, ty - gap / 2, maxWidth, Math.max(1, 1.5 * u));
        }
        drawMark(ctx, list.x, ty + size * 0.25, 28 * u, pal.mark);
        ctx.fillStyle = pal.fg;
        ctx.font = font(base.weight, size, base.family);
        drawLines(ctx, lines, list.x + indent, ty + size * 0.95, size * base.lineHeight, pal.hi);
        ty += lines.length * size * base.lineHeight + gap;
    });
}

/**
 * Draw one card. `spec`:
 *   format {w,h} · template (a TEMPLATES key) · theme 'dark'|'light'|'red' (red: quote cards)
 *   title · kicker (section) · subtitle · points[] · date (already formatted)
 *   url · brandName · logo (Image|null) · showLogo · showSubtitle · showPoints
 *   (words between *stars* in the title or a quote are drawn in the highlight colour)
 *   cta (pill under the headline of the panel card) · breaking · breakingLabel · headlineScale (0.8–1.25)
 *   photo { image, focalY (0–1), darken (0–1) } | null
 * and for the quote cards:
 *   speakers [{ quote, name, title, label, photo { image, focalX, focalY (0–1), zoom (≥ 1),
 *     cutout (the image has a transparent background) } | null }]
 *   split (counter card, a SPLITS key) · remarks[] (key-remarks card) · showTitle (headline above counter/remarks/reactions)
 *
 * Returns { clipped: string[] }: quote-card texts that did not fit and end in "…".
 */
export function renderCard(ctx, spec) {
    const { w: W, h: H } = spec.format;
    const u = (spec.format.full ? W : Math.min(W, H * 1.25)) / 1080;   // design unit: a 1080-wide card is scale 1
    const m = Math.round(64 * u);              // margin
    clipped = [];
    ctx.save();
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.clearRect(0, 0, W, H);
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'left';
    const draw = {
        photo: renderPhoto, text: renderText, quote: renderQuote,
        block: renderBlock, cutout: renderCutout, shape: renderShape, topline: renderTopline, frame: renderFrame,
        panel: renderPanel,
        counter: renderCounter, reactions: renderPanels, remarks: renderRemarks,
    }[spec.template] || renderPhoto;
    draw(ctx, spec, u, m);
    ctx.restore();
    return { clipped: [...new Set(clipped)] };
}
