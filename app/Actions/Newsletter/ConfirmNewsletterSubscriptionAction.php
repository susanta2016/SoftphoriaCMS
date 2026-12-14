<?php

namespace App\Actions\Newsletter;

use App\Enums\EmailRecipientType;
use App\Enums\NewsletterConfirmationTokenState;
use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Support\SuppressionList;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Logging\SafeExceptionContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only writer of the `pending` -> `subscribed` transition, in two steps
 * so an email security scanner that "visits" every link can never subscribe
 * anyone:
 *
 * - inspect(): used by GET /newsletter/confirm/{token}. Strictly read-only —
 *   no status change, token kept, no timestamps, no email. The page it
 *   feeds shows an explicit "Confirm subscription" button.
 * - confirm(): used by the POST that button submits (CSRF-protected).
 *   Re-validates the token and performs the transition with a single
 *   conditional UPDATE (… WHERE id = ? AND status = 'pending' AND
 *   confirmation_token_hash = ?) inside a transaction holding a row lock,
 *   so two concurrent POSTs with the same token can never both succeed:
 *   exactly one sees an affected row, the other gets null and sends
 *   nothing.
 *
 * On success: confirmed_at = now, the token hash/expiry are cleared (that
 * is what makes it single-use), and the ORIGINAL consented_at (set at
 * signup) is kept untouched. A legacy pending row whose consented_at is
 * null (signed up before 2026-12-15, when signup didn't record it) stays
 * null — no consent time is invented; confirmed_at is its consent record.
 *
 * The `newsletter_subscribed` notification is only ever sent from here,
 * once, after the winning transition.
 */
class ConfirmNewsletterSubscriptionAction
{
    public function __construct(
        private readonly TemplatedMailer $mailer,
        private readonly SuppressionList $suppressions,
    ) {}

    /**
     * Read-only token check for the GET page. Never writes anything.
     */
    public function inspect(string $rawToken): NewsletterConfirmationTokenState
    {
        $subscriber = $this->pendingFor($rawToken);

        if ($subscriber === null) {
            return NewsletterConfirmationTokenState::Invalid;
        }

        return $this->isExpired($subscriber)
            ? NewsletterConfirmationTokenState::Expired
            : NewsletterConfirmationTokenState::Valid;
    }

    /**
     * @return NewsletterSubscriber|null the now-subscribed row, or null if
     *                                   the token is invalid, already
     *                                   consumed, expired, suppressed, or
     *                                   another request confirmed it first
     */
    public function confirm(string $rawToken): ?NewsletterSubscriber
    {
        $hashed = hash('sha256', $rawToken);

        $subscriber = DB::transaction(function () use ($hashed): ?NewsletterSubscriber {
            $subscriber = NewsletterSubscriber::query()
                ->where('confirmation_token_hash', $hashed)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if ($subscriber === null) {
                return null;
            }

            $guard = NewsletterSubscriber::query()
                ->whereKey($subscriber->getKey())
                ->where('status', 'pending')
                ->where('confirmation_token_hash', $hashed);

            if ($this->isExpired($subscriber)) {
                // An expired link is consumed so it can't be retried; the
                // visitor signs up again for a fresh one.
                $guard->update(['confirmation_token_hash' => null, 'confirmation_expires_at' => null]);

                return null;
            }

            // Suppressed after signup (e.g. the confirmation email itself
            // bounced or was reported): never activate.
            if ($this->suppressions->blocksResubscribe($subscriber->email)) {
                return null;
            }

            $now = now();
            $affected = $guard->update([
                'status' => 'subscribed',
                'confirmed_at' => $now,
                'unsubscribed_at' => null,
                'confirmation_token_hash' => null,
                'confirmation_expires_at' => null,
                'updated_at' => $now,
            ]);

            return $affected === 1 ? $subscriber->refresh() : null;
        });

        if ($subscriber === null) {
            return null;
        }

        // Confirming is fresh consent: lift a previous unsubscribe on the
        // global suppression list (never a bounce/complaint — checked above).
        $this->suppressions->liftUnsubscribe($subscriber->email);

        try {
            $this->mailer->send('newsletter_subscribed', EmailRecipientType::User, $subscriber->email, [
                'subscriber_email' => $subscriber->email,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Newsletter subscribed notification failed to send', [
                'subscriber_id' => $subscriber->getKey(),
                ...SafeExceptionContext::from($exception),
            ]);
        }

        return $subscriber;
    }

    private function pendingFor(string $rawToken): ?NewsletterSubscriber
    {
        if ($rawToken === '') {
            return null;
        }

        return NewsletterSubscriber::query()
            ->where('confirmation_token_hash', hash('sha256', $rawToken))
            ->where('status', 'pending')
            ->first();
    }

    private function isExpired(NewsletterSubscriber $subscriber): bool
    {
        return $subscriber->confirmation_expires_at !== null && $subscriber->confirmation_expires_at->isPast();
    }
}
