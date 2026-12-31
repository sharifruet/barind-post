<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * news_views.user_agent: the reader's browser string (App\Libraries\VisitorInfo),
 * cut to 255 characters. NULL = not sent, or an older view.
 */
class NewsViewsUserAgent20261231000002 extends Migration
{
    public function up()
    {
        if ($this->db->DBDriver !== 'MySQLi' || $this->db->fieldExists('user_agent', 'news_views')) {
            return;
        }

        $this->db->query('ALTER TABLE `news_views` ADD COLUMN `user_agent` VARCHAR(255) NULL AFTER `country_code`');
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query('ALTER TABLE `news_views` DROP COLUMN `user_agent`');
        }
    }
}
