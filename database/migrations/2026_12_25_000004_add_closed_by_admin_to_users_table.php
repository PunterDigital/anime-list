<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Card 6933: an account that an admin deletes now gets `closed_at` too, so it is erased after
     * 14 days, and this mark, so its owner can't bring it back. Accounts that were deleted before
     * this have no `closed_at` and stay as they are.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('closed_by_admin')->default(false)->after('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('closed_by_admin');
        });
    }
};
