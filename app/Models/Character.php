<?php

namespace App\Models;

use App\Casts\WebAddress;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Character extends Model
{
    use HasFactory;

    protected $fillable = [
        'anilist_id',
        'name_full',
        'name_native',
        'image_large',
        'image_medium',
        'description',
        'gender',
        'site_url',
    ];

    protected function casts(): array
    {
        return [
            'site_url' => WebAddress::class,
        ];
    }

    public function anime(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_character')
            ->withPivot('role');
    }

    public function voiceActorEntries(): HasMany
    {
        return $this->hasMany(CharacterVoiceActor::class);
    }

    public function voiceActors(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'character_voice_actor')
            ->withPivot('anime_id', 'language');
    }
}
