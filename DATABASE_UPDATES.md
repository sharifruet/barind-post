# Database Updates for Featured News Functionality

## Overview
This document outlines the database updates needed to support the featured/unfeatured news functionality.

## Current Database Structure
The `dbscript.sql` file already includes the correct structure for the news table with the `featured` field:

```sql
CREATE TABLE IF NOT EXISTS news (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    subtitle VARCHAR(255),
    lead_text TEXT,
    content TEXT NOT NULL,
    author_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED,
    status ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'draft',
    featured BOOLEAN NOT NULL DEFAULT FALSE,  -- This field is already included
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    published_at DATETIME NULL,
    image_url VARCHAR(255),
    slug VARCHAR(255),
    source VARCHAR(255),
    dateline VARCHAR(255),
    word_count INT UNSIGNED,
    language VARCHAR(5) NOT NULL DEFAULT 'bn',
    FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

## For Existing Databases
If you have an existing database that doesn't have the `featured` column, run the `update_featured_column.sql` script:

```bash
mysql -u your_username -p your_database_name < update_featured_column.sql
```

## Sample Data
The `dbscript.sql` already includes sample news articles with featured status:

- Some articles have `featured = 1` (featured)
- Some articles have `featured = 0` (not featured)

## Verification
To verify the database structure is correct, run:

```sql
DESCRIBE news;
```

You should see the `featured` column with type `BOOLEAN` and default value `FALSE`.

## Testing the Featured Functionality
1. The news list page (`/admin/news`) will show featured status
2. You can toggle featured status using the toggle button
3. The news form includes a featured checkbox
4. Featured news can be displayed differently on the public site

## No Migration Required
Since you're using database scripts rather than CodeIgniter migrations, simply:
1. Use the existing `dbscript.sql` for new installations
2. Run `update_featured_column.sql` for existing databases that need the featured column 
---

# Lead text → key points (2026-09-17)

## What changed
No schema change. The two summary columns on `news` changed meaning:

| Column | Before | Now |
|---|---|---|
| `subtitle` (VARCHAR 255) | rarely used | **the standfirst** — one sentence under the headline; also the card excerpt and the meta / Open Graph / Twitter description |
| `lead_text` (TEXT) | the standfirst | **key points** — one per line, rendered as an “এক নজরে” bullet box above the body (`key_points()` in `app/Helpers/text_helper.php`). A single line is rendered as a plain intro paragraph, so legacy rows still look right. |

Fallback order everywhere (`story_excerpt()`, `seo_description()`): subtitle → key points → content/title.
The automation API accepts `lead_text` as a string or an array of points (also under the alias `key_points`).

## Data migration (run once on production)
Existing articles have a one-sentence `lead_text` and, mostly, no `subtitle`. Move that sentence
into `subtitle` so it keeps its standfirst/SEO role; rows that already have a subtitle are left alone
(their single-line `lead_text` still renders as a paragraph):

```sql
UPDATE news
SET    subtitle = lead_text, lead_text = NULL
WHERE  (subtitle IS NULL OR subtitle = '')
  AND  lead_text IS NOT NULL AND lead_text <> ''
  AND  lead_text NOT LIKE '%\n%'
  AND  CHAR_LENGTH(lead_text) <= 255;
```

`dbscript.sql` needs no change: its sample rows already carry both a subtitle and a lead sentence.

---

# Suggested lead image for automation drafts (2026-09-17)

## What changed
New nullable column on `news`: `suggested_image_url VARCHAR(500)`. The n8n pipelines record the
source page's `og:image` / `twitter:image` / first article image there as a **suggestion** for the
editor, shown in the admin **Incoming** queue (`/admin/incoming`). It is never rendered on the
public site: the editor adopts it with one click ("Use image"), which downloads the file into
`public/uploads/news/`, records it in `images`, and sets `image_url` — the same as a manual upload.

Also in `dbscript.sql` and as migration `2026-09-17-000000_add_suggested_image_to_news.php`.

## Run once on production
```sql
ALTER TABLE news ADD COLUMN suggested_image_url VARCHAR(500) NULL AFTER content_hash;
```

---

# Schema changes from 2026-09-18 on: migrations first

The schema now has one source of truth: `app/Database/Schema/baseline.sql` (applied by the
`2026-09-18-000000_baseline_schema` migration) plus every later migration in
`app/Database/Migrations/`. `dbscript.sql` is **generated** by `php spark schema:dump` and must not
be edited by hand. Sample content is `app/Database/Schema/sample_data.sql` (`php spark db:seed SampleDataSeeder`).

For a new change: write a migration → `php spark migrate` locally → `php spark schema:dump` → commit
migration + `dbscript.sql` → add the production SQL to this file (or run `php spark migrate` on the
server over SSH, which records it in the `migrations` table).

## One-time on production (safe, no-op DDL)
Running the baseline against a database created from the old `dbscript.sql` creates nothing (all
statements are `CREATE TABLE IF NOT EXISTS`) and only records the baseline so future migrations
apply incrementally:
```bash
php spark migrate        # over SSH; or skip — hand-applied SQL keeps working without it
```

## 2026-09-18-000001 — unify collation (`utf8mb4_unicode_ci`)
`roles`, `users`, `news_tags`, `news_views` and `cities` were created without an explicit
collation and took the server default (`utf8mb4_0900_ai_ci` on MySQL 8 unless the database was
created with `utf8mb4_unicode_ci`); every other table declares `utf8mb4_unicode_ci`. The baseline
now pins it. On production, either `php spark migrate` or:
```sql
ALTER TABLE roles      CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE users      CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE news_tags  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE news_views CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE cities     CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```
Harmless if the tables already use `utf8mb4_unicode_ci`.

## 2026-09-18-000002 — indexes for the hottest queries
Every public listing filters `status = 'published'` and sorts by `published_at`; section pages add
`category_id`; the dashboard/"most read"/repeat-view checks range over `news_views.viewed_at`.
`php spark migrate` on the server, or:
```sql
ALTER TABLE news       ADD INDEX idx_news_status_published          (status, published_at);
ALTER TABLE news       ADD INDEX idx_news_category_status_published (category_id, status, published_at);
ALTER TABLE news_views ADD INDEX idx_news_views_viewed_at           (viewed_at);
```
Code note: `DATE(viewed_at) = ?` cannot use an index — compare `viewed_at` against a range instead
(`Admin::dashboard` was changed accordingly).

## 2026-09-18-000003 — automation run reports + cross-source duplicate flags
Required by every article create (`POST /api/v1/news` and the MCP `create_news` tool): the duplicate
check selects `news.source_title`, so without these columns every create fails with a database
error before anything is saved. (Production already had them; this section was simply missing
from this file until 2026-10-22.)

Check first (phpMyAdmin → SQL):
```sql
SHOW COLUMNS FROM news WHERE Field IN ('source_title', 'possible_duplicate_of', 'duplicate_score');
SHOW TABLES LIKE 'automation_runs';
```
Then run only the statements for what is missing:
```sql
ALTER TABLE news ADD COLUMN source_title VARCHAR(500) NULL AFTER source_url;
ALTER TABLE news ADD COLUMN possible_duplicate_of INT UNSIGNED NULL AFTER content_hash;
ALTER TABLE news ADD COLUMN duplicate_score TINYINT UNSIGNED NULL AFTER possible_duplicate_of;

CREATE TABLE IF NOT EXISTS automation_runs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    workflow VARCHAR(120) NOT NULL,
    status ENUM('success','error') NOT NULL DEFAULT 'success',
    created_count INT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
    error_count INT UNSIGNED NOT NULL DEFAULT 0,
    summary JSON NULL,
    message TEXT NULL,
    execution_id VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_automation_runs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 2026-12-28-000001 — people quoted on photo cards
Keeps the name, title and photo of people used on quote cards (admin → Photo Cards) so they can be
reused. Until the table exists the cards still work; only the "Quoted people" list is missing.
`php spark migrate` on the server, or:
```sql
CREATE TABLE IF NOT EXISTS `quote_speakers` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `title` VARCHAR(200) NOT NULL DEFAULT '',
    `photo` VARCHAR(255) NOT NULL,
    `focal_x` TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `focal_y` TINYINT UNSIGNED NOT NULL DEFAULT 25,
    `zoom` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME NULL,
    `updated_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_quote_speakers_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## 2026-12-31-000001 — reader's country on article views
Adds the country to each counted view (admin → dashboard → Views by country). Until the column exists
views are still counted and the panel is hidden. `php spark migrate` on the server, or:
```sql
ALTER TABLE `news_views` ADD COLUMN `country_code` CHAR(2) NULL AFTER `viewer_ip`;
```
Also needed on the server:
1. The `maxmind-db/reader` package: `composer install --no-dev --optimize-autoloader`, or upload `vendor/`.
2. `visitors.hashKey` in `.env` (a long random string, `openssl rand -hex 32`), so IPs are stored hashed.
3. The country file: `php spark geo:update`, then monthly from a cron job. Without shell access, run it
   locally and upload `writable/geo/country.mmdb`.

Views counted earlier keep their plain IP until the two-year cleanup removes them (`NewsModel::VIEW_RETENTION_MONTHS`).

## 2026-12-31-000002 — reader's user agent on article views
Stores the browser string with each counted view, cut to 255 characters. Until the column exists views
are still counted without it. Run the previous section first, then `php spark migrate` on the server, or:
```sql
ALTER TABLE `news_views` ADD COLUMN `user_agent` VARCHAR(255) NULL AFTER `country_code`;
```
