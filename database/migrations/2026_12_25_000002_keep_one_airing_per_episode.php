<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Card 6683: AniList gave some airings a new id, and the rows with the old ids stayed. Keep the
 * one the sync touched last, then let the database refuse a second one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('airing_schedules')
            ->select('anime_id', 'episode')
            ->groupBy('anime_id', 'episode')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->each(function (object $twice): void {
                $ids = DB::table('airing_schedules')
                    ->where('anime_id', $twice->anime_id)
                    ->where('episode', $twice->episode)
                    ->orderByDesc('updated_at')
                    ->orderByDesc('anilist_airing_id')
                    ->pluck('id');

                DB::table('airing_schedules')->whereIn('id', $ids->slice(1)->values())->delete();
            });

        Schema::table('airing_schedules', function (Blueprint $table) {
            $table->unique(['anime_id', 'episode']);
            $table->dropIndex(['anime_id', 'episode']);
        });
    }

    public function down(): void
    {
        Schema::table('airing_schedules', function (Blueprint $table) {
            $table->index(['anime_id', 'episode']);
            $table->dropUnique(['anime_id', 'episode']);
        });
    }
};
