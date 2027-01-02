<?php
namespace App\Controllers;

use App\Models\NewsModel;
use App\Models\CategoryModel;
use App\Models\TagModel;
use App\Models\SportsEventModel;
use App\Models\SportsMatchModel;
use CodeIgniter\Controller;

class PublicSite extends Controller
{
    public function __construct()
    {
        // Set proper UTF-8 headers for Bengali text
        header('Content-Type: text/html; charset=UTF-8');
    }

    public function home()
    {
        $this->cachePage(60); // purged on every news change — see purge_public_cache()
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        
        // Editor's picks: the lead and the top stories (see front_page_slots()).
        $featuredNews = $newsModel->getFeaturedNews(6);

        // Every published story, newest first — the wire lists them all, featured included.
        $latestNews = $newsModel->getPublishedWithKicker(40);

        // Spotlight candidates: recent stories with a photo (rare: most stories have no image).
        $photoStories = $newsModel->getRecentWithImages(48);

        // Get most read news from last 3 days
        $mostReadNews = $newsModel->getMostReadNews(3, 10);
        
        // Get major categories and their news
        $majorCategories = ['national', 'politics', 'economy', 'international'];
        $categoryNews = [];
        
        foreach ($majorCategories as $slug) {
            $category = $categoryModel->where('slug', $slug)->first();
            if ($category) {
                $news = $newsModel->getNewsByCategory($category['id'], 4);
                
                $categoryNews[] = [
                    'category' => $category,
                    'news' => $news
                ];
            }
        }
        
        $categories = $categoryModel->findAll();

        $sportsWidgets = [];
        try {
            $sportsEventModel = new SportsEventModel();
            $sportsMatchModel = new SportsMatchModel();
            if (\Config\Database::connect()->tableExists('sports_events')) {
                foreach ($sportsEventModel->getHomepageWidgetEvents() as $ev) {
                    $live = $sportsMatchModel->getLiveMatches((int) $ev['id']);
                    $today = $sportsMatchModel->getTodayMatches((int) $ev['id']);
                    $sportsWidgets[] = [
                        'event'   => $ev,
                        'matches' => !empty($live) ? $live : $today,
                    ];
                }
            }
        } catch (\Throwable $e) {
            $sportsWidgets = [];
        }
        
        return view('public/home', [
            'featuredNews' => $featuredNews,
            'latestNews' => $latestNews,
            'photoStories' => $photoStories,
            'mostReadNews' => $mostReadNews,
            'categoryNews' => $categoryNews,
            'categories' => $categories,
            'sportsWidgets' => $sportsWidgets,
        ]);
    }

    public function section($slug)
    {
        $this->cachePage(60);
        $categoryModel = new CategoryModel();
        $newsModel = new NewsModel();
        $categories = $categoryModel->findAll();
        $category = $categoryModel->where('slug', $slug)->first();
        if (!$category) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $news = $newsModel->getNewsByCategory($category['id'], 20);

        // Set meta tags for the section. The Latin brand + domain are in the description so a
        // "barindpost" search matches it instead of the footer email (see home.php).
        $sectionDescription = $category['name'] . ' — বারিন্দ পোস্টের (Barind Post, barindpost.com) সর্বশেষ ' . $category['name'] . ' বিষয়ক খবর, রাজশাহী ও বরেন্দ্র অঞ্চল থেকে সারা দেশের।';
        $data = [
            'category' => $category,
            'news' => $news,
            'categories' => $categories,
            // Thin sections are left out of the menus and the sitemap; keep them out of the index too.
            'robots' => category_has_enough_content($category) ? 'index, follow, max-image-preview:large' : 'noindex, follow',
            'title' => $category['name'] . ' - বারিন্দ পোস্ট',
            'meta_description' => $sectionDescription,
            'meta_keywords' => 'বারিন্দ পোস্ট, ' . $category['name'] . ', রাজশাহী সংবাদ, বাংলাদেশ সংবাদ',
            'og_title' => $category['name'] . ' - বারিন্দ পোস্ট',
            'og_description' => $sectionDescription,
            'og_type' => 'website',
            'twitter_title' => $category['name'] . ' - বারিন্দ পোস্ট',
            'twitter_description' => $sectionDescription
        ];
        
        return view('public/section', $data);
    }

    public function news($slug)
    {
        $this->cachePage(60);
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        // Try to find the news article
        $news = $newsModel->getNewsBySlug($slug);
        
        // If not found, try with URL decoded slug
        if (!$news) {
            $decodedSlug = urldecode($slug);
            $news = $newsModel->getNewsBySlug($decodedSlug);
        }
        
        // If still not found, try with raw URL decoded slug
        if (!$news) {
            $rawSlug = rawurldecode($slug);
            $news = $newsModel->getNewsBySlug($rawSlug);
        }
        
        // If still not found, try to find by title
        if (!$news) {
            $news = $newsModel->getNewsByTitle($slug);
        }
        
        // If still not found, try with URL decoded title
        if (!$news) {
            $decodedTitle = urldecode($slug);
            $news = $newsModel->getNewsByTitle($decodedTitle);
        }
        
        if (!$news) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        
        // Track the view
        // View counting happens via the POST /news/view/{id} beacon (trackViewBeacon):
        // this page is served from the page cache, so a server-side count here
        // would only fire once per cache TTL.
        
        // Get latest news for the read more section
        $latestNews = $newsModel->getLatestNewsExcluding($news['id'], 8);
        
        // Custom styles for news page
        $customStyles = '
        .news-img {
            border-radius: 1rem;
            object-fit: cover;
            width: 100%;
            height: auto;
            max-height: none;
        }
        .back-btn {
            border-radius: 2rem;
            padding: 0.5rem 1.5rem;
            font-weight: 500;
        }
        .news-container {
            max-width: 100%;
        }
        .news-image-container {
            margin: 0 0 1.5rem 0;
        }
        .news-image-container img {
            width: 100%;
            height: auto;
            object-fit: cover;
            border-radius: 0;
        }
        .news-image-container figcaption {
            padding: 0;
        }
        .reporter-badge {
            background: #dc3545;
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 1rem;
            text-align: center;
        }
        .social-media-buttons {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 1rem;
            margin-bottom: 1rem;
            width: 100%;
            box-sizing: border-box;
        }
        .social-btn {
            display: inline-block;
            width: auto;
            max-width: 100%;
            padding: 0.5rem 1rem;
            margin: 0.25rem;
            border-radius: 0.5rem;
            text-decoration: none;
            color: white;
            font-weight: 500;
            transition: all 0.3s ease;
            text-align: center;
            font-size: 1rem;
            line-height: 1;
            min-height: 35px;
            box-sizing: border-box;
            overflow: hidden;
            word-wrap: break-word;
        }
        .social-btn:hover {
            transform: translateY(-2px);
            color: white;
            text-decoration: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .social-btn-container{
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            flex-wrap: wrap;
        }
        .social-btn.facebook { background: #1877f2; }
        .social-btn.twitter { background: #1da1f2; }
        .social-btn.whatsapp { background: #25d366; }
        .social-btn.telegram { background: #0088cc; }
        .social-btn.copy { background: #6c757d; }
        .social-btn.print { background: #28a745; }
        .read-more-section {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 1rem;
            margin: 0.5rem 0;
            border: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .latest-news-title {
            font-size: 0.8rem;
            margin-bottom: 0.2rem;
            padding: 0.2rem 0;
            border-bottom: 1px solid #e9ecef;
        }
        .latest-news-title:last-child {
            border-bottom: none;
        }
        .latest-news-title a {
            color: #495057;
            text-decoration: none;
            transition: color 0.2s ease;
        }
        .latest-news-title a:hover {
            color: #dc3545;
            text-decoration: underline;
        }
        /* Tweet embed styles for public view */
        .tweet-embed-container {
            margin: 20px 0;
            text-align: center;
            max-width: 100%;
            overflow: hidden;
        }
        .tweet-embed-placeholder {
            display: inline-block;
            max-width: 100%;
            min-height: 200px;
            background: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-radius: 8px;
            padding: 20px;
            margin: 10px 0;
        }
        .tweet-embed-placeholder:empty::before {
            content: \"Loading tweet...\";
            color: #657786;
            font-style: italic;
        }
        /* Twitter widget responsive styles */
        .twitter-tweet {
            margin: 0 auto !important;
            max-width: 100% !important;
        }
        /* Ensure tweets are responsive */
        .twitter-tweet-rendered {
            max-width: 100% !important;
            width: auto !important;
        }
        
        /* Print styles */
        @media print {
            .social-media-buttons,
            .read-more-section,
            .navbar,
            .footer,
            .sidebar {
                display: none !important;
            }
            .container {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            body {
                font-size: 12pt !important;
                line-height: 1.4 !important;
                color: #000 !important;
                background: #fff !important;
            }
            h1, h2, h3, h4, h5, h6 {
                color: #000 !important;
                page-break-after: avoid;
            }
            img {
                max-width: 100% !important;
                height: auto !important;
            }
            a {
                color: #000 !important;
                text-decoration: none !important;
            }
            .news-image-container {
                text-align: center;
                margin: 20px 0;
            }
        }
        ';

        // Set meta tags for the news article
        $data = [
            'news' => $news,
            'categories' => $categories,
            'latestNews' => $latestNews,
            'customStyles' => $customStyles,
            'title' => $news['title'] . ' - বারিন্দ পোস্ট',
            'meta_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'meta_keywords' => 'বারিন্দ পোস্ট, ' . $news['title'] . ', রাজশাহী সংবাদ, বাংলাদেশ সংবাদ',
            'og_title' => $news['title'],
            'og_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'og_type' => 'article',
            'og_image' => og_image_url($news),
            'twitter_card' => 'summary_large_image',
            'twitter_title' => $news['title'],
            'twitter_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'twitter_image' => og_image_url($news)
        ];
        
        return view('public/news', $data);
    }

    /**
     * Uncached view-count beacon, pinged by the article page's JS on every load.
     */
    public function trackViewBeacon($id)
    {
        $this->trackNewsView((int) $id);

        return $this->response->setStatusCode(204);
    }

    public function newsByTitle($title)
    {
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        // URL decode the title
        $decodedTitle = urldecode($title);
        
        // Find news by title
        $news = $newsModel->where('title', $decodedTitle)->where('status', 'published')->first();
        
        if (!$news) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        
        // Track the view
        // View counting happens via the POST /news/view/{id} beacon (trackViewBeacon):
        // this page is served from the page cache, so a server-side count here
        // would only fire once per cache TTL.
        
        // Custom styles for news page (same as main news method)
        $customStyles = '
        .news-img {
            border-radius: 1rem;
            object-fit: cover;
            width: 100%;
            height: auto;
            max-height: none;
        }
        .back-btn {
            border-radius: 2rem;
            padding: 0.5rem 1.5rem;
            font-weight: 500;
        }
        .news-container {
            max-width: 100%;
        }
        .news-image-container {
            margin: 0 0 1.5rem 0;
        }
        .news-image-container img {
            width: 100%;
            height: auto;
            object-fit: cover;
            border-radius: 0;
        }
        .news-image-container figcaption {
            padding: 0;
        }
        .reporter-badge {
            background: #dc3545;
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 1rem;
            text-align: center;
        }
        .social-media-buttons {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 1rem;
            margin-bottom: 1rem;
            width: 100%;
            box-sizing: border-box;
        }
        .social-btn {
            display: inline-block;
            width: auto;
            max-width: 100%;
            padding: 0.5rem 1rem;
            margin: 0.25rem;
            border-radius: 0.5rem;
            text-decoration: none;
            color: white;
            font-weight: 500;
            transition: all 0.3s ease;
            text-align: center;
            font-size: 1rem;
            line-height: 1;
            min-height: 35px;
            box-sizing: border-box;
            overflow: hidden;
            word-wrap: break-word;
        }
        .social-btn:hover {
            transform: translateY(-2px);
            color: white;
            text-decoration: none;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .social-btn-container{
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
            flex-wrap: wrap;
        }
        .social-btn.facebook { background: #1877f2; }
        .social-btn.twitter { background: #1da1f2; }
        .social-btn.whatsapp { background: #25d366; }
        .social-btn.telegram { background: #0088cc; }
        .social-btn.copy { background: #6c757d; }
        .read-more-section {
            background: #f8f9fa;
            padding: 2rem;
            border-radius: 1rem;
            margin: 2rem 0;
            border: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .read-more-section h4 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #333;
        }
        .latest-news-title {
            font-size: 0.6rem;
            margin-bottom: 0.2rem;
            padding: 0.2rem 0;
            border-bottom: 1px solid #e9ecef;
        }
        .latest-news-title:last-child {
            border-bottom: none;
        }
        .latest-news-title a {
            color: #495057;
            text-decoration: none;
            transition: color 0.2s ease;
        }
        .latest-news-title a:hover {
            color: #dc3545;
            text-decoration: underline;
        }
        /* Tweet embed styles for public view */
        .tweet-embed-container {
            margin: 20px 0;
            text-align: center;
            max-width: 100%;
            overflow: hidden;
        }
        .tweet-embed-placeholder {
            display: inline-block;
            max-width: 100%;
            min-height: 200px;
            background: #f8f9fa;
            border: 1px solid #e1e8ed;
            border-radius: 8px;
            padding: 20px;
            margin: 10px 0;
        }
        .tweet-embed-placeholder:empty::before {
            content: \"Loading tweet...\";
            color: #657786;
            font-style: italic;
        }
        /* Twitter widget responsive styles */
        .twitter-tweet {
            margin: 0 auto !important;
            max-width: 100% !important;
        }
        /* Ensure tweets are responsive */
        .twitter-tweet-rendered {
            max-width: 100% !important;
            width: auto !important;
        }
        ';
        
        // Set meta tags for the news article
        $data = [
            'news' => $news, 
            'categories' => $categories,
            'customStyles' => $customStyles,
            'title' => $news['title'] . ' - বারিন্দ পোস্ট',
            'meta_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'meta_keywords' => 'বারিন্দ পোস্ট, ' . $news['title'] . ', রাজশাহী সংবাদ, বাংলাদেশ সংবাদ',
            'og_title' => $news['title'],
            'og_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'og_type' => 'article',
            'og_image' => og_image_url($news),
            'twitter_card' => 'summary_large_image',
            'twitter_title' => $news['title'],
            'twitter_description' => seo_description($news, ' - বারিন্দ পোস্টে প্রকাশিত সর্বশেষ সংবাদ।'),
            'twitter_image' => og_image_url($news)
        ];
        
        return view('public/news', $data);
    }

    public function tag($slug)
    {
        $this->cachePage(60);
        $tagModel = new TagModel();
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        $tag = $tagModel->where('name', $slug)->first();
        if (!$tag) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $news = $newsModel->getNewsByTag($slug, 20);
        return view('public/tag', [
            'tag' => $tag,
            'news' => $news,
            'categories' => $categories
        ]);
    }

    public function search()
    {
        $query = $this->request->getGet('q');
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        
        $news = [];
        $categories = $categoryModel->findAll();
        
        if ($query) {
            $news = $newsModel->searchNews($query, 20);
        }
        
        return view('public/search', [
            'query' => $query,
            'news' => $news,
            'categories' => $categories
        ]);
    }

    public function privacy()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        return view('public/privacy', [
            'categories' => $categories
        ]);
    }

    public function terms()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        return view('public/terms', [
            'categories' => $categories
        ]);
    }

    public function contact()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        return view('public/contact', [
            'categories' => $categories
        ]);
    }

    public function submitContact()
    {
        // Check if it's a POST request
        if ($this->request->getMethod() !== 'post') {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid request method']);
        }

        // Get form data (trimmed to the contacts column sizes)
        $name = mb_substr(trim((string) $this->request->getPost('name')), 0, 100);
        $email = mb_substr(trim((string) $this->request->getPost('email')), 0, 100);
        $phone = mb_substr(trim((string) $this->request->getPost('phone')), 0, 20);
        $subject = mb_substr(trim((string) $this->request->getPost('subject')), 0, 100);
        $message = trim((string) $this->request->getPost('message'));
        $newsletter = $this->request->getPost('newsletter') ? 1 : 0;

        // Validate required fields
        if (empty($name) || empty($email) || empty($subject) || empty($message)) {
            return $this->response->setJSON(['success' => false, 'message' => 'সব প্রয়োজনীয় তথ্য পূরণ করুন']);
        }

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->response->setJSON(['success' => false, 'message' => 'সঠিক ইমেইল ঠিকানা দিন']);
        }

        try {
            // Save to database (you'll need to create a contacts table)
            $db = \Config\Database::connect();
            
            $data = [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'subject' => $subject,
                'message' => $message,
                'newsletter_subscribed' => $newsletter,
                'created_at' => date('Y-m-d H:i:s'),
                'ip_address' => $this->request->getIPAddress()
            ];

            $db->table('contacts')->insert($data);

            // Send email notification (optional)
            // $this->sendContactEmail($data);

            return $this->response->setJSON([
                'success' => true, 
                'message' => 'আপনার বার্তা সফলভাবে পাঠানো হয়েছে। আমরা শীঘ্রই আপনার সাথে যোগাযোগ করব।'
            ]);

        } catch (\Throwable $e) {
            log_message('error', 'Contact form save failed: ' . $e->getMessage());

            return $this->response->setJSON([
                'success' => false, 
                'message' => 'দুঃখিত, একটি সমস্যা হয়েছে। অনুগ্রহ করে আবার চেষ্টা করুন।'
            ]);
        }
    }

    public function ads()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        
        return view('public/ads', [
            'categories' => $categories
        ]);
    }

    public function about()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        return view('public/about', ['categories' => $categories]);
    }

    /**
     * Full XML sitemap (robots.txt points here): home, the static pages,
     * every section with enough content to be in the menu, and every
     * published article. Cached like the other public pages and purged on
     * every news change. Submit https://<site>/sitemap.xml in Search Console
     * alongside /news-sitemap.xml.
     */
    public function sitemap()
    {
        $this->cachePage(60);

        $entry = static function (string $path, ?string $lastmod = null): string {
            return "  <url>\n"
                 . '    <loc>' . htmlspecialchars(base_url($path), ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n"
                 . ($lastmod ? '    <lastmod>' . date('c', strtotime($lastmod)) . "</lastmod>\n" : '')
                 . "  </url>\n";
        };

        $articles = (new NewsModel())
            ->select('slug, published_at, updated_at')
            ->where('status', 'published')
            ->orderBy('published_at', 'DESC')
            ->findAll(45000); // one sitemap file holds at most 50,000 URLs

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
             . $entry('', $articles[0]['published_at'] ?? null);

        foreach (['barind-post', 'contact', 'privacy', 'terms', 'ads'] as $page) {
            $xml .= $entry($page);
        }
        foreach (menu_categories((new CategoryModel())->findAll()) as $category) {
            $xml .= $entry('section/' . rawurlencode($category['slug']));
        }
        foreach ($articles as $article) {
            $xml .= $entry('news/' . rawurlencode($article['slug']), $article['updated_at'] ?: $article['published_at']);
        }
        $xml .= '</urlset>';

        return $this->response->setContentType('application/xml', 'UTF-8')->setBody($xml);
    }

    /**
     * Track news view in the database
     */
    private function trackNewsView($newsId)
    {
        $newsModel = new \App\Models\NewsModel();
        $ipAddress = $this->request->getIPAddress();
        
        return $newsModel->trackView($newsId, $ipAddress, $this->request->getHeaderLine('User-Agent'));
    }

    /**
     * Open Graph image for an article without a photo: a GD-rendered headline
     * card (the same renderer as the admin Photo Card tool), cached on disk under
     * writable/og keyed by title + updated_at so edits regenerate it.
     */
    public function ogImage($id)
    {
        $news = (new \App\Models\NewsModel())->find((int) $id);
        if (! $news || $news['status'] !== 'published') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // A card the editor saved in admin → Photo Cards beats the generated one.
        $stored = photo_card_share_path((int) $id);
        if (is_file($stored)) {
            return $this->response
                ->setHeader('Content-Type', 'image/png')
                ->removeHeader('Cache-Control')
                ->setHeader('Cache-Control', 'public, max-age=86400')
                ->setBody((string) file_get_contents($stored));
        }

        $dir = WRITEPATH . 'og/';
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . (int) $id . '-' . substr(md5(\App\Libraries\PhotoCard::VERSION . '|' . $news['title'] . '|' . ($news['updated_at'] ?? '') . '|' . ($news['image_url'] ?? '')), 0, 10) . '.png';
        if (! is_file($file)) {
            $category = empty($news['category_id']) ? null : (new \App\Models\CategoryModel())->find($news['category_id']);
            $news['category_name'] = $category['name'] ?? '';
            file_put_contents($file, (new \App\Libraries\PhotoCard())->render($news, 'default'));
        }

        return $this->response
            ->setHeader('Content-Type', 'image/png')
            ->removeHeader('Cache-Control')                       // drop the framework's default no-store
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($file));
    }

    /** An article's photo as a light 1200×630 JPEG for link previews, cached under writable/og. */
    public function ogPhoto($id)
    {
        $news = (new \App\Models\NewsModel())->find((int) $id);
        if (! $news || $news['status'] !== 'published' || empty($news['image_url'])) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $dir = WRITEPATH . 'og/';
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . (int) $id . '-' . substr(md5(\App\Libraries\PhotoCard::VERSION . '|' . $news['image_url']), 0, 10) . '.jpg';
        if (! is_file($file)) {
            $jpeg = (new \App\Libraries\PhotoCard())->renderPhoto($news['image_url']);
            if ($jpeg === null) {
                return redirect()->to(get_image_url($news['image_url']));
            }
            file_put_contents($file, $jpeg);
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($file));
    }

    /**
     * Google News sitemap: published articles from the last 48 hours (Google
     * ignores older entries), newest first, at most 1000. Cached briefly and
     * purged on every news change like the other public pages.
     *
     * Submit https://<site>/news-sitemap.xml in Search Console.
     */
    public function newsSitemap()
    {
        $this->cachePage(60);

        $rows = (new \App\Models\NewsModel())
            ->select('slug, title, published_at')
            ->where('status', 'published')
            ->where('published_at >=', date('Y-m-d H:i:s', strtotime('-48 hours')))
            ->orderBy('published_at', 'DESC')
            ->findAll(1000);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
        foreach ($rows as $row) {
            $xml .= "  <url>\n"
                  . '    <loc>' . htmlspecialchars(base_url('news/' . rawurlencode($row['slug'])), ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n"
                  . "    <news:news>\n"
                  . "      <news:publication>\n"
                  . "        <news:name>বারিন্দ পোস্ট</news:name>\n"
                  . "        <news:language>bn</news:language>\n"
                  . "      </news:publication>\n"
                  . '      <news:publication_date>' . date('c', strtotime($row['published_at'])) . "</news:publication_date>\n"
                  . '      <news:title>' . htmlspecialchars($row['title'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</news:title>\n"
                  . "    </news:news>\n"
                  . "  </url>\n";
        }
        $xml .= '</urlset>';

        return $this->response->setContentType('application/xml', 'UTF-8')->setBody($xml);
    }

    /**
     * Generate RSS feed for all news
     */
    public function rss()
    {
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        
        // Get latest published news (last 50 articles)
        $news = $newsModel->getAllPublishedNews(50);
        
        // Set proper headers for RSS
        $this->response->setContentType('application/rss+xml; charset=UTF-8');
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '  <channel>' . "\n";
        $xml .= '    <title>বারিন্দ পোস্ট - সর্বশেষ সংবাদ</title>' . "\n";
        $xml .= '    <link>' . base_url() . '</link>' . "\n";
        $xml .= '    <description>রাজশাহী ও বাংলাদেশের সর্বশেষ সংবাদ। বারিন্দ পোস্টে প্রকাশিত সব খবর জানুন।</description>' . "\n";
        $xml .= '    <language>bn</language>' . "\n";
        $xml .= '    <lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";
        $xml .= '    <atom:link href="' . base_url('rss') . '" rel="self" type="application/rss+xml" />' . "\n";
        
        foreach ($news as $article) {
            // Get category name
            $category = $categoryModel->find($article['category_id']);
            $categoryName = $category ? $category['name'] : '';
            
            // Clean content for RSS (remove HTML tags, limit length)
            $content = strip_tags($article['content']);
            $content = mb_substr($content, 0, 500) . (mb_strlen($content) > 500 ? '...' : '');
            
            // Format date
            $pubDate = date('r', strtotime($article['published_at']));
            
            $xml .= '    <item>' . "\n";
            $xml .= '      <title>' . htmlspecialchars($article['title'], ENT_XML1, 'UTF-8') . '</title>' . "\n";
            $xml .= '      <link>' . base_url('news/' . $article['slug']) . '</link>' . "\n";
            $xml .= '      <guid>' . base_url('news/' . $article['slug']) . '</guid>' . "\n";
            $xml .= '      <pubDate>' . $pubDate . '</pubDate>' . "\n";
            $xml .= '      <category>' . htmlspecialchars($categoryName, ENT_XML1, 'UTF-8') . '</category>' . "\n";
            $xml .= '      <description>' . htmlspecialchars($content, ENT_XML1, 'UTF-8') . '</description>' . "\n";
            
            // Add image if available
            if (!empty($article['image_url'])) {
                $xml .= '      <enclosure url="' . base_url($article['image_url']) . '" type="image/jpeg" />' . "\n";
            }
            
            $xml .= '    </item>' . "\n";
        }
        
        $xml .= '  </channel>' . "\n";
        $xml .= '</rss>';
        
        return $this->response->setBody($xml);
    }

    /**
     * Show RSS feed information page
     */
    public function rssInfo()
    {
        $categoryModel = new CategoryModel();
        $categories = $categoryModel->findAll();
        return view('public/rss_info', ['categories' => $categories]);
    }

    /**
     * Generate RSS feed for specific category
     */
    public function rssCategory($slug)
    {
        $newsModel = new NewsModel();
        $categoryModel = new CategoryModel();
        
        // Get category
        $category = $categoryModel->where('slug', $slug)->first();
        if (!$category) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        
        // Get latest published news from this category (last 30 articles)
        $news = $newsModel->getNewsByCategory($category['id'], 30);
        
        // Set proper headers for RSS
        $this->response->setContentType('application/rss+xml; charset=UTF-8');
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
        $xml .= '  <channel>' . "\n";
        $xml .= '    <title>' . htmlspecialchars($category['name'], ENT_XML1, 'UTF-8') . ' - বারিন্দ পোস্ট</title>' . "\n";
        $xml .= '    <link>' . base_url('section/' . $category['slug']) . '</link>' . "\n";
        $xml .= '    <description>' . htmlspecialchars($category['name'], ENT_XML1, 'UTF-8') . ' বিভাগের সর্বশেষ সংবাদ। বারিন্দ পোস্টে প্রকাশিত ' . htmlspecialchars($category['name'], ENT_XML1, 'UTF-8') . ' সম্পর্কিত সব খবর জানুন।</description>' . "\n";
        $xml .= '    <language>bn</language>' . "\n";
        $xml .= '    <lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";
        $xml .= '    <atom:link href="' . base_url('rss/category/' . $category['slug']) . '" rel="self" type="application/rss+xml" />' . "\n";
        
        foreach ($news as $article) {
            // Clean content for RSS (remove HTML tags, limit length)
            $content = strip_tags($article['content']);
            $content = mb_substr($content, 0, 500) . (mb_strlen($content) > 500 ? '...' : '');
            
            // Format date
            $pubDate = date('r', strtotime($article['published_at']));
            
            $xml .= '    <item>' . "\n";
            $xml .= '      <title>' . htmlspecialchars($article['title'], ENT_XML1, 'UTF-8') . '</title>' . "\n";
            $xml .= '      <link>' . base_url('news/' . $article['slug']) . '</link>' . "\n";
            $xml .= '      <guid>' . base_url('news/' . $article['slug']) . '</guid>' . "\n";
            $xml .= '      <pubDate>' . $pubDate . '</pubDate>' . "\n";
            $xml .= '      <category>' . htmlspecialchars($category['name'], ENT_XML1, 'UTF-8') . '</category>' . "\n";
            $xml .= '      <description>' . htmlspecialchars($content, ENT_XML1, 'UTF-8') . '</description>' . "\n";
            
            // Add image if available
            if (!empty($article['image_url'])) {
                $xml .= '      <enclosure url="' . base_url($article['image_url']) . '" type="image/jpeg" />' . "\n";
            }
            
            $xml .= '    </item>' . "\n";
        }
        
        $xml .= '  </channel>' . "\n";
        $xml .= '</rss>';
        
        return $this->response->setBody($xml);
    }
} 