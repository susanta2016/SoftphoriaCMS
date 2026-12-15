<?php

namespace Tests\Feature\Newsletter;

use App\Http\Controllers\NewsletterController;
use App\Models\NewsletterSubscriber;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Spam\FormTimeTrap;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Public newsletter signup: anti-bot defenses (honeypot, time trap, per-IP
 * and per-address limits, one generic message) and the two-step double
 * opt-in (GET shows a button, only the POST subscribes).
 */
class NewsletterDoubleOptInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(EmailTemplateSeeder::class);
        Mail::fake();
        RateLimiter::clear('newsletter-1m:127.0.0.1');
    }

    /**
     * A time-trap token that's already old enough to pass.
     */
    private function startedToken(): string
    {
        $this->travel(-10)->seconds();
        $token = app(FormTimeTrap::class)->issue();
        $this->travelBack();

        return $token;
    }

    private function signUp(string $email, array $extra = []): TestResponse
    {
        return $this->from('/')->post('/newsletter/subscribe', [
            'email' => $email,
            FormTimeTrap::FIELD => $this->startedToken(),
            ...$extra,
        ]);
    }

    /**
     * Pull the raw token out of the confirmation email that was sent.
     */
    private function sentConfirmationToken(): string
    {
        $token = null;

        Mail::assertSent(TemplatedNotificationMail::class, function (TemplatedNotificationMail $mail) use (&$token): bool {
            if (preg_match('#/newsletter/confirm/([A-Za-z0-9]{64})#', $mail->render(), $m)) {
                $token = $m[1];

                return true;
            }

            return false;
        });

        $this->assertNotNull($token);

        return $token;
    }

    public function test_signup_saves_pending_and_emails_a_confirmation_link(): void
    {
        $this->signUp(' Reader@Example.com ')
            ->assertRedirectContains('#newsletter-subscribe')
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame('reader@example.com', $subscriber->email);
        $this->assertSame('pending', $subscriber->status);
        $this->assertNotNull($subscriber->consented_at);
        $this->assertNull($subscriber->confirmed_at);
        $this->assertNotNull($subscriber->confirmation_token_hash);

        $token = $this->sentConfirmationToken();
        $this->assertSame(hash('sha256', $token), $subscriber->confirmation_token_hash);
    }

    public function test_get_confirmation_link_changes_nothing(): void
    {
        $this->signUp('reader@example.com');
        $token = $this->sentConfirmationToken();

        $this->get("/newsletter/confirm/{$token}")
            ->assertOk()
            ->assertSee('Confirm Subscription')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_post_confirms_once_and_sends_the_welcome_email(): void
    {
        $this->signUp('reader@example.com');
        $token = $this->sentConfirmationToken();

        $this->post('/newsletter/confirm', ['token' => $token])
            ->assertOk()
            ->assertSee('Subscription Confirmed');

        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame('subscribed', $subscriber->status);
        $this->assertNotNull($subscriber->confirmed_at);
        $this->assertNull($subscriber->confirmation_token_hash);

        // Single use.
        $this->post('/newsletter/confirm', ['token' => $token])
            ->assertOk()
            ->assertSee("We Couldn't Confirm This Subscription", false);

        $this->get("/newsletter/confirm/{$token}")->assertSee('Link Invalid or Already Used');
    }

    public function test_expired_link_does_not_subscribe(): void
    {
        $this->signUp('reader@example.com');
        $token = $this->sentConfirmationToken();

        $this->travel(49)->hours();

        $this->get("/newsletter/confirm/{$token}")->assertSee('Link Expired');
        $this->post('/newsletter/confirm', ['token' => $token]);

        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_time_trap_and_honeypot_discard_silently(): void
    {
        // No token (direct scripted POST).
        $this->from('/')->post('/newsletter/subscribe', ['email' => 'nobot@example.com'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        // Token issued just now — submitted faster than a human could.
        $this->from('/')->post('/newsletter/subscribe', [
            'email' => 'fast@example.com',
            FormTimeTrap::FIELD => app(FormTimeTrap::class)->issue(),
        ])->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->signUp('honey@example.com', ['hp_website' => 'http://spam.example'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->assertSame(0, NewsletterSubscriber::query()->count());
        Mail::assertNothingSent();
    }

    public function test_one_address_gets_at_most_one_confirmation_email_per_cooldown(): void
    {
        $this->signUp('victim@example.com');
        $this->signUp('victim@example.com');
        $this->signUp('VICTIM@example.com');

        Mail::assertSentCount(1);
        $this->assertSame(1, NewsletterSubscriber::query()->count());
    }

    public function test_already_subscribed_address_is_not_emailed_or_reset(): void
    {
        NewsletterSubscriber::query()->create(['email' => 'fan@example.com', 'status' => 'subscribed', 'consented_at' => now()]);

        $this->signUp('fan@example.com')
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        Mail::assertNothingSent();
        $this->assertSame('subscribed', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_unsubscribed_address_must_reconfirm(): void
    {
        NewsletterSubscriber::query()->create(['email' => 'left@example.com', 'status' => 'unsubscribed', 'unsubscribed_at' => now()]);

        $this->signUp('left@example.com');

        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
        $this->sentConfirmationToken();
    }

    public function test_per_ip_limit_returns_the_generic_message(): void
    {
        config(['newsletter.signup_limits.per_minute' => 2]);

        $this->signUp('a@example.com');
        $this->signUp('b@example.com');
        $this->signUp('c@example.com')
            ->assertRedirect()
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->assertDatabaseMissing('newsletter_subscribers', ['email' => 'c@example.com']);
    }
}
