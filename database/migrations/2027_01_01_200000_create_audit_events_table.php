<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            // The account it is about: these rows go when that account is erased.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // The admin who did it. Only the number, so the trail survives that account.
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('event', 80)->index();
            $table->string('subject')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
