<?php

namespace App\Controllers;

use App\Models\QuoteSpeakerModel;

/**
 * Admin → Photo Cards: social cards for Facebook, Instagram and WhatsApp.
 *
 * The card is drawn in the browser (public/assets/js/photo-card.js), where Bangla is
 * shaped correctly; this controller only lists the articles and stores the finished
 * PNG. Saving with "use as share image" makes it the article's Open Graph image
 * (public/uploads/photo_cards/og-{id}.png, served by /og/{id}.png). Route-level `role:admin`.
 */
class AdminPhotoCards extends BaseAdminController
{
    private const FONTS = [
        'NotoSerifBengali-Bold.ttf', 'NotoSerifBengali-ExtraBold.ttf',
        'NotoSansBengali-Regular.ttf', 'NotoSansBengali-SemiBold.ttf', 'NotoSansBengali-Bold.ttf',
    ];

    /** Articles per page in the picker. */
    public const PER_PAGE = 10;

    public function photoCardGenerator()
    {
        $site   = config('SiteInfo');
        $host   = (string) preg_replace('/^www\./', '', (string) parse_url(base_url(), PHP_URL_HOST));
        $handle = basename(rtrim((string) $site->facebook, '/'));

        return view('admin/photo_card_generator', [
            'articles' => $this->articlePage(1) + ['url' => site_url('admin/photo-card-generator/articles')],
            'brand'    => [
                'name'   => $site->siteName,
                'url'    => $host !== '' ? $host : 'barindpost.com',
                'handle' => '@' . ($handle !== '' ? $handle : 'barindpost'),
                'logo'   => asset_url('logo.png'),
            ],
            'fonts'    => array_combine(self::FONTS, array_map(static fn ($f) => asset_url('assets/fonts/' . $f), self::FONTS)),
            'saveUrl'  => site_url('admin/photo-card-generator/save'),
            'speakersUrl' => site_url('admin/photo-card-generator/speakers'),
            'speakersReady' => $this->speakersAvailable(),
            'imagesUrl'   => site_url('image-upload/existing-images'),
            'facebook' => [
                'url'        => site_url('admin/photo-card-generator/facebook'),
                'configured' => config('Facebook')->isConfigured(),
                'page'       => (string) $site->facebook,
            ],
        ]);
    }

    /**
     * GET ?page=N → {items, page, pages, total}: one page of the article picker, newest first.
     */
    public function articles()
    {
        return $this->response->setJSON($this->articlePage((int) ($this->request->getGet('page') ?? 1)));
    }

    /**
     * Page $page (1-based, clamped to the last page) of non-archived articles, newest first,
     * with the fields the card needs.
     *
     * @return array{items: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    private function articlePage(int $page): array
    {
        $db    = \Config\Database::connect();
        $total = $db->table('news')->where('status !=', 'archived')->countAllResults();
        $pages = self::pageCount($total);
        $page  = min(max(1, $page), $pages);

        $rows = $db->table('news')
            ->select('news.id, news.title, news.subtitle, news.lead_text, news.image_url, news.status, news.slug, news.published_at, news.created_at, categories.name AS category_name')
            ->join('categories', 'categories.id = news.category_id', 'left')
            ->where('news.status !=', 'archived')
            ->orderBy('COALESCE(news.published_at, news.created_at)', 'DESC', false)
            ->orderBy('news.id', 'DESC')
            ->limit(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get()
            ->getResultArray();

        $items = array_map(static fn (array $r): array => [
            'id'       => (int) $r['id'],
            'title'    => (string) $r['title'],
            'subtitle' => (string) ($r['subtitle'] ?? ''),
            'points'   => key_points($r['lead_text'] ?? null),
            'category' => trim((string) ($r['category_name'] ?? '')),
            'status'   => (string) $r['status'],
            'date'     => (string) ($r['published_at'] ?: $r['created_at']),
            // Site-root path; the page resolves it on its own origin so the canvas stays exportable.
            'image'    => ! empty($r['image_url']) ? (preg_match('~^https?://~i', $r['image_url']) ? $r['image_url'] : '/' . ltrim($r['image_url'], '/')) : null,
            'url'      => base_url('news/' . $r['slug']),
        ], $rows);

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** Number of picker pages for $total articles; at least 1, so an empty list still has a page. */
    public static function pageCount(int $total): int
    {
        return max(1, (int) ceil($total / self::PER_PAGE));
    }

    /**
     * POST image (PNG), news_id, format, template, share_image=1
     * → {url, file, share_image_url?}
     */
    public function save()
    {
        if (session('user_role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Admin role required.']);
        }

        $file = $this->request->getFile('image');
        if (($error = $this->cardUploadError($file)) !== null) {
            return $this->response->setStatusCode(422)->setJSON(['error' => $error]);
        }

        $format   = (string) preg_replace('/[^a-z]/', '', strtolower((string) $this->request->getPost('format')));
        $template = (string) preg_replace('/[^a-z]/', '', strtolower((string) $this->request->getPost('template')));
        $newsId   = (int) $this->request->getPost('news_id');

        $dir = ROOTPATH . 'public/uploads/photo_cards/';
        if (! is_dir($dir) && ! mkdir($dir, 0755, true)) {
            return $this->response->setStatusCode(500)->setJSON(['error' => 'Cannot create public/uploads/photo_cards.']);
        }
        $name = sprintf('card-%d-%s-%s-%s-%s.png', $newsId, $template ?: 'card', $format ?: 'custom', date('Ymd-His'), bin2hex(random_bytes(3)));
        if (! $file->move($dir, $name)) {
            return $this->response->setStatusCode(500)->setJSON(['error' => 'Could not store the card.']);
        }

        $out = ['url' => get_image_url('public/uploads/photo_cards/' . $name), 'file' => $name];

        if ($newsId > 0 && (string) $this->request->getPost('share_image') === '1') {
            copy($dir . $name, photo_card_share_path($newsId));
            foreach (glob(WRITEPATH . 'og/' . $newsId . '-*.png') ?: [] as $generated) {
                @unlink($generated);   // the GD fallback's cached card for this article
            }
            purge_public_cache();
            $out['share_image_url'] = og_image_url(['id' => $newsId, 'image_url' => null]);
            $out['rescraped']       = $this->askFacebookToRescrape($newsId);
        }

        return $this->response->setJSON($out);
    }

    /**
     * Facebook caches a link's preview (og:image) for weeks, so after a new share image is
     * saved it would keep showing the old one. Asking the Graph API to scrape the article
     * again (any valid token will do; the Page token is the one we have) makes the next
     * share — from the Share dialog or anywhere else — pick up the new card. Published
     * articles only: Facebook cannot read a draft.
     */
    private function askFacebookToRescrape(int $newsId): bool
    {
        $fb = config('Facebook');
        if (! $fb->isConfigured()) {
            return false;
        }
        $news = \Config\Database::connect()->table('news')->select('slug, status')->where('id', $newsId)->get()->getRowArray();
        if ($news === null || $news['status'] !== 'published') {
            return false;
        }

        try {
            $response = \Config\Services::curlrequest()->post(sprintf('https://graph.facebook.com/%s/', $fb->graphVersion), [
                'form_params' => [
                    'id'           => base_url('news/' . $news['slug']),
                    'scrape'       => 'true',
                    'access_token' => trim($fb->pageToken),
                ],
                'timeout'     => 20,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Facebook re-scrape failed for news {id}: {msg}', ['id' => $newsId, 'msg' => $e->getMessage()]);

            return false;
        }
        if ($response->getStatusCode() >= 400) {
            log_message('error', 'Facebook re-scrape refused for news {id}: {body}', ['id' => $newsId, 'body' => substr((string) $response->getBody(), 0, 300)]);

            return false;
        }

        return true;
    }

    /**
     * POST image (PNG), news_id, message → {post_id, post_url}
     *
     * Publishes the card as a photo post on the Facebook Page (Graph API /{page}/photos,
     * the same call the n8n pipeline makes), captioned with the editor's message and the
     * article link. Server-side so the Page token never reaches the browser. Only
     * published articles: a draft's link would not open for readers.
     */
    public function postToFacebook()
    {
        if (session('user_role') !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Admin role required.']);
        }

        $fb = config('Facebook');
        if (! $fb->isConfigured()) {
            return $this->response->setStatusCode(503)->setJSON(['error' => 'Facebook posting is not set up: add facebook.pageId and facebook.pageToken to .env.']);
        }

        $file = $this->request->getFile('image');
        if (($error = $this->cardUploadError($file)) !== null) {
            return $this->response->setStatusCode(422)->setJSON(['error' => $error]);
        }

        $message = trim((string) $this->request->getPost('message'));
        if (mb_strlen($message) > 5000) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'The message is longer than 5,000 characters.']);
        }

        $news = \Config\Database::connect()->table('news')
            ->select('id, slug, status')
            ->where('id', (int) $this->request->getPost('news_id'))
            ->get()
            ->getRowArray();
        if ($news === null) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Pick an article first.']);
        }
        if ($news['status'] !== 'published') {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Publish the article first: its link would not open for readers yet.']);
        }

        $endpoint = sprintf('https://graph.facebook.com/%s/%s/photos', $fb->graphVersion, rawurlencode(trim($fb->pageId)));

        try {
            $response = \Config\Services::curlrequest()->post($endpoint, [
                'multipart' => [
                    'source'       => new \CURLFile($file->getTempName(), 'image/png', 'barindpost-' . $news['id'] . '.png'),
                    'message'      => self::facebookCaption($message, base_url('news/' . $news['slug'])),
                    'access_token' => trim($fb->pageToken),
                ],
                'timeout'     => 60,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Facebook post failed for news {id}: {msg}', ['id' => $news['id'], 'msg' => $e->getMessage()]);

            return $this->response->setStatusCode(502)->setJSON(['error' => 'Could not reach Facebook. Try again in a moment.']);
        }

        $body = json_decode((string) $response->getBody(), true) ?: [];
        if ($response->getStatusCode() >= 400 || empty($body['post_id'] ?? $body['id'] ?? null)) {
            $reason = (string) ($body['error']['message'] ?? 'HTTP ' . $response->getStatusCode());
            log_message('error', 'Facebook rejected the post for news {id}: {msg}', ['id' => $news['id'], 'msg' => $reason]);

            return $this->response->setStatusCode(502)->setJSON(['error' => 'Facebook refused the post: ' . $reason]);
        }

        $postId = (string) ($body['post_id'] ?? $body['id']);
        log_message('info', 'Photo card for news {id} posted to Facebook as {post} by user {user}', ['id' => $news['id'], 'post' => $postId, 'user' => session('user_id')]);

        return $this->response->setJSON(['post_id' => $postId, 'post_url' => 'https://www.facebook.com/' . rawurlencode($postId)]);
    }

    /**
     * The Facebook caption: the editor's message, then the article link on its own line.
     * The link is appended here rather than typed into the message, so it is always the
     * article's real address.
     */
    public static function facebookCaption(string $message, string $articleUrl): string
    {
        $message = trim(preg_replace("/\r\n?/", "\n", $message));

        return ltrim($message . "\n\nবিস্তারিত: " . $articleUrl);
    }

    /** Where the photos of quoted people live, relative to public/ (see asset_url()). */
    private const SPEAKER_DIR = 'uploads/speakers/';

    /**
     * GET → {items, available}: the people saved from earlier quote cards, newest first.
     * `available` is false until the quote_speakers table exists (production is migrated by
     * hand); the cards work without it, only the reuse list is missing.
     */
    public function speakers()
    {
        if (! $this->speakersAvailable()) {
            return $this->response->setJSON(['items' => [], 'available' => false]);
        }
        $rows = (new QuoteSpeakerModel())->orderBy('updated_at', 'DESC')->orderBy('id', 'DESC')->findAll(500);

        return $this->response->setJSON(['items' => array_map(self::speakerItem(...), $rows), 'available' => true]);
    }

    /**
     * POST name, title, focal_x, focal_y, zoom and either photo (JPEG or PNG, a new person) or
     * id (corrects the text and crop of a saved one) → the person as in speakers().
     */
    public function saveSpeaker()
    {
        if (! $this->speakersAvailable()) {
            return $this->response->setStatusCode(503)->setJSON(['error' => 'The quote_speakers table is missing: run the pending migration.']);
        }

        $data = self::speakerFields((array) $this->request->getPost());
        if ($data['name'] === '') {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'The person needs a name.']);
        }

        $model = new QuoteSpeakerModel();
        $id    = (int) $this->request->getPost('id');
        if ($id > 0) {
            if ($model->find($id) === null) {
                return $this->response->setStatusCode(404)->setJSON(['error' => 'That person is no longer saved.']);
            }
            $model->update($id, $data);

            return $this->response->setJSON(self::speakerItem($model->find($id)));
        }

        $file = $this->request->getFile('photo');
        $type = $file !== null && $file->isValid() ? (@getimagesize($file->getTempName())[2] ?? null) : null;
        $ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'][$type] ?? null;   // PNG: background-free cut-outs
        if ($ext === null || $file->getSize() > 4 * 1024 * 1024) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'The photo must be a JPEG or PNG of at most 4 MB.']);
        }
        $dir = ROOTPATH . 'public/' . self::SPEAKER_DIR;
        if (! is_dir($dir) && ! mkdir($dir, 0755, true)) {
            return $this->response->setStatusCode(500)->setJSON(['error' => 'Cannot create public/uploads/speakers.']);
        }
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (! $file->move($dir, $name)) {
            return $this->response->setStatusCode(500)->setJSON(['error' => 'Could not store the photo.']);
        }

        $id = $model->insert($data + ['photo' => $name, 'created_by' => session('user_id') ?: null]);
        if (! $id) {
            @unlink($dir . $name);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'Could not save the person.']);
        }

        return $this->response->setJSON(self::speakerItem($model->find($id)));
    }

    /** Removes a saved person and their photo. Finished cards are PNGs and keep theirs. */
    public function deleteSpeaker(int $id)
    {
        $model = new QuoteSpeakerModel();
        $row   = $this->speakersAvailable() ? $model->find($id) : null;
        if ($row === null) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'That person is no longer saved.']);
        }
        $model->delete($id);
        @unlink(ROOTPATH . 'public/' . self::SPEAKER_DIR . basename($row['photo']));

        return $this->response->setJSON(['deleted' => $id]);
    }

    private function speakersAvailable(): bool
    {
        return \Config\Database::connect()->tableExists('quote_speakers');
    }

    /**
     * The storable fields of a posted person: trimmed to the column sizes, crop clamped
     * (focal 0–100 %, zoom 100–300 %).
     *
     * @return array{name: string, title: string, focal_x: int, focal_y: int, zoom: int}
     */
    public static function speakerFields(array $post): array
    {
        $text = static fn (string $key, int $max): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($post[$key] ?? ''))), 0, $max);
        $int  = static fn (string $key, int $default, int $min, int $max): int => min($max, max($min, (int) ($post[$key] ?? $default)));

        return [
            'name'    => $text('name', 150),
            'title'   => $text('title', 200),
            'focal_x' => $int('focal_x', 50, 0, 100),
            'focal_y' => $int('focal_y', 25, 0, 100),
            'zoom'    => $int('zoom', 100, 100, 300),
        ];
    }

    /** @return array<string, mixed> */
    private static function speakerItem(array $row): array
    {
        return [
            'id'      => (int) $row['id'],
            'name'    => (string) $row['name'],
            'title'   => (string) $row['title'],
            'focal_x' => (int) $row['focal_x'],
            'focal_y' => (int) $row['focal_y'],
            'zoom'    => (int) $row['zoom'],
            // Path only: the page loads it from its own origin so the canvas stays exportable.
            'image'   => (string) parse_url(asset_url(self::SPEAKER_DIR . $row['photo']), PHP_URL_PATH),
        ];
    }

    /** Why an uploaded card cannot be used, or null when it is a PNG of acceptable size. */
    private function cardUploadError(?\CodeIgniter\HTTP\Files\UploadedFile $file): ?string
    {
        if ($file === null || ! $file->isValid()) {
            return 'The card image is missing.';
        }
        if ($file->getSize() > 12 * 1024 * 1024) {
            return 'The card image is larger than 12 MB.';
        }
        $head = (string) file_get_contents($file->getTempName(), false, null, 0, 8);

        return $head === "\x89PNG\r\n\x1a\n" ? null : 'Only PNG cards can be saved.';
    }
}
