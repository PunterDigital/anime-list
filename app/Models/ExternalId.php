<?php

namespace App\Models;

use App\Casts\WebAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalId extends Model
{
    protected $fillable = [
        'anime_id',
        'platform',
        'external_id',
        'url',
    ];

    protected function casts(): array
    {
        return [
            'url' => WebAddress::class,
        ];
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }
}
