<?php

namespace App\Models;

use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory;

    public const STEERING = [
        'geo' => 'Geo: the healthy node closest to the visitor',
        'weighted' => 'Weighted: spread over healthy nodes by weight',
        'failover' => 'Failover: lowest priority number first, the next group when it is down',
        'all' => 'Round robin: every healthy node',
    ];

    protected $fillable = [
        'domain', 'status', 'steering', 'proxied_ttl', 'origin_scheme', 'origin_port', 'origin_host',
        'origin_tls_verify', 'force_https', 'cache_enabled', 'cache_ttl',
    ];

    protected function casts(): array
    {
        return [
            'origin_tls_verify' => 'boolean', 'force_https' => 'boolean', 'cache_enabled' => 'boolean',
            'dns_synced_at' => 'datetime', 'cache_epoch' => 'integer', 'cache_ttl' => 'integer',
            'proxied_ttl' => 'integer', 'origin_port' => 'integer',
        ];
    }

    public function records(): HasMany
    {
        return $this->hasMany(DnsRecord::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function purges(): HasMany
    {
        return $this->hasMany(PurgeRequest::class);
    }

    /** @return list<string> host names the edge nodes serve for this site */
    public function proxiedHosts(): array
    {
        return $this->records->where('proxied', true)
            ->map(fn (DnsRecord $r) => $r->host())->unique()->sort()->values()->all();
    }
}
