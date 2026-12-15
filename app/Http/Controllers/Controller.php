<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Dns\DnsSync;

abstract class Controller
{
    /** Pushes a site to PowerDNS; returns a warning for the user when that failed. */
    protected function syncDns(Site $site): ?string
    {
        return app(DnsSync::class)->site($site)
            ? null
            : 'Saved, but PowerDNS was not updated: '.$site->dns_error.' The scheduler retries every few minutes.';
    }

    /** Node changes touch every zone that has proxied records. */
    protected function syncAllDns(): ?string
    {
        $failed = app(DnsSync::class)->all();

        return $failed === 0 ? null : "Saved, but {$failed} zone(s) could not be updated in PowerDNS. The scheduler retries every few minutes.";
    }
}
