<?php

namespace App\Actions\Newsletter\Webhook;

use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Enums\SuppressionReason;
use App\Modules\Newsletter\Support\SuppressionList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Handles a parsed SES "Bounce" event delivered via
 * App\Http\Controllers\Newsletter\SesWebhookController, for ANY mail the
 * app sent (transactional or newsletter):
 *
 * - Permanent (hard) bounce: the address is suppressed immediately and
 *   permanently — subscriber row (if any) -> `bounced`, plus the global
 *   suppression list, which also stops transactional email
 *   (TemplatedMailer::send()).
 * - Transient/Undetermined (soft) bounce: SES has already retried
 *   delivery before reporting it, so one never suppresses; but
 *   config('newsletter.soft_bounces.threshold') of them within
 *   `window_days` suppress the address (reason soft_bounce), so a dead
 *   mailbox isn't mailed forever.
 *
 * Idempotent: every (event, recipient) pair goes through SesFeedbackLedger
 * first, and a duplicate delivery is skipped before anything changes.
 */
class HandleSesBounceAction
{
    public function __construct(
        private readonly SuppressionList $suppressions,
        private readonly SesFeedbackLedger $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $sesMessage  the decoded SES notification body
     */
    public function handle(array $sesMessage, ?string $snsMessageId = null): void
    {
        $bounce = $sesMessage['bounce'] ?? null;

        if (! is_array($bounce)) {
            Log::warning('Newsletter SES webhook: bounce event missing its "bounce" payload', [
                'sns_message_id' => $snsMessageId,
            ]);

            return;
        }

        $bounceType = (string) ($bounce['bounceType'] ?? 'Undetermined');
        $subType = isset($bounce['bounceSubType']) ? (string) $bounce['bounceSubType'] : null;
        $eventAt = isset($bounce['timestamp']) ? Carbon::parse($bounce['timestamp']) : now();
        $reason = Str::limit((string) ($subType ?? $bounceType), 255, '');
        $feedbackId = isset($bounce['feedbackId']) ? (string) $bounce['feedbackId'] : null;
        $sesMessageId = data_get($sesMessage, 'mail.messageId');

        foreach ((array) ($bounce['bouncedRecipients'] ?? []) as $recipient) {
            $email = trim((string) ($recipient['emailAddress'] ?? ''));

            if ($email === '') {
                continue;
            }

            // One transaction per recipient: if suppressing fails, the ledger
            // row rolls back too, so SNS's retry processes it again instead
            // of skipping it as a duplicate.
            DB::transaction(function () use ($email, $eventAt, $feedbackId, $snsMessageId, $sesMessageId, $bounceType, $subType, $reason): void {
                $isNew = $this->ledger->record('bounce', $email, $eventAt, $feedbackId, $snsMessageId, is_string($sesMessageId) ? $sesMessageId : null, $bounceType, $subType);

                if (! $isNew) {
                    Log::info('Newsletter SES webhook: duplicate bounce event skipped', [
                        'sns_message_id' => $snsMessageId,
                        'feedback_id' => $feedbackId,
                    ]);

                    return;
                }

                if ($bounceType === 'Permanent') {
                    $this->markSubscriber($email, $eventAt, 'bounce', $reason);

                    // Global suppression list — kept even for an address with
                    // no subscriber row (e.g. a registration email), so it
                    // can't be re-added and mailed later.
                    $this->suppressions->suppress($email, SuppressionReason::HardBounce, $reason);

                    return;
                }

                $this->handleSoftBounce($email, $eventAt, $bounceType, $reason);
            });
        }
    }

    private function handleSoftBounce(string $email, Carbon $eventAt, string $bounceType, string $reason): void
    {
        $threshold = max(1, (int) config('newsletter.soft_bounces.threshold', 3));
        $windowDays = max(1, (int) config('newsletter.soft_bounces.window_days', 30));
        $count = $this->ledger->transientBouncesSince($email, now()->subDays($windowDays));

        if ($count < $threshold) {
            Log::info('Newsletter SES webhook: soft bounce recorded', [
                'bounce_type' => $bounceType,
                'reason' => $reason,
                'count_in_window' => $count,
            ]);

            return;
        }

        // Already blocked for a stronger reason (hard bounce, complaint…):
        // leave that reason in place.
        if ($this->suppressions->blocksResubscribe($email)) {
            return;
        }

        $detail = "{$count} transient bounces in {$windowDays} days (last: {$reason})";

        $this->markSubscriber($email, $eventAt, 'soft_bounce', $detail);
        $this->suppressions->suppress($email, SuppressionReason::SoftBounce, $detail);

        Log::warning('Newsletter SES webhook: address suppressed after repeated soft bounces', [
            'count_in_window' => $count,
            'window_days' => $windowDays,
        ]);
    }

    private function markSubscriber(string $rawEmail, Carbon $eventAt, string $eventType, string $reason): void
    {
        $email = NewsletterSubscriber::normalizeEmail($rawEmail);

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first();

        if ($subscriber === null) {
            Log::info('Newsletter SES webhook: bounce for a non-subscriber recipient — global suppression only');

            return;
        }

        if ($subscriber->status === 'bounced') {
            return;
        }

        $subscriber->status = 'bounced';
        $subscriber->ses_event_at = $eventAt;
        $subscriber->ses_event_type = $eventType;
        $subscriber->ses_event_reason = Str::limit($reason, 255, '');
        $subscriber->save();

        Log::info('Newsletter subscriber suppressed after a bounce', [
            'subscriber_id' => $subscriber->getKey(),
            'event_type' => $eventType,
            'reason' => $reason,
        ]);
    }
}
