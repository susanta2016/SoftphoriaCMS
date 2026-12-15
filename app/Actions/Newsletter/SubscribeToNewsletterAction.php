<?php

namespace App\Actions\Newsletter;

use App\Enums\EmailRecipientType;
use App\Enums\NewsletterSubscriptionOutcome;
use App\Models\NewsletterSubscriber;
use App\Shared\Services\Notifications\TemplatedMailer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * The public newsletter signup's only entry point (docs/ARCHITECTURE.md
 * §16.5/§16.7 — every module sends email through TemplatedMailer, never a
 * bespoke Mailable).
 *
 * Double opt-in (2026-12-15, after bots used the footer form to subscribe
 * third parties' addresses): a new or re-subscribing signup is saved as
 * `pending` and a "newsletter_confirmation" email carrying a single-use
 * link is sent; the row only becomes `subscribed` once the visitor
 * explicitly presses "Confirm Subscription" on the page that link opens
 * (ConfirmNewsletterSubscriptionAction::confirm(), POST only).
 *
 * `consented_at` is when the visitor submitted this form; `confirmed_at`
 * stays null until the explicit confirmation. Confirmation emails per
 * address are capped (config newsletter.confirmation.resend_*), whoever
 * submits.
 */
class SubscribeToNewsletterAction
{
    public function __construct(private readonly TemplatedMailer $mailer) {}

    public function handle(string $email, ?string $name = null): NewsletterSubscriptionOutcome
    {
        $email = NewsletterSubscriber::normalizeEmail($email);

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first();

        if ($subscriber !== null && $subscriber->status === 'subscribed') {
            // Already subscribed — keep that state, send nothing.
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
        // previously unsubscribed address signing up again — all go through
        // the same pending + confirmation-email path, so an unsubscribe can
        // never be silently undone by someone else submitting the address.
        $subscriber ??= new NewsletterSubscriber(['email' => $email]);
        $subscriber->name = $name ?: $subscriber->name;
        $subscriber->status = 'pending';
        $subscriber->consented_at = now();
        $subscriber->confirmed_at = null;

        $rawToken = Str::random(64);
        $subscriber->confirmation_token_hash = hash('sha256', $rawToken);
        $subscriber->confirmation_expires_at = now()->addHours(max(1, (int) config('newsletter.confirmation.token_ttl_hours', 48)));
        $subscriber->save();

        // A broken mail config must never turn a signup into a 500 for the
        // visitor — the subscriber is already saved above.
        try {
            $this->mailer->send('newsletter_confirmation', EmailRecipientType::User, $email, [
                'confirmation_url' => route('newsletter.confirm', ['token' => $rawToken]),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Newsletter confirmation email failed to send', [
                'subscriber_id' => $subscriber->getKey(),
                'exception' => $exception::class,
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
