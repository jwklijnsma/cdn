<?php

namespace App\Models;

use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    public const KINDS = ['vm' => 'Virtual machines', 'kubernetes' => 'Kubernetes cluster'];

    protected $fillable = ['name', 'kind', 'vendor', 'notes'];

    public function nodes(): HasMany
    {
        return $this->hasMany(EdgeNode::class);
    }
}
