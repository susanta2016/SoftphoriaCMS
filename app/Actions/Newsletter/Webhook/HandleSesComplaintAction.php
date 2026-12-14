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
 * Handles a parsed SES "Complaint" event delivered via
 * App\Http\Controllers\Newsletter\SesWebhookController, for ANY mail the
 * app sent. Every complaint suppresses immediately and permanently:
 * subscriber row (if any) -> `complained`, plus the global suppression
 * list, which blocks the public signup form and transactional email
 * (TemplatedMailer::send()) for that address until an admin explicitly
 * lifts it. Idempotent via SesFeedbackLedger — a duplicate delivery is
 * skipped before anything changes.
 */
class HandleSesComplaintAction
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
        $complaint = $sesMessage['complaint'] ?? null;

        if (! is_array($complaint)) {
            Log::warning('Newsletter SES webhook: complaint event missing its "complaint" payload', [
                'sns_message_id' => $snsMessageId,
            ]);

            return;
        }

        $eventAt = isset($complaint['timestamp']) ? Carbon::parse($complaint['timestamp']) : now();
        $feedbackType = isset($complaint['complaintFeedbackType']) ? (string) $complaint['complaintFeedbackType'] : null;
        $reason = Str::limit($feedbackType ?? 'complaint', 255, '');
        $feedbackId = isset($complaint['feedbackId']) ? (string) $complaint['feedbackId'] : null;
        $sesMessageId = data_get($sesMessage, 'mail.messageId');

        foreach ((array) ($complaint['complainedRecipients'] ?? []) as $recipient) {
            $email = trim((string) ($recipient['emailAddress'] ?? ''));

            if ($email === '') {
                continue;
            }

            // Per-recipient transaction — see HandleSesBounceAction.
            DB::transaction(function () use ($email, $eventAt, $feedbackId, $snsMessageId, $sesMessageId, $feedbackType, $reason): void {
                if (! $this->ledger->record('complaint', $email, $eventAt, $feedbackId, $snsMessageId, is_string($sesMessageId) ? $sesMessageId : null, null, $feedbackType)) {
                    Log::info('Newsletter SES webhook: duplicate complaint event skipped', [
                        'sns_message_id' => $snsMessageId,
                        'feedback_id' => $feedbackId,
                    ]);

                    return;
                }

                $this->markSubscriber($email, $eventAt, $reason);

                // Global suppression list — see HandleSesBounceAction.
                $this->suppressions->suppress($email, SuppressionReason::Complaint, $reason);
            });
        }
    }

    private function markSubscriber(string $rawEmail, Carbon $eventAt, string $reason): void
    {
        $email = NewsletterSubscriber::normalizeEmail($rawEmail);

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first();

        if ($subscriber === null) {
            Log::info('Newsletter SES webhook: complaint for a non-subscriber recipient — global suppression only');

            return;
        }

        if ($subscriber->status === 'complained') {
            return;
        }

        $subscriber->status = 'complained';
        $subscriber->ses_event_at = $eventAt;
        $subscriber->ses_event_type = 'complaint';
        $subscriber->ses_event_reason = $reason;
        $subscriber->save();

        Log::info('Newsletter subscriber suppressed after a complaint', [
            'subscriber_id' => $subscriber->getKey(),
            'reason' => $reason,
        ]);
    }
}
