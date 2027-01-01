<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            // The stale refresh asked AniList for this title, whatever came back, so one that can't
            // be refreshed waits for the next night and doesn't hold up the others (card 7127).
            $table->timestamp('refresh_tried_at')->nullable()->after('refresh_exclusion_reason');
            // Nights in a row that AniList answered without it. Only after a few is it gone.
            $table->unsignedTinyInteger('refresh_missing_count')->default(0)->after('refresh_tried_at');
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn(['refresh_tried_at', 'refresh_missing_count']);
        });
    }
};
