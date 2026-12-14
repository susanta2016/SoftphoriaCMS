<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A ledger of SES bounce/complaint feedback, one row per affected recipient
 * (App\Actions\Newsletter\Webhook\SesFeedbackLedger). Two jobs:
 *
 * - Idempotency: SNS delivers "at least once", so the same notification can
 *   arrive more than once. `dedupe_key` (unique) makes a redelivery a no-op.
 * - Soft-bounce policy: a transient bounce never suppresses on its own, but
 *   repeated ones within a window do (config('newsletter.soft_bounces')),
 *   which needs a durable count per address.
 *
 * The address itself is never stored here — only a SHA-256 of the
 * normalized address (`recipient_hash`), enough to count and correlate.
 *
 * Purely additive: no existing table or row is touched. Rollback = drop the
 * table (down()); the webhook then falls back to status-based idempotency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ses_feedback_events', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 64)->unique();
            $table->string('event_type', 20);
            $table->string('bounce_type', 20)->nullable();
            $table->string('sub_type', 100)->nullable();
            $table->char('recipient_hash', 64);
            $table->string('sns_message_id', 100)->nullable();
            $table->string('ses_message_id', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['recipient_hash', 'event_type', 'occurred_at'], 'ses_feedback_recipient_type_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ses_feedback_events');
    }
};
