<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * quote_speakers: people quoted on photo cards (name, title, photo, crop), so the next
 * quote card can reuse them. Photos are files in public/uploads/speakers/.
 */
class QuoteSpeakers20261228000001 extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver !== 'MySQLi') {
            return;
        }

        $this->db->query("CREATE TABLE IF NOT EXISTS `quote_speakers` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down()
    {
        $this->forge->dropTable('quote_speakers', true);
    }
}
