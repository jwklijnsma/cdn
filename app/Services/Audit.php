<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

/** Who did what: every change made through the panel is written to the audit log. */
final class Audit
{
    /** @param array<string, mixed> $meta never put secrets in here */
    public static function log(string $action, ?string $subject = null, array $meta = [], ?string $actor = null): void
    {
        $user = Auth::user();
        AuditLog::create([
            'user_id' => $user?->id,
            'actor' => $actor ?? $user?->email,
            'action' => $action,
            'subject' => $subject,
            'meta' => $meta ?: null,
            'ip' => request()?->ip(),
        ]);
    }
}
