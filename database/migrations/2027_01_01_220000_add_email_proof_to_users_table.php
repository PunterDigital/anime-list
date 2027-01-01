<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Card 7150. Empty for every account there is, and that means "nothing to confirm": no row is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set at a sign-up with the flag on, until the link in the email is opened.
            $table->timestamp('email_unverified_since')->nullable();
            // The address someone wants to change to, until its link is opened.
            $table->string('pending_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_unverified_since', 'pending_email']);
        });
    }
};
