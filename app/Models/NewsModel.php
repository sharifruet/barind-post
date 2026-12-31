<?php
namespace App\Models;
use CodeIgniter\Model;

class NewsModel extends Model
{
    /** How long individual views (news_views) are kept: two years. */
    public const VIEW_RETENTION_MONTHS = 24;

    protected $table = 'news';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'title', 'subtitle', 'lead_text', 'reporterRole', 'content', 'author_id', 'category_id', 'status',
        'featured', 'kicker_id', 'event_id', 'match_id', 'created_at', 'updated_at', 'published_at',
        'image_url', 'image_caption', 'image_alt_text', 'slug', 'source', 'dateline', 'word_count', 'language',
        'source_url', 'content_hash', 'suggested_image_url', 'source_title', 'possible_duplicate_of', 'duplicate_score'
    ];
    protected $returnType = 'array';

    // Every write through this model invalidates the public page cache
    // (see app/Helpers/cache_helper.php). Query-builder writes must purge themselves.
    protected $afterInsert = ['purgePublicCache'];
    protected $afterUpdate = ['purgePublicCache'];
    protected $afterDelete = ['purgePublicCache'];

    protected function purgePublicCache(array $eventData): array
    {
        purge_public_cache();

        return $eventData;
    }
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';

    // Set default values
    protected $defaultValues = [
        'language' => 'bn', // Bangla
        'status' => 'draft',
        'featured' => false
    ];

    // Optionally, add methods for tags, category, author relationships
    
    /**
     * Get most read news from a specific time period
     */
    /**
     * Best headline match among recent articles (any status but archived),
     * for cross-source duplicate flagging at intake. Compares the incoming
     * source headline and rewritten title against both stored titles.
     *
     * @return array{id:int,title:string,score:float}|null
     */
    public function findSimilar(?string $sourceTitle, ?string $title, ?string $excludeSourceUrl = null, int $days = 7, int $limit = 500): ?array
    {
        $needles = array_values(array_filter([$sourceTitle, $title], static fn ($t) => is_string($t) && trim($t) !== ''));
        if ($needles === []) {
            return null;
        }

        $builder = $this->select('id, title, source_title, source_url')
            ->where('status !=', 'archived')
            ->where('created_at >=', date('Y-m-d H:i:s', strtotime("-{$days} days")))
            ->orderBy('id', 'DESC');
        if ($excludeSourceUrl !== null && $excludeSourceUrl !== '') {
            $builder->where('source_url !=', $excludeSourceUrl);
        }

        $best = null;
        foreach ($builder->findAll($limit) as $row) {
            $haystacks = array_filter([$row['source_title'] ?? null, $row['title'] ?? null]);
            foreach ($needles as $n) {
                foreach ($haystacks as $h) {
                    $score = \App\Libraries\TitleSimilarity::score($n, $h);
                    if ($best === null || $score > $best['score']) {
                        $best = ['id' => (int) $row['id'], 'title' => $row['title'], 'score' => $score];
                    }
                }
            }
        }

        return ($best !== null && \App\Libraries\TitleSimilarity::isDuplicate($best['score'])) ? $best : null;
    }

    public function getMostReadNews($days = 3, $limit = 10)
    {
        return $this->getMostReadWithKicker($days, $limit);
    }
    
    /**
     * Get view count for a specific news article
     */
    public function getViewCount($newsId)
    {
        $db = \Config\Database::connect();
        return $db->table('news_views')
                  ->where('news_id', $newsId)
                  ->countAllResults();
    }
    
    /**
     * Get view counts for multiple news articles
     */
    public function getViewCounts($newsIds)
    {
        $viewCounts = array_fill_keys($newsIds, 0);
        if ($newsIds === []) {
            return $viewCounts;
        }

        $rows = \Config\Database::connect()->table('news_views')
                  ->select('news_id, COUNT(*) AS views')
                  ->whereIn('news_id', $newsIds)
                  ->groupBy('news_id')
                  ->get()
                  ->getResultArray();

        foreach ($rows as $row) {
            $viewCounts[$row['news_id']] = (int) $row['views'];
        }
        
        return $viewCounts;
    }
    
    /**
     * Total views of all articles per calendar month, latest month first, back to the oldest view
     * still stored (cleanupOldViews() deletes the ones past VIEW_RETENTION_MONTHS). Months without views are 0.
     *
     * @return array<string, int> 'Y-m' => views
     */
    public function getMonthlyViews(): array
    {
        $rows = \Config\Database::connect()->table('news_views')
                  ->select("DATE_FORMAT(viewed_at, '%Y-%m') AS month, COUNT(*) AS views", false)
                  ->groupBy('month')
                  ->get()
                  ->getResultArray();

        $views  = array_map('intval', array_column($rows, 'views', 'month'));
        $month  = new \DateTimeImmutable('first day of this month midnight');
        $oldest = $views === [] ? $month->format('Y-m') : min(array_keys($views));
        $totals = [];
        do {
            $key          = $month->format('Y-m');
            $totals[$key] = $views[$key] ?? 0;
            $month        = $month->modify('-1 month');
        } while ($key > $oldest);

        return $totals;
    }

    /** Periods of getViewsByCountry(): key => [starts N hours ago, ended N hours ago]. */
    public const COUNTRY_VIEW_PERIODS = [
        'last_24h' => [24, 0],
        'prev_24h' => [48, 24],
        'last_7d'  => [168, 0],
        'prev_7d'  => [336, 168],
        'last_30d' => [720, 0],
        'prev_30d' => [1440, 720],
    ];

    /**
     * Views per country in each of COUNTRY_VIEW_PERIODS, most views in the last 30 days first; null = unknown.
     * Null instead of a list while the country_code column is missing.
     *
     * @return list<array<string, int|string|null>>|null 'country' plus one count per period
     */
    public function getViewsByCountry(): ?array
    {
        $db = \Config\Database::connect();
        if (! $db->fieldExists('country_code', 'news_views')) {
            return null;
        }

        $now     = new \DateTimeImmutable();
        $ago     = static fn (int $hours): string => $now->modify("-{$hours} hours")->format('Y-m-d H:i:s');
        $builder = $db->table('news_views')->select('country_code AS country');
        foreach (self::COUNTRY_VIEW_PERIODS as $key => [$from, $to]) {
            $in = 'viewed_at >= ' . $db->escape($ago($from));
            if ($to > 0) {
                $in .= ' AND viewed_at < ' . $db->escape($ago($to));
            }
            $builder->select("SUM(CASE WHEN {$in} THEN 1 ELSE 0 END) AS {$key}", false);
        }

        $rows = $builder->where('viewed_at >=', $ago(max(array_column(self::COUNTRY_VIEW_PERIODS, 0))))
                        ->groupBy('country_code')
                        ->orderBy('last_30d', 'DESC')
                        ->orderBy('prev_30d', 'DESC')
                        ->get()
                        ->getResultArray();

        return array_map(static function (array $row): array {
            foreach (array_keys(self::COUNTRY_VIEW_PERIODS) as $key) {
                $row[$key] = (int) $row[$key];
            }

            return $row;
        }, $rows);
    }

    /**
     * Track a view for a news article. Stores a keyed hash of the IP and the
     * country, not the IP itself (see App\Libraries\VisitorInfo).
     */
    public function trackView($newsId, $ipAddress, $userAgent = '')
    {
        $db      = \Config\Database::connect();
        $visitor = new \App\Libraries\VisitorInfo();
        $viewer  = $visitor->identifier((string) $ipAddress);
        
        // Check if this IP has already viewed this news in the last 5 minutes
        $fiveMinutesAgo = date('Y-m-d H:i:s', strtotime('-5 minutes'));
        $existingView = $db->table('news_views')
                          ->where('news_id', $newsId)
                          ->where('viewer_ip', $viewer)
                          ->where('viewed_at >=', $fiveMinutesAgo)
                          ->countAllResults();
        
        // Only insert if no recent view from this IP
        if ($existingView == 0) {
            $row = [
                'news_id' => $newsId,
                'viewed_at' => date('Y-m-d H:i:s'),
                'viewer_ip' => $viewer
            ];
            // Production is migrated by hand: keep counting if a column is not there yet.
            if ($db->fieldExists('country_code', 'news_views')) {
                $row['country_code'] = $visitor->countryCode((string) $ipAddress);
            }
            if ($db->fieldExists('user_agent', 'news_views')) {
                $row['user_agent'] = $visitor->userAgent((string) $userAgent);
            }
            $db->table('news_views')->insert($row);
            
            // Occasionally clean up old view records (see VIEW_RETENTION_MONTHS)
            if (rand(1, 100) == 1) { // 1% chance to run cleanup
                $this->cleanupOldViews();
            }
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get latest news excluding a specific article
     */
    public function getLatestNewsExcluding($excludeId, $limit = 8)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.status', 'published')
                 ->where('n.id !=', $excludeId)
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
    
    /**
     * Get featured news
     */
    public function getFeaturedNews($limit = 6)
    {
        return $this->getFeaturedWithKicker($limit);
    }
    
    /**
     * Get latest news (excluding featured)
     */
    public function getLatestNews($limit = 25)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.featured', 0)
                 ->where('n.status', 'published')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
    
    /**
     * Get news by category
     */
    public function getNewsByCategory($categoryId, $limit = 20)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.category_id', $categoryId)
                 ->where('n.status', 'published')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
    
    /**
     * Get news by category slug
     */
    public function getNewsByCategorySlug($categorySlug, $limit = 20)
    {
        $categoryModel = new \App\Models\CategoryModel();
        $category = $categoryModel->where('slug', $categorySlug)->first();
        
        if (!$category) {
            return [];
        }
        
        return $this->getNewsByCategory($category['id'], $limit);
    }
    
    /**
     * Get news by slug, for the public article page.
     *
     * Published only. Drafts held back by the automation publish gate, and
     * anything discarded to 'archived' from the incoming queue, must not be
     * readable by guessing or sharing their URL — the gates are worthless if
     * the article they hold back is still served. Admin code that legitimately
     * needs unpublished rows loads them by id via findWithKicker().
     */
    public function getNewsBySlug($slug)
    {
        $db = \Config\Database::connect();

        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.slug', $slug)
                 ->where('n.status', 'published')
                 ->get()
                 ->getRowArray();
    }
    
    /**
     * Get news by title
     */
    public function getNewsByTitle($title)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.title', $title)
                 ->where('n.status', 'published')
                 ->get()
                 ->getRowArray();
    }
    
    /**
     * Search news by query
     */
    public function searchNews($query, $limit = 20)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->groupStart()
                     ->like('n.title', $query)
                     ->orLike('n.content', $query)
                 ->groupEnd()
                 ->where('n.status', 'published')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
    
    /**
     * Get news by tag
     */
    public function getNewsByTag($tagSlug, $limit = 20)
    {
        $tagModel = new \App\Models\TagModel();
        $tag = $tagModel->where('name', $tagSlug)->first();
        
        if (!$tag) {
            return [];
        }
        
        $db = \Config\Database::connect();
        $newsIds = $db->table('news_tags')
                     ->select('news_id')
                     ->where('tag_id', $tag['id'])
                     ->get()
                     ->getResultArray();
        
        $ids = array_column($newsIds, 'news_id');
        
        if (empty($ids)) {
            return [];
        }
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->whereIn('n.id', $ids)
                 ->where('n.status', 'published')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
    
    /**
     * Get all published news for RSS
     */
    public function getAllPublishedNews($limit = null)
    {
        $db = \Config\Database::connect();
        
        $query = $db->table('news n')
                   ->select('n.*, k.text as kicker, k.color as kicker_color')
                   ->join('kickers k', 'n.kicker_id = k.id', 'left')
                   ->where('n.status', 'published')
                   ->orderBy('n.published_at', 'DESC');
        
        if ($limit) {
            return $query->limit($limit)->get()->getResultArray();
        }
        
        return $query->get()->getResultArray();
    }
    
    /**
     * Delete view records from before the last VIEW_RETENTION_MONTHS calendar months. The cut-off is
     * the start of a month, so every month getMonthlyViews() shows is complete.
     */
    private function cleanupOldViews()
    {
        $db = \Config\Database::connect();
        $cutoff = (new \DateTimeImmutable('first day of this month midnight'))
            ->modify('-' . self::VIEW_RETENTION_MONTHS . ' months')
            ->format('Y-m-d H:i:s');

        $db->table('news_views')
           ->where('viewed_at <', $cutoff)
           ->delete();
    }

    /**
     * Get news with kicker information
     */
    public function findWithKicker($value, $field = 'id')
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.' . $field, $value)
                 ->get()
                 ->getRowArray();
    }

    /**
     * Get all news with kicker information
     */
    public function findAllWithKicker($limit = null, $offset = null)
    {
        $db = \Config\Database::connect();
        
        $query = $db->table('news n')
                   ->select('n.*, k.text as kicker, k.color as kicker_color')
                   ->join('kickers k', 'n.kicker_id = k.id', 'left')
                   ->orderBy('n.created_at', 'DESC');
        
        if ($limit) {
            $query->limit($limit, $offset);
        }
        
        return $query->get()->getResultArray();
    }

    /**
     * Get published news with kicker information
     */
    public function getPublishedWithKicker($limit = null, $offset = null)
    {
        $db = \Config\Database::connect();
        
        $query = $db->table('news n')
                   ->select('n.*, k.text as kicker, k.color as kicker_color')
                   ->join('kickers k', 'n.kicker_id = k.id', 'left')
                   ->where('n.status', 'published')
                   ->orderBy('n.published_at', 'DESC');
        
        if ($limit) {
            $query->limit($limit, $offset);
        }
        
        return $query->get()->getResultArray();
    }

    /**
     * Get featured news with kicker information
     */
    /**
     * Published stories with a photo from the last $hours, newest first — candidates
     * for the front page's Spotlight slot (the first one not already shown above
     * takes it). Usually empty: almost every story arrives without an image, and
     * the slot then falls back to a text card.
     */
    public function getRecentWithImages(int $hours = 48, int $limit = 6): array
    {
        return \Config\Database::connect()->table('news n')
            ->select('n.*, k.text as kicker, k.color as kicker_color')
            ->join('kickers k', 'n.kicker_id = k.id', 'left')
            ->where('n.status', 'published')
            ->where('n.image_url IS NOT NULL')
            ->where('n.image_url !=', '')
            ->where('n.published_at >=', date('Y-m-d H:i:s', time() - $hours * 3600))
            ->orderBy('n.published_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getFeaturedWithKicker($limit = 7)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.status', 'published')
                 ->where('n.featured', true)
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }

    /**
     * Update kicker usage count when news is created/updated
     */
    public function updateKickerUsage($newsId, $oldKickerId = null, $newKickerId = null)
    {
        $kickerModel = new KickerModel();
        
        // Decrement old kicker usage
        if ($oldKickerId) {
            $oldKicker = $kickerModel->find($oldKickerId);
            if ($oldKicker) {
                $kickerModel->update($oldKickerId, [
                    'usage_count' => max(0, $oldKicker['usage_count'] - 1)
                ]);
            }
        }
        
        // Increment new kicker usage
        if ($newKickerId) {
            $newKicker = $kickerModel->find($newKickerId);
            if ($newKicker) {
                $kickerModel->update($newKickerId, [
                    'usage_count' => $newKicker['usage_count'] + 1
                ]);
            }
        }
    }

    /**
     * Get news list with kicker info for admin based on user role.
     * Newest first; $limit/$offset page through it (the admin list shows 100 per page).
     */
    public function getNewsListForAdmin($userRole, $userId = null, $limit = null, $offset = 0)
    {
        if ($userRole === 'reporter') {
            // Reporters can only see their own news
            return $this->getNewsByAuthorWithKicker($userId, $limit, $offset);
        }

        // Editors, sub-editors, and admins can see all news
        return $this->findAllWithKicker($limit, $offset);
    }

    /**
     * Article counts by status for the admin list header — over everything the
     * user may see, not just the current page.
     *
     * @return array{all:int,published:int,draft:int,archived:int}
     */
    public function countNewsForAdmin($userRole, $userId = null): array
    {
        $builder = \Config\Database::connect()->table('news')
                     ->select('status, COUNT(*) AS n')
                     ->groupBy('status');

        if ($userRole === 'reporter') {
            $builder->where('author_id', $userId);
        }

        $counts = ['all' => 0, 'published' => 0, 'draft' => 0, 'archived' => 0];
        foreach ($builder->get()->getResultArray() as $row) {
            $counts['all'] += (int) $row['n'];
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * Get news with kicker info for a specific author
     */
    public function getNewsByAuthorWithKicker($authorId, $limit = null, $offset = null)
    {
        $db = \Config\Database::connect();
        
        $query = $db->table('news n')
                   ->select('n.*, k.text as kicker, k.color as kicker_color')
                   ->join('kickers k', 'n.kicker_id = k.id', 'left')
                   ->where('n.author_id', $authorId)
                   ->orderBy('n.created_at', 'DESC');
        
        if ($limit) {
            $query->limit($limit, $offset);
        }
        
        return $query->get()->getResultArray();
    }

    /**
     * Get latest news with kicker info
     */
    public function getLatestWithKicker($limit = 20, $offset = 0)
    {
        $db = \Config\Database::connect();
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->where('n.status', 'published')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit, $offset)
                 ->get()
                 ->getResultArray();
    }

    /**
     * Get most read news with kicker info
     */
    public function getMostReadWithKicker($days = 3, $limit = 10)
    {
        $db = \Config\Database::connect();
        $timeAgo = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        return $db->table('news n')
                 ->select('n.*, k.text as kicker, k.color as kicker_color, COUNT(nv.id) as view_count')
                 ->join('kickers k', 'n.kicker_id = k.id', 'left')
                 ->join('news_views nv', 'n.id = nv.news_id', 'left')
                 ->where('n.status', 'published')
                 ->where('n.published_at >=', $timeAgo)
                 ->groupBy('n.id')
                 ->orderBy('view_count', 'DESC')
                 ->orderBy('n.published_at', 'DESC')
                 ->limit($limit)
                 ->get()
                 ->getResultArray();
    }
} 