/*
 * Public site behaviour (loaded with `defer` from app/Views/public/layout.php):
 * the light/dark toggle, the breaking bar's pin and close buttons, the stepped
 * headline strip, the key-point toggles on front-page cards and the wire's
 * "show all" button. Every piece checks that its markup exists, so pages
 * without a breaking story or a wire are fine.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var store = {
        get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    };
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* Theme: light by default (set in <head>); the moon button switches and remembers. */
    var themeBtn = document.querySelector('[data-theme-toggle]');
    function paintThemeButton() {
        if (!themeBtn) return;
        var dark = root.getAttribute('data-theme') === 'dark';
        themeBtn.setAttribute('aria-pressed', dark ? 'true' : 'false');
        themeBtn.setAttribute('aria-label', dark ? 'দিনের মোড' : 'রাতের মোড');
        themeBtn.innerHTML = dark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
    }
    if (themeBtn) {
        paintThemeButton();
        themeBtn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            root.setAttribute('data-bs-theme', next);
            store.set('bp-theme', next);
            paintThemeButton();
        });
    }

    /* Breaking bar: close is remembered per story id, so a new breaking story shows again. */
    var brk = document.getElementById('brk');
    if (brk) {
        var pinBtn = brk.querySelector('[data-brk-pin]');
        var setPin = function (on) {
            brk.classList.toggle('is-pinned', on);
            if (pinBtn) pinBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            root.style.setProperty('--pin-h', on && !brk.hidden ? brk.offsetHeight + 'px' : '0px');
            store.set('bp-brk-pin', on ? '1' : '0');
        };
        if (pinBtn) pinBtn.addEventListener('click', function () { setPin(!brk.classList.contains('is-pinned')); });
        var closeBtn = brk.querySelector('[data-brk-close]');
        if (closeBtn) closeBtn.addEventListener('click', function () {
            store.set('bp-brk-closed', brk.dataset.id);
            brk.hidden = true;
            setPin(false);
        });
        if (!brk.hidden && store.get('bp-brk-pin') === '1') setPin(true);
    }

    /* Headline strip: one headline at a time, stepping every 6 s; pauses on hover/focus. */
    var strip = document.getElementById('strip');
    if (strip) {
        var items = Array.prototype.slice.call(strip.querySelectorAll('.strip__item'));
        var progress = strip.querySelector('[data-strip-progress]');
        var playBtn = strip.querySelector('[data-strip-play]');
        var countEl = strip.querySelector('[data-strip-count]');
        var DURATION = 6000;
        var index = 0, paused = reduceMotion, hovering = false, timer = null;

        var toBn = function (n) { return String(n).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }); };
        var paintPlay = function () {
            if (!playBtn) return;
            playBtn.innerHTML = paused ? '<i class="fas fa-play"></i>' : '<i class="fas fa-pause"></i>';
            playBtn.setAttribute('aria-label', paused ? 'চালু করুন' : 'থামান');
        };
        var run = function () {
            clearTimeout(timer);
            if (!progress) return;
            progress.style.transition = 'none';
            progress.style.transform = 'scaleX(0)';
            if (paused || hovering || items.length < 2) return;
            void progress.offsetWidth; // restart the transition
            progress.style.transition = 'transform ' + DURATION + 'ms linear';
            progress.style.transform = 'scaleX(1)';
            timer = setTimeout(function () { go(index + 1); }, DURATION);
        };
        var go = function (n) {
            index = (n + items.length) % items.length;
            items.forEach(function (el, k) {
                var on = k === index;
                el.classList.toggle('is-on', on);
                if (on) { el.removeAttribute('tabindex'); el.removeAttribute('aria-hidden'); }
                else { el.setAttribute('tabindex', '-1'); el.setAttribute('aria-hidden', 'true'); }
            });
            if (countEl) countEl.textContent = toBn(index + 1) + '/' + toBn(items.length);
            run();
        };

        if (items.length > 1) {
            strip.addEventListener('mouseenter', function () { hovering = true; run(); });
            strip.addEventListener('mouseleave', function () { hovering = false; run(); });
            strip.addEventListener('focusin', function () { hovering = true; run(); });
            strip.addEventListener('focusout', function (e) { if (!strip.contains(e.relatedTarget)) { hovering = false; run(); } });
            var prev = strip.querySelector('[data-strip-prev]');
            var next = strip.querySelector('[data-strip-next]');
            if (prev) prev.addEventListener('click', function () { go(index - 1); });
            if (next) next.addEventListener('click', function () { go(index + 1); });
            if (playBtn) playBtn.addEventListener('click', function () { paused = !paused; paintPlay(); run(); });
            document.addEventListener('visibilitychange', function () { hovering = document.hidden; run(); });
            paintPlay();
            go(0);
        }
    }

    /* Key points: "আরও nটি পয়েন্ট" reveals the rest of a card's points. */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.kp__toggle') : null;
        if (!btn) return;
        var open = btn.getAttribute('aria-expanded') !== 'true';
        btn.closest('.kp').querySelectorAll('.kp__more-item').forEach(function (li) { li.hidden = !open; });
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.textContent = open ? 'কম দেখুন' : btn.dataset.more;
    });

    /* Wire: on tablet/phone only the first rows show until "সব খবর দেখুন". */
    var wireBtn = document.querySelector('[data-wire-toggle]');
    if (wireBtn) wireBtn.addEventListener('click', function () {
        var wire = document.getElementById('fpWire');
        var open = !wire.classList.contains('is-open');
        wire.classList.toggle('is-open', open);
        wireBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        wireBtn.textContent = open ? 'কম দেখুন' : 'সব খবর দেখুন';
    });

    /* Posts from X and Facebook: load each site's script only on pages that have one,
       when the reader gets near it. */
    var posts = document.querySelectorAll('.twitter-tweet, .fb-post, .fb-video');
    var loaded = {};
    function loadScript(src) {
        if (loaded[src]) return;
        loaded[src] = true;
        var s = document.createElement('script');
        s.src = src;
        s.async = true;
        document.body.appendChild(s);
    }
    function showPost(el) {
        if (el.classList.contains('twitter-tweet')) loadScript('https://platform.twitter.com/widgets.js');
        else loadScript('https://connect.facebook.net/bn_IN/sdk.js#xfbml=1&version=v21.0');
    }
    if (posts.length) {
        posts.forEach(function (el) {
            if (el.classList.contains('twitter-tweet')) {
                if (root.getAttribute('data-theme') === 'dark') el.setAttribute('data-theme', 'dark');
            } else {
                // Facebook accepts 350-750px.
                el.setAttribute('data-width', Math.max(350, Math.min(500, el.parentNode.clientWidth)));
            }
        });
        if ('IntersectionObserver' in window) {
            var nearby = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    nearby.unobserve(entry.target);
                    showPost(entry.target);
                });
            }, { rootMargin: '800px 0px' });
            posts.forEach(function (el) { nearby.observe(el); });
        } else {
            posts.forEach(showPost);
        }
    }
})();
