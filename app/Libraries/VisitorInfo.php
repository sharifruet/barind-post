<?php

namespace App\Libraries;

use Config\Visitors;
use MaxMind\Db\Reader;

/**
 * Turns a reader's IP address into the two things news_views keeps: a keyed hash
 * (to recognise a repeat view) and a country code. Neither may ever stop a view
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
