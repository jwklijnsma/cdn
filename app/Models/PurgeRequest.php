<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurgeRequest extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'kind', 'urls', 'keys'];

    protected function casts(): array
    {
        return ['urls' => 'array', 'keys' => 'array', 'created_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
