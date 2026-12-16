<?php

namespace Tests\Feature\Newsletter;

use App\Http\Controllers\NewsletterController;
use App\Models\NewsletterSubscriber;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Spam\FormTimeTrap;
use App\Shared\Support\Spam\Turnstile;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakesTurnstile;
use Tests\TestCase;

/**
 * Signup protections added after the December 2026 subscription-bombing
 * (third parties driving confirmation emails to arbitrary addresses):
 * server-side Turnstile verification, site-wide confirmation-email caps,
 * and "nothing is emailed" for every rejected request. Honeypot, time
 * trap, per-address cooldown and per-IP limits: NewsletterDoubleOptInTest.
 */
class NewsletterAbuseProtectionTest extends TestCase
{
    use FakesTurnstile;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function signUp(string $email, array $extra = []): TestResponse
    {
        return $this->from('/')->post('/newsletter/subscribe', [
            'email' => $email,
            FormTimeTrap::FIELD => $this->startedAtCurrentTestTime(),
            ...$extra,
        ]);
    }

    /**
     * Like PassesFormTimeTrap, but keeps any time travel already in place
     * (travelBack() there would undo the travel these cap tests rely on).
     */
    private function startedAtCurrentTestTime(): string
    {
        $now = now();
        $this->travelTo($now->copy()->subSeconds(30));
        $token = app(FormTimeTrap::class)->issue();
        $this->travelTo($now);

        return $token;
    }

    // --- Turnstile --------------------------------------------------------

    public function test_a_valid_turnstile_token_is_verified_server_side_and_the_signup_proceeds(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->signUp('human@example.com', [Turnstile::FIELD => 'token-from-widget'])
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
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION, success: false);

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'forged'])
            ->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY)
            ->assertSessionMissing('newsletter_status');

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_a_missing_turnstile_token_is_rejected_without_calling_cloudflare(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->signUp('victim@example.com')->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Http::assertNothingSent();
        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_a_token_solved_for_another_action_is_rejected(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('contact_form');

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'replayed'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_a_token_solved_on_an_unexpected_hostname_is_rejected(): void
    {
        $this->enableTurnstile();
        config(['services.turnstile.allowed_hostnames' => ['softphoria.com']]);
        // FakesTurnstile answers with a different hostname.
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_cloudflare_being_unreachable_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([Turnstile::VERIFY_URL => Http::failedConnection()]);

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }

    public function test_cloudflare_error_status_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([Turnstile::VERIFY_URL => Http::response('oops', 500)]);

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Mail::assertNothingSent();
    }

    public function test_enabled_without_a_secret_key_fails_closed(): void
    {
        $this->enableTurnstile();
        config(['services.turnstile.secret_key' => null]);
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->signUp('victim@example.com', [Turnstile::FIELD => 'token'])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_bot_traps_run_before_turnstile_so_caught_bots_cost_no_verification_call(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->signUp('victim@example.com', ['hp_website' => 'spam', Turnstile::FIELD => 'token']);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_the_footer_form_renders_the_placeholder_only_when_enabled(): void
    {
        $this->assertStringNotContainsString('data-turnstile', $this->get('/contact')->getContent());

        $this->enableTurnstile();
        $html = $this->get('/contact')->getContent();

        $this->assertStringContainsString('data-action="'.NewsletterController::TURNSTILE_ACTION.'"', $html);
        $this->assertStringContainsString('data-sitekey="test-site-key"', $html);
        // Loaded lazily by app.js, never up front.
        $this->assertStringNotContainsString('challenges.cloudflare.com/turnstile/v0/api.js', $html);
        $this->assertStringNotContainsString('test-secret-key', $html);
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
                ->signUp("victim{$i}@example.com")
                ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);
        }

        Mail::assertSent(TemplatedNotificationMail::class, 3);
        // Capped requests change nothing: no row, no token.
        $this->assertSame(3, NewsletterSubscriber::query()->count());
        Log::shouldHaveReceived('warning')->with('Outbound email skipped: site-wide limit reached', ['scope' => 'newsletter_confirmation'])->times(3);

        // The window rolls over.
        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])->signUp('later@example.com');

        Mail::assertSent(TemplatedNotificationMail::class, 4);
    }

    public function test_the_daily_global_cap_holds_across_hours(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 100, 'newsletter.confirmation.global_max_per_day' => 4]);

        for ($i = 0; $i < 8; $i++) {
            $this->travel(2)->hours();
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->signUp("day{$i}@example.com");
        }

        Mail::assertSent(TemplatedNotificationMail::class, 4);
    }

    public function test_hammering_one_address_does_not_use_up_the_global_budget(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 2]);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->signUp('same@example.com');
        }

        Mail::assertSent(TemplatedNotificationMail::class, 1);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])->signUp('someone-else@example.com');

        Mail::assertSent(TemplatedNotificationMail::class, 2);
    }

    public function test_a_zero_global_cap_stops_all_confirmation_emails(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 0]);

        $this->signUp('anyone@example.com')
            ->assertSessionHas('newsletter_status', NewsletterController::GENERIC_SIGNUP_MESSAGE);

        Mail::assertNothingSent();
        $this->assertSame(0, NewsletterSubscriber::query()->count());
    }
}
