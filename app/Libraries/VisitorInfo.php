<?php

namespace App\Libraries;

use Config\Visitors;
use MaxMind\Db\Reader;

/**
 * What news_views keeps about a reader: a keyed hash of the IP address (to recognise
 * a repeat view), a country code and the browser's user agent. None of them may ever stop a view
 * from being counted, so a missing key, file or library only means less detail.
 */
class VisitorInfo
{
    public function __construct(private ?Visitors $config = null)
    {
        $this->config ??= config('Visitors');
    }

    /** Value for news_views.viewer_ip (VARCHAR 45): "h:" + 40 hex characters, or the IP when no key is set. */
    public function identifier(string $ip): string
    {
        // Keyed, because a bare hash of an IPv4 address is reversed by trying every address.
        return $this->config->hashKey === ''
            ? $ip
            : 'h:' . substr(hash_hmac('sha256', $ip, $this->config->hashKey), 0, 40);
    }

    /** Value for news_views.user_agent (VARCHAR 255), or null when the browser sent none. */
    public function userAgent(string $userAgent): ?string
    {
        // The header is whatever the client sends: invalid UTF-8 would make MySQL refuse the row.
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($userAgent, 'UTF-8')));

        return $clean === '' ? null : mb_substr($clean, 0, 255, 'UTF-8');
    }

    /** ISO 3166-1 alpha-2 country code, or null when it cannot be told. */
    public function countryCode(string $ip): ?string
    {
        if (! is_file($this->config->geoFile) || ! class_exists(Reader::class)) {
            return null;
        }

        try {
            $reader = new Reader($this->config->geoFile);
            $code   = $reader->get($ip)['country']['iso_code'] ?? null;
            $reader->close();
        } catch (\Throwable $e) {
            log_message('error', 'Country lookup failed: ' . $e::class); // never log the IP itself

            return null;
        }

        // ZZ is the "unknown or reserved" code.
        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) && $code !== 'ZZ' ? $code : null;
    }
}
