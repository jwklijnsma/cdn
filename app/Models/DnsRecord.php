<?php

namespace App\Models;

use Database\Factories\DnsRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsRecord extends Model
{
    /** @use HasFactory<DnsRecordFactory> */
    use HasFactory;

    protected $fillable = ['name', 'type', 'content', 'ttl', 'priority', 'proxied', 'comment'];

    protected function casts(): array
    {
        return ['proxied' => 'boolean', 'ttl' => 'integer', 'priority' => 'integer'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Full host name without trailing dot. */
    public function host(): string
    {
        return $this->name === '@' ? $this->site->domain : $this->name.'.'.$this->site->domain;
    }
}
