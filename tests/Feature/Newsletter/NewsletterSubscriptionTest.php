<?php

namespace Tests\Feature\Newsletter;

use App\Http\Controllers\NewsletterController;
use App\Models\EmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Enums\SuppressionReason;
use App\Modules\Newsletter\Support\SuppressionList;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Spam\FormTimeTrap;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The public newsletter signup (footer form) — double opt-in.
 * SubscribeToNewsletterAction's own docblock covers the save/email
 * behavior; this file covers the controller's validation, messaging, spam
 * protection, and rate limiting. Confirming the emailed link is covered
 * separately in NewsletterConfirmationTest.
 */
class NewsletterSubscriptionTest extends TestCase
{
    use RefreshDatabase;
    use SignsUpForNewsletter;

    public function test_a_new_signup_creates_a_pending_subscriber_and_sends_a_confirmation_email(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
        $this->freezeSecond();

        $response = $this->signUp([
            'email' => 'jane@example.com',
        ]);

        $response->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $subscriber = NewsletterSubscriber::query()->where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('pending', $subscriber->status);
        // Consent is recorded at submission time; confirmation stays empty.
        $this->assertSame(now()->toIso8601String(), $subscriber->consented_at->toIso8601String());
        $this->assertNull($subscriber->confirmed_at);
        $this->assertNotNull($subscriber->confirmation_token_hash);
        $this->assertNotNull($subscriber->confirmation_expires_at);

        Mail::assertSent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('jane@example.com'));
    }

    public function test_the_confirmation_email_contains_a_token_and_the_raw_token_is_never_stored(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        // The seeded default body is a generic placeholder (every Email
        // Template key gets one — see EmailTemplateSeeder's own docblock);
        // an admin adds the real {{confirmation_url}} link via Filament
        // before launch, exactly like email_verification's real link.
        // Simulate that here so the test can inspect the rendered link.
        EmailTemplate::query()
            ->where('notification_key', 'newsletter_confirmation')
            ->update(['html_body' => '<a href="{{confirmation_url}}">Confirm</a>']);

        $this->signUp([
            'email' => 'jane@example.com',
        ]);

        $subscriber = NewsletterSubscriber::query()->where('email', 'jane@example.com')->firstOrFail();

        Mail::assertSent(TemplatedNotificationMail::class, function (TemplatedNotificationMail $mail) use ($subscriber): bool {
            $rendered = $mail->render();
            preg_match('#/newsletter/confirm/([^"\s<]+)#', $rendered, $matches);
            $rawToken = $matches[1] ?? null;

            $this->assertNotNull($rawToken, 'Confirmation email did not contain a confirmation link.');
            $this->assertNotSame($rawToken, $subscriber->confirmation_token_hash);
            $this->assertSame($subscriber->confirmation_token_hash, hash('sha256', $rawToken));

            return true;
        });
    }

    public function test_an_invalid_email_is_rejected(): void
    {
        $response = $this->signUp([
            'email' => 'not-an-email',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_a_filled_honeypot_field_silently_discards_the_submission(): void
    {
        Mail::fake();

        $response = $this->signUp([
            'email' => 'bot@example.com',
            'hp_website' => 'https://spam.example.com',
        ]);

        // The bot gets the same success response a real visitor would —
        // no signal it was caught.
        $response->assertSessionHas('newsletter_status');
        $this->assertSame(0, NewsletterSubscriber::query()->count());
        Mail::assertNothingSent();
    }

    public function test_newsletter_subscribe_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('newsletter.subscribe'), ['email' => "rate{$i}@example.com"]);
        }

        $response = $this->post(route('newsletter.subscribe'), ['email' => 'rate-blocked@example.com']);

        $response->assertStatus(429);
    }

    public function test_an_already_subscribed_address_is_not_sent_another_confirmation_email(): void
    {
        Mail::fake();

        NewsletterSubscriber::query()->create([
            'email' => 'active@example.com',
            'status' => 'subscribed',
            'consented_at' => now(),
        ]);

        $this->signUp(['email' => 'active@example.com']);

        Mail::assertNothingSent();
        $this->assertSame('subscribed', NewsletterSubscriber::query()->where('email', 'active@example.com')->value('status'));
    }

    public function test_an_unsubscribed_address_signing_up_again_becomes_pending_and_requires_confirmation(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        NewsletterSubscriber::query()->create([
            'email' => 'came-back@example.com',
            'status' => 'unsubscribed',
            'consented_at' => now()->subMonth(),
            'unsubscribed_at' => now()->subDay(),
        ]);

        $this->signUp(['email' => 'came-back@example.com']);

        $subscriber = NewsletterSubscriber::query()->where('email', 'came-back@example.com')->firstOrFail();
        $this->assertSame('pending', $subscriber->status);
        $this->assertNotNull($subscriber->confirmation_token_hash);
        Mail::assertSent(TemplatedNotificationMail::class);
    }

    public function test_a_bounced_subscriber_cannot_bypass_suppression_through_normal_signup(): void
    {
        Mail::fake();

        NewsletterSubscriber::query()->create([
            'email' => 'bounced@example.com',
            'status' => 'bounced',
            'ses_event_at' => now(),
            'ses_event_type' => 'bounce',
        ]);

        $response = $this->signUp(['email' => 'bounced@example.com']);

        $response->assertSessionHas('newsletter_status');
        $this->assertSame('bounced', NewsletterSubscriber::query()->where('email', 'bounced@example.com')->value('status'));
        Mail::assertNothingSent();
    }

    public function test_a_complained_subscriber_cannot_bypass_suppression_through_normal_signup(): void
    {
        Mail::fake();

        NewsletterSubscriber::query()->create([
            'email' => 'complained@example.com',
            'status' => 'complained',
            'ses_event_at' => now(),
            'ses_event_type' => 'complaint',
        ]);

        $this->signUp(['email' => 'complained@example.com']);

        $this->assertSame('complained', NewsletterSubscriber::query()->where('email', 'complained@example.com')->value('status'));
        Mail::assertNothingSent();
    }

    public function test_a_complaint_on_the_global_list_without_a_subscriber_row_blocks_signup(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
        // e.g. someone who reported a registration email as spam.
        app(SuppressionList::class)->suppress('reported@example.com', SuppressionReason::Complaint);

        $this->signUp(['email' => 'Reported@Example.com'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->assertDatabaseMissing('newsletter_subscribers', ['email' => 'reported@example.com']);
        Mail::assertNothingSent();
    }

    public function test_every_outcome_gets_the_same_message(): void
    {
        // Six submissions from one IP: not what this test is about.
        config(['newsletter.signup_limits.per_minute' => 100]);
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
        NewsletterSubscriber::query()->create(['email' => 'active@example.com', 'status' => 'subscribed']);
        NewsletterSubscriber::query()->create(['email' => 'bounced@example.com', 'status' => 'bounced']);
        NewsletterSubscriber::query()->create(['email' => 'complained@example.com', 'status' => 'complained']);

        foreach (['new@example.com', 'active@example.com', 'bounced@example.com', 'complained@example.com'] as $email) {
            $this->signUp(['email' => $email])
                ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);
        }

        $this->signUp(['email' => 'bot@example.com', 'hp_website' => 'x'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);
    }

    public function test_a_submission_without_a_time_trap_token_is_silently_discarded(): void
    {
        Mail::fake();

        $this->from('/')->post(route('newsletter.subscribe'), ['email' => 'scripted@example.com'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->assertSame(0, NewsletterSubscriber::query()->count());
        Mail::assertNothingSent();
    }

    public function test_a_submission_faster_than_a_human_is_silently_discarded(): void
    {
        Mail::fake();

        $this->from('/')->post(route('newsletter.subscribe'), [
            'email' => 'fast@example.com',
            FormTimeTrap::FIELD => app(FormTimeTrap::class)->issue(),
        ])->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        $this->assertSame(0, NewsletterSubscriber::query()->count());
        Mail::assertNothingSent();
    }

    public function test_the_footer_form_renders_the_time_trap_and_a_hidden_honeypot(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('name="'.FormTimeTrap::FIELD.'"', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*aria-hidden="true"[^>]*>\s*<label[^>]*>Website<\/label>\s*<input[^>]*name="hp_website"[^>]*tabindex="-1"/', $html);
    }

    public function test_repeated_pending_signups_do_not_send_unlimited_confirmation_emails(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        // Within the cooldown: only the first submission emails.
        for ($i = 0; $i < 5; $i++) {
            $this->signUp(['email' => 'target@example.com']);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 1);
        $firstHash = NewsletterSubscriber::query()->sole()->confirmation_token_hash;

        // Over a day, spaced past the cooldown: capped per day.
        for ($i = 0; $i < 5; $i++) {
            $this->travel(16)->minutes();
            $this->signUp(['email' => 'target@example.com']);
        }

        Mail::assertSent(TemplatedNotificationMail::class, (int) config('newsletter.confirmation.resend_max_per_day'));
        $this->assertSame(1, NewsletterSubscriber::query()->count());
        $this->assertNotSame($firstHash, NewsletterSubscriber::query()->sole()->confirmation_token_hash);
    }

    public function test_a_throttled_resend_keeps_the_already_emailed_link_valid(): void
    {
        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        $this->signUp(['email' => 'keep@example.com']);
        $subscriber = NewsletterSubscriber::query()->sole();
        $hash = $subscriber->confirmation_token_hash;
        $consentedAt = $subscriber->consented_at->toIso8601String();

        $this->travel(1)->minutes();
        $this->signUp(['email' => 'keep@example.com']);

        $subscriber->refresh();
        $this->assertSame($hash, $subscriber->confirmation_token_hash);
        $this->assertSame($consentedAt, $subscriber->consented_at->toIso8601String());
        Mail::assertSent(TemplatedNotificationMail::class, 1);
    }

    public function test_signup_is_rate_limited_per_hour_per_ip(): void
    {
        config(['newsletter.signup_limits.per_minute' => 1000, 'newsletter.signup_limits.per_hour' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->signUp(['email' => "hourly{$i}@example.com"])->assertRedirect();
        }

        $this->signUp(['email' => 'hourly-blocked@example.com'])->assertStatus(429);
    }
}
