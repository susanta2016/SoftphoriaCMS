<?php

namespace App\Actions\Newsletter\Webhook;

use App\Models\NewsletterSubscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The ses_feedback_events table: one row per (SES feedback event,
 * recipient). Makes webhook processing idempotent — SNS delivers at least
 * once, and SES can publish the same event through both an identity
 * notification and a configuration-set destination (different SNS message,
 * same SES feedbackId) — and gives the soft-bounce policy a durable count.
 * Stores a SHA-256 of the normalized address, never the address.
 */
class SesFeedbackLedger
{
    private const TABLE = 'ses_feedback_events';

    /**
     * @return bool true if this is the first time this event was seen for
     *              this recipient (process it), false for a duplicate
     */
    public function record(
        string $eventType,
        string $email,
        Carbon $occurredAt,
        ?string $feedbackId,
        ?string $snsMessageId,
        ?string $sesMessageId,
        ?string $bounceType = null,
        ?string $subType = null,
    ): bool {
        $recipientHash = self::hashEmail($email);

        // feedbackId identifies the SES event itself; the SNS MessageId only
        // one delivery of it. Fall back in that order.
        $eventIdentity = filled($feedbackId)
            ? 'feedback:'.$feedbackId
            : (filled($snsMessageId) ? 'sns:'.$snsMessageId : 'ses:'.$sesMessageId.'|'.$occurredAt->toIso8601String());

        return DB::table(self::TABLE)->insertOrIgnore([
            'dedupe_key' => hash('sha256', implode('|', [$eventType, $eventIdentity, $recipientHash])),
            'event_type' => $eventType,
            'bounce_type' => $bounceType !== null ? mb_substr($bounceType, 0, 20) : null,
            'sub_type' => $subType !== null ? mb_substr($subType, 0, 100) : null,
            'recipient_hash' => $recipientHash,
            'sns_message_id' => $snsMessageId !== null ? mb_substr($snsMessageId, 0, 100) : null,
            'ses_message_id' => $sesMessageId !== null ? mb_substr($sesMessageId, 0, 255) : null,
            'occurred_at' => $occurredAt,
            'created_at' => now(),
        ]) === 1;
    }

    public function transientBouncesSince(string $email, Carbon $since): int
    {
        return DB::table(self::TABLE)
            ->where('recipient_hash', self::hashEmail($email))
            ->where('event_type', 'bounce')
            ->where('bounce_type', '!=', 'Permanent')
            ->where('occurred_at', '>=', $since)
            ->count();
    }

    public static function hashEmail(string $email): string
    {
        return hash('sha256', NewsletterSubscriber::normalizeEmail($email));
    }
}
