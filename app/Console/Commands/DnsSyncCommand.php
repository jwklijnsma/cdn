<?php

namespace App\Console\Commands;

use App\Services\Dns\DnsSync;
use Illuminate\Console\Command;

class DnsSyncCommand extends Command
{
    protected $signature = 'cdn:dns-sync';

    protected $description = 'Make PowerDNS serve what the panel holds (all sites)';

    public function handle(DnsSync $dns): int
    {
        $failed = $dns->all();
        $this->line($failed === 0 ? 'PowerDNS is up to date.' : "{$failed} zone(s) could not be updated; see the log.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
