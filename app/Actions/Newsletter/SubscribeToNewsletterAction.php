<?php

namespace App\Actions\Newsletter;

use App\Enums\EmailRecipientType;
use App\Enums\NewsletterSubscriptionOutcome;
use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Support\SuppressionList;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Logging\SafeExceptionContext;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * The public newsletter signup's only entry point (docs/ARCHITECTURE.md
 * §16.5/§16.7 — every module sends email through TemplatedMailer, never a
 * bespoke Mailable). Double opt-in: a new or re-subscribing signup is saved
 * as `pending` and a "newsletter_confirmation" email carrying a single-use
 * link is sent; the row only becomes `subscribed` once the visitor
 * explicitly presses "Confirm subscription" on the page that link opens
 * (ConfirmNewsletterSubscriptionAction::confirm(), POST only).
 *
 * Timestamps: `consented_at` is when the visitor submitted this form (the
 * consent act); `confirmed_at` stays null until the explicit confirmation.
 *
 * An address already bounced/complained (subscriber status or global
 * suppression list) cannot resubscribe through this form — that is only
 * ever lifted by an explicit admin action. Confirmation emails per address
 * are capped (config newsletter.confirmation.resend_*), whoever submits.
 */
class SubscribeToNewsletterAction
{
    public function __construct(
        private readonly TemplatedMailer $mailer,
        private readonly SuppressionList $suppressions,
    ) {}

    public function handle(string $email, ?string $name = null): NewsletterSubscriptionOutcome
    {
        $email = NewsletterSubscriber::normalizeEmail($email);

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first();

        if ($subscriber !== null && in_array($subscriber->status, NewsletterSubscriber::SUPPRESSED_STATUSES, true)) {
            return NewsletterSubscriptionOutcome::Suppressed;
        }

        // The global suppression list also covers addresses with no
        // subscriber row, e.g. one deleted after a hard bounce, or one that
        // complained about a registration email. A plain unsubscribe there
        // doesn't block: double opt-in is fresh consent and lifts it on
        // confirmation.
        if ($this->suppressions->blocksResubscribe($email)) {
            return NewsletterSubscriptionOutcome::Suppressed;
        }

        if ($subscriber !== null && $subscriber->status === 'subscribed') {
            // Already subscribed — preserve that state, don't re-issue a
            // confirmation email for something already confirmed.
            if (filled($name)) {
                $subscriber->name = $name;
                $subscriber->save();
            }

            return NewsletterSubscriptionOutcome::AlreadySubscribed;
        }

        // Per-address cap, checked before anything changes: a throttled
        // request keeps the previously emailed (still valid) link instead of
        // rotating the token and sending another email.
        if (! $this->mayEmailConfirmation($email)) {
            Log::info('Newsletter signup: confirmation email throttled for this address', [
                'subscriber_id' => $subscriber?->getKey(),
            ]);

            return NewsletterSubscriptionOutcome::ConfirmationThrottled;
        }

        // New subscriber, a still-pending one re-requesting their link, or a
        // previously unsubscribed address signing up again — all three go
        // through the same pending + confirmation-email path so an
        // unsubscribe can never be silently undone by a resubmission.
        $subscriber ??= new NewsletterSubscriber(['email' => $email, 'source' => 'footer']);
        $subscriber->name = $name ?: $subscriber->name;
        $subscriber->status = 'pending';
        $subscriber->consented_at = now();
        $subscriber->confirmed_at = null;

        $rawToken = Str::random(64);
        $subscriber->confirmation_token_hash = hash('sha256', $rawToken);
        $subscriber->confirmation_expires_at = now()->addHours(max(1, (int) config('newsletter.confirmation.token_ttl_hours', 48)));
        $subscriber->save();

        // A broken mail config must never turn a successful signup into a
        // 500 for the visitor — the subscriber is already saved above.
        try {
            $this->mailer->send('newsletter_confirmation', EmailRecipientType::User, $email, [
                'confirmation_url' => route('newsletter.confirm', ['token' => $rawToken]),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Newsletter confirmation email failed to send', [
                'subscriber_id' => $subscriber->getKey(),
                ...SafeExceptionContext::from($exception),
            ]);
        }

        return NewsletterSubscriptionOutcome::ConfirmationSent;
    }

    /**
     * Records the attempt when allowed. Keyed by a hash of the address, so
     * the cache never holds the address itself.
     */
    private function mayEmailConfirmation(string $email): bool
    {
        $key = hash('sha256', $email);
        $cooldown = "newsletter-confirmation-cooldown:{$key}";
        $daily = "newsletter-confirmation-daily:{$key}";

        if (RateLimiter::tooManyAttempts($cooldown, 1)
            || RateLimiter::tooManyAttempts($daily, max(1, (int) config('newsletter.confirmation.resend_max_per_day', 3)))) {
            return false;
        }

        RateLimiter::hit($cooldown, max(1, (int) config('newsletter.confirmation.resend_cooldown_minutes', 15)) * 60);
        RateLimiter::hit($daily, 86400);

        return true;
    }
}
