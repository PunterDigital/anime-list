<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Card 6691: 'day', 'month' or 'year', what AniList knows of each date (App\Support\AirDates). Null until
 * a sync or anime:fill-date-precision has asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->string('aired_from_precision', 5)->nullable()->after('aired_to');
            $table->string('aired_to_precision', 5)->nullable()->after('aired_from_precision');
        });
    }

    public function down(): void
    {
        Schema::table('anime', function (Blueprint $table) {
            $table->dropColumn(['aired_from_precision', 'aired_to_precision']);
        });
    }
};
