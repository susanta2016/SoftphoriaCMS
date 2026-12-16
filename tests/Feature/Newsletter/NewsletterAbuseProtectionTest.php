<?php

namespace Tests\Feature\Newsletter;

use App\Http\Controllers\NewsletterController;
use App\Models\NewsletterSubscriber;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Spam\Turnstile;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The signup protections added after the December 2026 SES complaint
 * (third parties driving confirmation emails to arbitrary addresses):
 * server-side Turnstile verification, site-wide confirmation-email caps,
 * and "nothing is emailed" for every rejected request. The per-address
 * cooldown, honeypot, time trap and per-IP limits are covered in
 * NewsletterSubscriptionTest; GET/POST confirmation in
 * NewsletterConfirmationTest.
 */
class NewsletterAbuseProtectionTest extends TestCase
{
    use RefreshDatabase;
    use SignsUpForNewsletter;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
    }

    private function enableTurnstile(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
            'services.turnstile.allowed_hostnames' => [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeSiteverify(array $overrides = []): void
    {
        Http::fake([
            Turnstile::VERIFY_URL => Http::response([
                'success' => true,
                'action' => NewsletterController::TURNSTILE_ACTION,
                'hostname' => 'allthethingslight.com',
                'error-codes' => [],
                ...$overrides,
            ]),
        ]);
    }

    // --- Turnstile --------------------------------------------------------

    public function test_a_valid_turnstile_token_is_verified_server_side_and_the_signup_proceeds(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify();

        $this->signUp(['email' => 'human@example.com', Turnstile::FIELD => 'token-from-widget'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === Turnstile::VERIFY_URL
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'token-from-widget'
            && $request['remoteip'] === '127.0.0.1');
        Mail::assertSent(TemplatedNotificationMail::class, 1);
        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_an_invalid_turnstile_token_sends_no_email_and_saves_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(['success' => false, 'error-codes' => ['invalid-input-response']]);

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'forged'])
            ->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY)
            ->assertSessionMissing('newsletter_status');

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_a_missing_turnstile_token_is_rejected_without_calling_cloudflare(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify();

        $this->signUp(['email' => 'victim@example.com'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_a_token_solved_for_another_action_is_rejected(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(['action' => 'contact_form']);

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'replayed'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_a_token_solved_on_an_unexpected_hostname_is_rejected(): void
    {
        $this->enableTurnstile();
        config(['services.turnstile.allowed_hostnames' => ['allthethingslight.com']]);
        $this->fakeSiteverify(['hostname' => 'attacker.example']);

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_cloudflare_being_unreachable_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([Turnstile::VERIFY_URL => Http::failedConnection()]);

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_cloudflare_error_status_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([Turnstile::VERIFY_URL => Http::response('oops', 500)]);

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_enabled_without_a_secret_key_fails_closed(): void
    {
        $this->enableTurnstile();
        config(['services.turnstile.secret_key' => null]);
        $this->fakeSiteverify();

        $this->signUp(['email' => 'victim@example.com', Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_bot_traps_run_before_turnstile_so_caught_bots_cost_no_verification_call(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify();

        $this->signUp(['email' => 'victim@example.com', 'hp_website' => 'spam', Turnstile::FIELD => 'token']);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_the_form_renders_the_widget_only_when_enabled(): void
    {
        $this->assertStringNotContainsString('cf-turnstile', $this->get('/')->getContent());

        $this->enableTurnstile();
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('class="cf-turnstile', $html);
        $this->assertStringContainsString('data-sitekey="test-site-key"', $html);
        $this->assertStringContainsString('data-action="'.NewsletterController::TURNSTILE_ACTION.'"', $html);
        $this->assertSame(1, substr_count($html, 'challenges.cloudflare.com/turnstile/v0/api.js'));
        $this->assertStringNotContainsString('test-secret-key', $html);
    }

    // --- Per-IP rate limit ------------------------------------------------

    public function test_rate_limited_requests_send_no_email(): void
    {
        config(['newsletter.signup_limits.per_minute' => 2]);

        $this->signUp(['email' => 'one@example.com'])->assertRedirect();
        $this->signUp(['email' => 'two@example.com'])->assertRedirect();

        for ($i = 0; $i < 5; $i++) {
            $this->signUp(['email' => "blocked{$i}@example.com"])->assertStatus(429);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 2);
        $this->assertSame(2, NewsletterSubscriber::query()->count());
    }

    // --- Site-wide caps ---------------------------------------------------

    public function test_the_hourly_global_cap_stops_confirmation_emails_from_many_ips_and_addresses(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 3, 'newsletter.confirmation.global_max_per_day' => 100]);
        Log::spy();

        // Distributed attack: a different IP and victim address every time,
        // so neither the per-IP nor the per-address limits ever trigger.
        for ($i = 0; $i < 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->signUp(['email' => "victim{$i}@example.com"])
                ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 3);
        // Capped requests change nothing: no row, no token.
        $this->assertSame(3, NewsletterSubscriber::query()->count());
        Log::shouldHaveReceived('warning')->with('Outbound email skipped: site-wide limit reached', ['scope' => 'newsletter_confirmation'])->times(3);

        // The window rolls over.
        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])->signUp(['email' => 'later@example.com']);

        Mail::assertSent(TemplatedNotificationMail::class, 4);
    }

    public function test_the_daily_global_cap_holds_across_hours(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 100, 'newsletter.confirmation.global_max_per_day' => 4]);

        for ($i = 0; $i < 8; $i++) {
            $this->travel(2)->hours();
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->signUp(['email' => "day{$i}@example.com"]);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 4);
    }

    public function test_hammering_one_address_does_not_use_up_the_global_budget(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 2]);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->signUp(['email' => 'same@example.com']);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 1);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])->signUp(['email' => 'someone-else@example.com']);

        Mail::assertSent(TemplatedNotificationMail::class, 2);
    }

    public function test_a_zero_global_cap_stops_all_confirmation_emails(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 0]);

        $this->signUp(['email' => 'anyone@example.com'])
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_the_audit_lookup_reports_one_address_read_only_without_printing_it(): void
    {
        $this->signUp(['email' => 'Reported@Example.com']);
        $before = NewsletterSubscriber::query()->sole()->toArray();

        $this->assertSame(0, Artisan::call('newsletter:audit-subscribers', ['--lookup' => 'reported@example.com']));
        $output = Artisan::output();

        $this->assertStringContainsString('"status": "pending"', $output);
        $this->assertStringContainsString('"has_live_confirmation_token": true', $output);
        $this->assertStringNotContainsStringIgnoringCase('reported@example.com', $output);
        $this->assertStringNotContainsString($before['confirmation_token_hash'], $output);

        $this->assertSame($before, NewsletterSubscriber::query()->sole()->toArray());
    }

    public function test_pending_subscribers_are_never_sendable_for_campaigns(): void
    {
        $this->signUp(['email' => 'pending@example.com']);

        $this->assertSame(1, NewsletterSubscriber::query()->where('status', 'pending')->count());
        $this->assertSame(0, NewsletterSubscriber::query()->sendable()->count());
    }
}
