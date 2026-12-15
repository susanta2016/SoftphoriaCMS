<?php

namespace App\Actions\Newsletter;

use App\Enums\EmailRecipientType;
use App\Enums\NewsletterConfirmationTokenState;
use App\Models\NewsletterSubscriber;
use App\Shared\Services\Notifications\TemplatedMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only writer of the `pending` -> `subscribed` transition for public
 * signups, in two steps so an email security scanner that "visits" every
 * link can never subscribe anyone:
 *
 * - inspect(): used by GET /newsletter/confirm/{token}. Strictly read-only.
 *   The page it feeds shows an explicit "Confirm Subscription" button.
 * - confirm(): used by the CSRF-protected POST that button submits. A
 *   single conditional UPDATE (… WHERE id = ? AND status = 'pending' AND
 *   confirmation_token_hash = ?) inside a transaction holding a row lock,
 *   so two concurrent POSTs with the same token can't both succeed.
 *
 * On success: confirmed_at = now, the token hash/expiry are cleared (that
 * is what makes it single-use), consented_at (set at signup) is kept, and
 * the `newsletter_subscribed` welcome email is sent — once, from here only.
 */
class ConfirmNewsletterSubscriptionAction
{
    public function __construct(private readonly TemplatedMailer $mailer) {}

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
     *                                   the token is invalid, already used,
     *                                   expired, or another request won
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
                // Consumed so it can't be retried; sign up again for a new one.
                $guard->update(['confirmation_token_hash' => null, 'confirmation_expires_at' => null]);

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

        try {
            $this->mailer->send('newsletter_subscribed', EmailRecipientType::User, $subscriber->email, [
                'subscriber_email' => $subscriber->email,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Newsletter subscribed notification failed to send', [
                'subscriber_id' => $subscriber->getKey(),
                'exception' => $exception::class,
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
