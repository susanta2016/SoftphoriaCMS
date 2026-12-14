<?php

namespace Tests\Feature\Newsletter;

use App\Actions\Newsletter\ConfirmNewsletterSubscriptionAction;
use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Enums\SuppressionReason;
use App\Modules\Newsletter\Support\SuppressionList;
use App\Shared\Mail\TemplatedNotificationMail;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Two-step double opt-in confirmation: GET /newsletter/confirm/{token}
 * (read-only page with a button) and POST /newsletter/confirm (the explicit
 * confirmation). Signup itself (issuing the token) is covered in
 * NewsletterSubscriptionTest.
 */
class NewsletterConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const RAW_TOKEN = 'raw-token-value';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
    }

    private function pendingSubscriber(array $attributes = []): NewsletterSubscriber
    {
        return NewsletterSubscriber::query()->create(array_merge([
            'email' => 'pending@example.com',
            'status' => 'pending',
            'consented_at' => now()->subHours(3)->startOfSecond(),
            'confirmation_token_hash' => hash('sha256', self::RAW_TOKEN),
            'confirmation_expires_at' => now()->addHours(24),
        ], $attributes));
    }

    private function confirm(string $token = self::RAW_TOKEN): TestResponse
    {
        return $this->post(route('newsletter.confirm.store'), ['token' => $token]);
    }

    // ---- GET: read-only ---------------------------------------------------

    public function test_get_shows_a_confirm_button_and_changes_nothing(): void
    {
        $subscriber = $this->pendingSubscriber();
        $before = $subscriber->fresh()->getAttributes();

        $response = $this->get(route('newsletter.confirm', ['token' => self::RAW_TOKEN]));

        $response->assertOk()
            ->assertSee('Confirm Subscription')
            ->assertSee('action="'.route('newsletter.confirm.store').'"', false)
            ->assertSee('name="_token"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        // Not activated, token not consumed, no timestamps touched.
        $this->assertSame($before, $subscriber->fresh()->getAttributes());
        Mail::assertNothingSent();
    }

    public function test_get_many_times_like_an_email_scanner_never_activates(): void
    {
        $this->pendingSubscriber();

        for ($i = 0; $i < 5; $i++) {
            $this->get(route('newsletter.confirm', ['token' => self::RAW_TOKEN]))->assertOk();
        }

        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame('pending', $subscriber->status);
        $this->assertNull($subscriber->confirmed_at);
        $this->assertSame(hash('sha256', self::RAW_TOKEN), $subscriber->confirmation_token_hash);
        Mail::assertNothingSent();
    }

    public function test_get_with_an_invalid_token_shows_the_invalid_page(): void
    {
        $this->pendingSubscriber();

        $this->get(route('newsletter.confirm', ['token' => 'not-the-right-token']))
            ->assertOk()
            ->assertSee('Link Invalid or Already Used')
            ->assertDontSee('name="token"', false);
    }

    public function test_get_with_an_expired_token_shows_the_expired_page_and_does_not_consume_it(): void
    {
        $this->pendingSubscriber(['confirmation_expires_at' => now()->subHour()]);

        $this->get(route('newsletter.confirm', ['token' => self::RAW_TOKEN]))
            ->assertOk()
            ->assertSee('Link Expired')
            ->assertDontSee('name="token"', false);

        $this->assertNotNull(NewsletterSubscriber::query()->sole()->confirmation_token_hash);
    }

    // ---- POST: explicit confirmation --------------------------------------

    public function test_post_confirms_and_preserves_the_original_consent_timestamp(): void
    {
        $subscriber = $this->pendingSubscriber();
        $originalConsent = $subscriber->consented_at->toIso8601String();

        $this->confirm()->assertOk()->assertSee('Subscription Confirmed');

        $subscriber->refresh();
        $this->assertSame('subscribed', $subscriber->status);
        $this->assertNotNull($subscriber->confirmed_at);
        $this->assertSame($originalConsent, $subscriber->consented_at->toIso8601String());
        $this->assertTrue($subscriber->confirmed_at->greaterThan($subscriber->consented_at));
        $this->assertNull($subscriber->confirmation_token_hash);
        $this->assertNull($subscriber->confirmation_expires_at);

        Mail::assertSent(TemplatedNotificationMail::class, 1);
        Mail::assertSent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('pending@example.com'));
    }

    public function test_a_legacy_pending_row_without_consent_time_gets_none_invented(): void
    {
        $subscriber = $this->pendingSubscriber(['consented_at' => null]);

        $this->confirm()->assertOk();

        $subscriber->refresh();
        $this->assertSame('subscribed', $subscriber->status);
        $this->assertNotNull($subscriber->confirmed_at);
        $this->assertNull($subscriber->consented_at);
    }

    public function test_post_requires_a_csrf_token(): void
    {
        $this->pendingSubscriber();

        // Laravel skips CSRF checks while running tests; swap in the real
        // middleware with that bypass removed (as ForceLoginTest does).
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->confirm()->assertStatus(419);
        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
        Mail::assertNothingSent();
    }

    public function test_get_is_the_only_method_on_the_token_url(): void
    {
        $this->pendingSubscriber();

        $this->post('/newsletter/confirm/'.self::RAW_TOKEN)->assertStatus(405);
        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_the_token_is_single_use(): void
    {
        $this->pendingSubscriber();

        $this->confirm()->assertOk()->assertSee('Subscription Confirmed');
        $this->confirm()->assertOk()->assertSee("We Couldn't Confirm This Subscription", false);
        $this->get(route('newsletter.confirm', ['token' => self::RAW_TOKEN]))->assertSee('Link Invalid or Already Used');

        $this->assertSame(1, NewsletterSubscriber::query()->count());
        Mail::assertSent(TemplatedNotificationMail::class, 1);
    }

    public function test_an_expired_token_is_rejected_and_consumed(): void
    {
        $this->pendingSubscriber(['confirmation_expires_at' => now()->subMinute()]);

        $this->confirm()->assertOk()->assertSee("We Couldn't Confirm This Subscription", false);

        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame('pending', $subscriber->status);
        $this->assertNull($subscriber->confirmed_at);
        $this->assertNull($subscriber->confirmation_token_hash);
        Mail::assertNothingSent();
    }

    public function test_an_invalid_or_missing_token_is_rejected(): void
    {
        $this->pendingSubscriber();

        $this->confirm('not-the-right-token')->assertOk()->assertSee("We Couldn't Confirm This Subscription", false);
        $this->post(route('newsletter.confirm.store'), [])->assertOk();
        $this->post(route('newsletter.confirm.store'), ['token' => ['array']])->assertOk();

        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
        Mail::assertNothingSent();
    }

    public function test_an_address_suppressed_after_signup_cannot_be_confirmed(): void
    {
        $this->pendingSubscriber();
        // e.g. the confirmation email itself was reported as spam.
        app(SuppressionList::class)->suppress('pending@example.com', SuppressionReason::Complaint);

        $this->confirm()->assertOk()->assertSee("We Couldn't Confirm This Subscription", false);

        $this->assertSame('complained', NewsletterSubscriber::query()->sole()->status);
        Mail::assertNothingSent();
    }

    public function test_a_concurrent_request_that_wins_the_race_stops_this_one(): void
    {
        $subscriber = $this->pendingSubscriber();

        // Simulate a second request confirming the same token between this
        // request's SELECT and its UPDATE: the conditional UPDATE must then
        // affect no row, and nothing must be sent twice.
        $raced = false;
        NewsletterSubscriber::retrieved(function (NewsletterSubscriber $model) use (&$raced): void {
            if ($raced || $model->status !== 'pending') {
                return;
            }

            $raced = true;
            DB::table('newsletter_subscribers')->where('id', $model->id)->update([
                'status' => 'subscribed',
                'confirmed_at' => now(),
                'confirmation_token_hash' => null,
                'confirmation_expires_at' => null,
            ]);
        });

        $result = app(ConfirmNewsletterSubscriptionAction::class)->confirm(self::RAW_TOKEN);

        $this->assertTrue($raced);
        $this->assertNull($result);
        $this->assertSame('subscribed', $subscriber->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_repeated_confirmation_posts_send_exactly_one_notification(): void
    {
        $this->pendingSubscriber();

        $results = [];
        for ($i = 0; $i < 3; $i++) {
            $results[] = app(ConfirmNewsletterSubscriptionAction::class)->confirm(self::RAW_TOKEN);
        }

        $this->assertCount(1, array_filter($results));
        Mail::assertSent(TemplatedNotificationMail::class, 1);
    }

    public function test_newsletter_confirm_page_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get(route('newsletter.confirm', ['token' => 'wrong-token']));
        }

        $this->get(route('newsletter.confirm', ['token' => 'wrong-token']))->assertStatus(429);
    }

    public function test_newsletter_confirm_post_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->confirm('wrong-token');
        }

        $this->confirm('wrong-token')->assertStatus(429);
    }
}
