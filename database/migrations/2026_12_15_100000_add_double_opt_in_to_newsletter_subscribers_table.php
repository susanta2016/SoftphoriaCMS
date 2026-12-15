<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Newsletter double opt-in (2026-12-15): a public signup is saved as
 * `pending` with a hashed, expiring confirmation token, and only becomes
 * `subscribed` when the visitor presses "Confirm Subscription". Additive —
 * existing rows are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            // Only the SHA-256 hash is stored; unique so the confirmation
            // lookup is a plain equality query.
            $table->string('confirmation_token_hash', 64)->nullable()->unique()->after('status');
            $table->timestamp('confirmation_expires_at')->nullable()->after('confirmation_token_hash');
            $table->timestamp('confirmed_at')->nullable()->after('unsubscribed_at');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->dropUnique(['confirmation_token_hash']);
            $table->dropColumn(['confirmation_token_hash', 'confirmation_expires_at', 'confirmed_at']);
        });
    }
};
