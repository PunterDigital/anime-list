<?php

namespace App\Models;

use App\Services\AnimeRatingService;
use App\Services\FeatureFlagService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserAnimeList extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_WATCHING = 'watching';

    /** Downloaded, not started (card 6603, flag `ready-to-watch`). */
    public const STATUS_READY_TO_WATCH = 'ready_to_watch';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_DROPPED = 'dropped';

    public const STATUS_PLAN_TO_WATCH = 'plan_to_watch';

    public const STATUSES = [
        self::STATUS_WATCHING,
        self::STATUS_READY_TO_WATCH,
        self::STATUS_COMPLETED,
        self::STATUS_ON_HOLD,
        self::STATUS_DROPPED,
        self::STATUS_PLAN_TO_WATCH,
    ];

    /**
     * The statuses a user may set. "Ready to watch" needs its flag, but an
     * entry that already has it can be saved again with the flag off.
     *
     * @return list<string>
     */
    public static function statusesFor(?User $user, ?self $entry = null): array
    {
        if (
            $entry?->status === self::STATUS_READY_TO_WATCH
            || app(FeatureFlagService::class)->active('ready-to-watch', $user)
        ) {
            return self::STATUSES;
        }

        return array_values(array_diff(self::STATUSES, [self::STATUS_READY_TO_WATCH]));
    }

    protected $fillable = [
        'user_id',
        'anime_id',
        'status',
        'score',
        'progress',
        'rewatch_count',
        'started_at',
        'completed_at',
        'notes',
        'tags',
        'is_private',
        'is_rewatching',
    ];

    protected static function booted(): void
    {
        // Card 4476: the AniTrack rating is cached per anime; forget it when
        // a score is added, changed or removed. Every write path (list form,
        // API, MAL import, re-adding a removed entry) goes through Eloquent.
        static::saved(function (UserAnimeList $entry) {
            if ($entry->wasRecentlyCreated || $entry->wasChanged('score')) {
                AnimeRatingService::forget($entry->anime_id);
            }
        });
        static::deleted(fn (UserAnimeList $entry) => AnimeRatingService::forget($entry->anime_id));
        static::restored(fn (UserAnimeList $entry) => AnimeRatingService::forget($entry->anime_id));
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'progress' => 'integer',
            'rewatch_count' => 'integer',
            'started_at' => 'date',
            'completed_at' => 'date',
            'tags' => 'array',
            'is_private' => 'boolean',
            'is_rewatching' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    public function getDisplayScoreAttribute(): ?int
    {
        return $this->score;
    }
}
