<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * What is remembered about a reader when an article view is counted (news_views).
 */
class Visitors extends BaseConfig
{
    /**
     * Secret for the keyed hash stored instead of the reader's IP address. Set
     * `visitors.hashKey` in .env to a long random string (`openssl rand -hex 32`).
     * Without it the plain IP is stored, as before, and the dashboard tells admins.
     * Changing it is harmless: the hash only recognises repeat views for a few minutes.
     */
    public string $hashKey = '';

    /**
     * IP-to-country file (DB-IP Lite, .mmdb), refreshed monthly by `php spark geo:update`.
     * Without it views are still counted, with no country.
     */
    public string $geoFile = WRITEPATH . 'geo/country.mmdb';
}
