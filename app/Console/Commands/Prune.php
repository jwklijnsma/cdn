<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\PurgeRequest;
use Illuminate\Console\Command;

class Prune extends Command
{
    protected $signature = 'cdn:prune';

    protected $description = 'Remove audit entries older than a year and purge history older than a month';

    public function handle(): int
    {
        $audit = AuditLog::query()->where('created_at', '<', now()->subYear())->delete();
        // The newest purge stays, so edge nodes keep a stable "latest purge" to acknowledge.
        $purges = PurgeRequest::query()->where('created_at', '<', now()->subMonth())
            ->where('id', '<', (int) PurgeRequest::query()->max('id'))->delete();
        $this->line("Pruned {$audit} audit entries and {$purges} purge requests.");

        return self::SUCCESS;
    }
}
