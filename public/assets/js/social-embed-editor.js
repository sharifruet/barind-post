/*
 * X and Facebook posts in the news editor (app/Views/admin/news_form.php).
 *
 * - SocialEmbedEditor.mediaEmbed: CKEditor config. A post link pasted into the story
 *   becomes a live preview; what is saved is only <oembed url="…">.
 * - SocialEmbedEditor.attach(editor): sends links the editor cannot embed by itself
 *   (Facebook share links, copied embed code) to the "Embed post" dialog.
 *
 * App\Libraries\SocialEmbed decides which links are embeddable and cleans them;
 * the patterns below only recognise posts for the preview.
 */
(function () {
    'use strict';

    var X_POST  = /^(?:mobile\.)?(?:twitter|x)\.com\/(?:i\/web|\w+)\/status(?:es)?\/(\d+)/;
    var FB_POST = /^(?:(?:m|web)\.)?facebook\.com\/((?:[^\/?#]+\/(?:posts|videos|photos)\/|reel\/\d|groups\/[^\/?#]+\/(?:posts|permalink)\/|watch\/?\?|permalink\.php\?|story\.php\?|photo(?:\.php|\/)?\?).*)$/;

    function frame(src, height) {
        return '<iframe class="social-preview" src="' + src + '" height="' + height + '" title="Post preview" scrolling="no" referrerpolicy="origin"></iframe>';
    }
    function xPreview(m) {
        return frame('https://platform.twitter.com/embed/Tweet.html?dnt=true&id=' + m[1], 320);
    }
    function facebookPreview(m) {
        var kind = /\/videos\/|^reel\/|^watch/.test(m[1]) ? 'video' : 'post';
        return frame('https://www.facebook.com/plugins/' + kind + '.php?show_text=true&width=500&href='
            + encodeURIComponent('https://www.facebook.com/' + m[1]), 460);
    }
    function previewFor(url) {
        var bare = url.replace(/^https?:\/\/(?:www\.)?/, ''), m;
        if ((m = bare.match(X_POST))) return xPreview(m);
        if ((m = bare.match(FB_POST))) return facebookPreview(m);
        return '';
    }

    // X tells its frame's real height; Facebook's plain frame does not.
    window.addEventListener('message', function (e) {
        if (e.origin !== 'https://platform.twitter.com') return;
        var data = e.data;
        if (typeof data === 'string') { try { data = JSON.parse(data); } catch (err) { return; } }
        var call = data && data['twttr.embed'];
        var size = call && call.method === 'twttr.private.resize' && call.params && call.params[0];
        if (!size || !(size.height > 0)) return;
        document.querySelectorAll('iframe.social-preview').forEach(function (f) {
            if (f.contentWindow === e.source) f.height = Math.ceil(size.height);
        });
    });

    var openDialog = function () {};

    // CKEditor leaves a new post selected, so the next key typed would replace it:
    // move the cursor to the paragraph after it.
    function writeAfterPost(editor) {
        var post = editor.model.document.selection.getSelectedElement();
        if (!post || !post.is('element', 'media')) return;
        editor.model.change(function (writer) {
            var next = post.nextSibling;
            if (!next || !next.is('element', 'paragraph')) {
                next = writer.createElement('paragraph');
                writer.insert(next, post, 'after');
            }
            writer.setSelection(next, 0);
        });
    }

    window.SocialEmbedEditor = {
        mediaEmbed: {
            removeProviders: ['twitter', 'facebook'],
            extraProviders: [
                { name: 'xPost', url: X_POST, html: xPreview },
                { name: 'facebookPost', url: FB_POST, html: facebookPreview }
            ]
        },
        attach: function (editor) {
            editor.editing.view.document.on('clipboardInput', function (evt, data) {
                var text = (data.dataTransfer.getData('text/plain') || '').trim();
                var shareLink = /^https?:\/\/(?:(?:www|m|web)\.)?(?:facebook\.com\/share\/|fb\.watch\/)\S+$/.test(text);
                var embedCode = /^<(?:blockquote[^>]+twitter-tweet|iframe[^>]+facebook\.com\/plugins\/|div[^>]+fb-(?:post|video|root))/i.test(text);
                if (!shareLink && !embedCode) return;
                evt.stop();   // CKEditor has already stopped the browser's own paste
                openDialog(text);
            }, { priority: 'high' });

            editor.model.document.on('change:data', function () {
                var added = editor.model.document.differ.getChanges().some(function (c) {
                    return c.type === 'insert' && c.name === 'media';
                });
                if (added) setTimeout(function () { writeAfterPost(editor); }, 0);
            });
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('addSocialBtn');
        var modalEl = document.getElementById('socialEmbedModal');
        if (!btn || !modalEl) return;
        var input = document.getElementById('socialEmbedInput');
        var status = document.getElementById('socialEmbedStatus');
        var preview = document.getElementById('socialEmbedPreview');
        var insert = document.getElementById('socialEmbedInsert');
        var modal = null, timer, request = 0, found = null;

        function reset(message, isError) {
            found = null;
            insert.disabled = true;
            preview.innerHTML = '';
            status.textContent = message || '';
            status.classList.toggle('text-danger', !!isError);
        }

        function check() {
            var value = input.value.trim(), mine = ++request;
            if (!value) { reset(''); return; }
            reset('Checking the link…');
            // POST: embed code is long, and the layout adds the CSRF header.
            fetch('/admin/news/embed', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ link: value })
            }).then(function (r) {
                return r.json();
            }).then(function (post) {
                if (mine !== request) return;   // the link changed meanwhile
                if (!post.url) { reset(post.error || 'Could not check the link.', true); return; }
                found = post;
                insert.disabled = false;
                status.textContent = 'If the preview says the post is unavailable, it is private or deleted and readers will not see it either.';
                preview.innerHTML = previewFor(post.url);
            }).catch(function () {
                if (mine === request) reset('Could not check the link. Please try again.', true);
            });
        }

        function insertPost() {
            if (!found) return;
            var editor = window.ckEditorInstance;
            if (editor) {
                editor.execute('mediaEmbed', found.url);
            } else {
                var ta = document.querySelector('#content'), at = ta.selectionStart;
                ta.value = ta.value.slice(0, at) + '\n<figure class="media"><oembed url="' + found.url.replace(/&/g, '&amp;') + '"></oembed></figure>\n' + ta.value.slice(at);
            }
            modal.hide();
        }

        openDialog = function (text) {
            if (!modal) modal = new bootstrap.Modal(modalEl);
            input.value = text || '';
            reset('');
            modal.show();
            if (text) check();
        };

        btn.addEventListener('click', function () { openDialog(''); });
        modalEl.addEventListener('shown.bs.modal', function () { input.focus(); });
        modalEl.addEventListener('hidden.bs.modal', function () {
            request++;
            reset('');
            // Only now: Bootstrap keeps the focus inside an open dialog.
            if (window.ckEditorInstance) window.ckEditorInstance.editing.view.focus();
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            reset('');
            timer = setTimeout(check, 350);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); insertPost(); }
        });
        insert.addEventListener('click', insertPost);
    });
})();
