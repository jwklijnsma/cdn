<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    protected $fillable = ['label', 'cert_pem', 'key_pem', 'domains', 'not_after', 'fingerprint'];

    protected $hidden = ['key_pem'];

    protected function casts(): array
    {
        return ['key_pem' => 'encrypted', 'domains' => 'array', 'not_after' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function covers(string $host): bool
    {
        foreach ($this->domains as $domain) {
            if ($domain === $host) {
                return true;
            }
            if (str_starts_with($domain, '*.') && str_contains($host, '.')
                && substr($host, strpos($host, '.') + 1) === substr($domain, 2)) {
                return true;
            }
        }

        return false;
    }

    public function isExpired(): bool
    {
        return $this->not_after->isPast();
    }
}
