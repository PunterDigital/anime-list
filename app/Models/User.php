<?php

namespace App\Models;

use App\Services\AnimeRatingService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements PasskeyUser
{
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'avatar_url',
        'bio',
        'timezone',
        'mal_id',
        'mal_username',
        'list_is_public',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mal_access_token',
        'mal_refresh_token',
        'email_unverified_since',
        'pending_email',
    ];

    protected static function booted(): void
    {
        // Card 4476: a deleted account's scores leave the AniTrack rating
        // (and come back if the account is restored).
        $forgetRatings = function (User $user): void {
            $user->animeList()
                ->where('score', '>', 0)
                ->pluck('anime_id')
                ->each(fn (int $animeId) => AnimeRatingService::forget($animeId));
        };

        // Card 6664: picking a time zone, in Settings or anywhere else, answers the question on /schedule.
        static::updating(function (User $user): void {
            if ($user->isDirty('timezone')) {
                $user->timezone_chosen_at = now();
            }
        });

        static::deleted($forgetRatings);
        static::restored($forgetRatings);
    }

    protected function casts(): array
    {
        return [
            // Never filled in before card 7150, so it says nothing about older accounts: ask EmailProof.
            'email_verified_at' => 'datetime',
            'email_unverified_since' => 'datetime',
            'password' => 'hashed',
            // Not used yet, and never to be stored readable (card 7163).
            'mal_access_token' => 'encrypted',
            'mal_refresh_token' => 'encrypted',
            'mal_token_expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'closed_by_admin' => 'boolean',
            'timezone_chosen_at' => 'datetime',
            'is_admin' => 'boolean',
            'list_is_public' => 'boolean',
        ];
    }

    /**
     * One way of writing an address, whoever stores it (card 6687).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : Str::lower(trim($value)));
    }

    public function animeList(): HasMany
    {
        return $this->hasMany(UserAnimeList::class);
    }

    public function recommendationVotes(): HasMany
    {
        return $this->hasMany(RecommendationVote::class);
    }

    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }
}
