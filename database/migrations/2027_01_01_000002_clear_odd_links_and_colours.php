<?php

use App\Support\AniListValue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Card 7156: only http(s) addresses and #rrggbb colours are stored now, so older values that aren't go. */
return new class extends Migration
{
    private const LINKS = [
        'external_ids' => 'url',
        'studios' => 'website_url',
        'people' => 'site_url',
        'characters' => 'site_url',
        'episodes' => 'site_url',
        'anime' => 'trailer_url',
    ];

    public function up(): void
    {
        foreach (self::LINKS as $table => $column) {
            DB::table($table)
                ->whereNotNull($column)
                ->where(fn (Builder $query) => $query
                    ->where($column, 'not like', 'http://%')
                    ->where($column, 'not like', 'https://%'))
                ->update([$column => null]);
        }

        DB::table('anime')->whereNotNull('cover_image_color')->select(['id', 'cover_image_color'])
            ->chunkById(5000, function ($rows) {
                $odd = $rows->filter(fn (object $row) => AniListValue::color($row->cover_image_color) === null);

                if ($odd->isNotEmpty()) {
                    DB::table('anime')->whereIn('id', $odd->pluck('id'))->update(['cover_image_color' => null]);
                }
            });
    }

    public function down(): void
    {
        // The next sync with AniList fills in what belongs there.
    }
};
