<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use MaxMind\Db\Reader;

/**
 * Download the free DB-IP Lite country file used for "Views by country".
 *
 *   php spark geo:update        (run monthly, e.g. from a cPanel cron job)
 *
 * Data: https://db-ip.com, CC BY 4.0 — the dashboard panel carries the required link.
 */
class GeoUpdate extends BaseCommand
{
    protected $group       = 'Maintenance';
    protected $name        = 'geo:update';
    protected $description = 'Download the current IP-to-country file (DB-IP Lite).';

    public function run(array $params)
    {
        $target = config('Visitors')->geoFile;
        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0775, true)) {
            CLI::error('Cannot create ' . dirname($target));

            return EXIT_ERROR;
        }

        // This month's file may not be out yet on the 1st, so fall back to last month's.
        foreach (['first day of this month', 'first day of last month'] as $when) {
            $month = date('Y-m', strtotime($when));
            $new   = $target . '.new';

            try {
                $response = service('curlrequest')->get(
                    "https://download.db-ip.com/free/dbip-country-lite-{$month}.mmdb.gz",
                    ['http_errors' => false, 'timeout' => 120],
                );
                $data = $response->getStatusCode() === 200 ? @gzdecode((string) $response->getBody()) : false;
                if ($data === false || file_put_contents($new, $data) !== strlen($data)) {
                    CLI::write("No usable file for {$month}.", 'yellow');

                    continue;
                }

                // Prove it works before it replaces the current file.
                $reader = new Reader($new);
                $code   = $reader->get('8.8.8.8')['country']['iso_code'] ?? null;
                $reader->close();
                if ($code === null) {
                    throw new \RuntimeException('the file has no country data');
                }
            } catch (\Throwable $e) {
                @unlink($new);
                CLI::write("{$month}: " . $e->getMessage(), 'yellow');

                continue;
            }

            if (! rename($new, $target)) {
                break;
            }
            CLI::write("Country file for {$month} saved to {$target}", 'green');

            return EXIT_SUCCESS;
        }

        CLI::error('Country file not updated; any existing file is still in use.');

        return EXIT_ERROR;
    }
}
