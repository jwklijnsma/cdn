<?php

namespace App\Models;

use Database\Factories\EdgeNodeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EdgeNode extends Model
{
    /** @use HasFactory<EdgeNodeFactory> */
    use HasFactory;

    public const STATES = ['active' => 'Active', 'draining' => 'Draining', 'disabled' => 'Disabled'];

    protected $fillable = ['provider_id', 'name', 'location', 'ipv4', 'ipv6', 'weight', 'priority', 'state'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'nginx_ok' => 'boolean', 'weight' => 'integer', 'priority' => 'integer'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** Nodes that DNS sends visitors to. Draining nodes keep serving but get no new visitors. */
    public function scopeTakingTraffic(Builder $query): void
    {
        $query->where('state', 'active')->where(fn ($q) => $q->whereNotNull('ipv4')->orWhereNotNull('ipv6'));
    }

    /** A new token; only its SHA-256 is stored. Returns the token to show once. */
    public function issueToken(): string
    {
        $token = 'cdn_'.bin2hex(random_bytes(32));
        $this->token_hash = hash('sha256', $token);

        return $token;
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subSeconds((int) config('cdn.edge.offline_after')));
    }

    /** online | degraded | offline | never | disabled */
    public function health(): string
    {
        return match (true) {
            $this->state === 'disabled' => 'disabled',
            $this->last_seen_at === null => 'never',
            ! $this->isOnline() => 'offline',
            $this->nginx_ok === false => 'degraded',
            default => 'online',
        };
    }
}
