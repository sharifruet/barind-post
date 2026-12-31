<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * news_views.country_code: the reader's country, looked up from the IP when the
 * view is counted (App\Libraries\VisitorInfo). NULL = unknown, or an older view.
 */
class NewsViewsCountry20261231000001 extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver !== 'MySQLi' || $this->db->fieldExists('country_code', 'news_views')) {
            return;
        }

        $this->db->query('ALTER TABLE `news_views` ADD COLUMN `country_code` CHAR(2) NULL AFTER `viewer_ip`');
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query('ALTER TABLE `news_views` DROP COLUMN `country_code`');
        }
    }
}
