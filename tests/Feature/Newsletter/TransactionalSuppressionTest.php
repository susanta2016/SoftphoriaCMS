<?php

namespace Tests\Feature\Newsletter;

use App\Enums\EmailRecipientType;
use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Enums\SuppressionReason;
use App\Modules\Newsletter\Models\NewsletterSuppression;
use App\Modules\Newsletter\Support\SuppressionList;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Services\Notifications\TemplatedMailer;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TemplatedMailer::send() skips addresses suppressed for deliverability or
 * abuse reasons (all transactional email: registration, contact autoreply,
 * newsletter confirmation…), but never for a plain unsubscribe or an
 * admin's marketing suppression. Plus the read-only subscriber audit.
 */
class TransactionalSuppressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);
    }

    private function sendRegistrationEmail(string $to): void
    {
        app(TemplatedMailer::class)->send('user_registered', EmailRecipientType::User, $to, ['user_name' => 'X']);
    }

    /**
     * @return array<string, array{SuppressionReason}>
     */
    public static function blockingReasons(): array
    {
        return [
            'hard bounce' => [SuppressionReason::HardBounce],
            'soft bounce' => [SuppressionReason::SoftBounce],
            'complaint' => [SuppressionReason::Complaint],
            'invalid' => [SuppressionReason::Invalid],
        ];
    }

    #[DataProvider('blockingReasons')]
    public function test_deliverability_suppressions_block_transactional_email(SuppressionReason $reason): void
    {
        app(SuppressionList::class)->suppress('blocked@example.com', $reason);
        Log::spy();

        $this->sendRegistrationEmail('Blocked@Example.com');

        Mail::assertNothingSent();
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'suppression list')
            && ! str_contains(json_encode($context), 'blocked@example.com'));
    }

    /**
     * @return array<string, array{SuppressionReason}>
     */
    public static function marketingOnlyReasons(): array
    {
        return [
            'unsubscribed' => [SuppressionReason::Unsubscribed],
            'admin' => [SuppressionReason::Admin],
        ];
    }

    #[DataProvider('marketingOnlyReasons')]
    public function test_marketing_only_suppressions_never_block_account_email(SuppressionReason $reason): void
    {
        app(SuppressionList::class)->suppress('member@example.com', $reason);

        $this->sendRegistrationEmail('member@example.com');

        Mail::assertSent(TemplatedNotificationMail::class, 1);
    }

    public function test_unsuppressed_addresses_are_unaffected(): void
    {
        $this->sendRegistrationEmail('fine@example.com');

        Mail::assertSent(TemplatedNotificationMail::class, 1);
    }

    public function test_exempt_templates_and_the_kill_switch(): void
    {
        app(SuppressionList::class)->suppress('blocked@example.com', SuppressionReason::Complaint);

        config(['newsletter.transactional_suppression.exempt_templates' => ['user_registered']]);
        $this->sendRegistrationEmail('blocked@example.com');
        Mail::assertSent(TemplatedNotificationMail::class, 1);

        config(['newsletter.transactional_suppression.exempt_templates' => [], 'newsletter.transactional_suppression.enabled' => false]);
        $this->sendRegistrationEmail('blocked@example.com');
        Mail::assertSent(TemplatedNotificationMail::class, 2);
    }

    public function test_suppressed_and_pending_subscribers_are_never_sendable(): void
    {
        NewsletterSubscriber::query()->create(['email' => 'ok@example.com', 'status' => 'subscribed']);
        NewsletterSubscriber::query()->create(['email' => 'pending@example.com', 'status' => 'pending']);
        NewsletterSubscriber::query()->create(['email' => 'stale@example.com', 'status' => 'subscribed']);
        // A stale `subscribed` row can't outrank the global list.
        NewsletterSuppression::query()->create(['email' => 'stale@example.com', 'reason' => SuppressionReason::Complaint]);

        $this->assertSame(['ok@example.com'], NewsletterSubscriber::query()->sendable()->pluck('email')->all());
    }

    public function test_the_audit_command_is_read_only_and_prints_no_addresses(): void
    {
        NewsletterSubscriber::query()->create(['email' => 'a-secret@example.com', 'status' => 'subscribed', 'consented_at' => now(), 'confirmed_at' => now()]);
        NewsletterSubscriber::query()->create(['email' => 'b-secret@example.com', 'status' => 'subscribed']);
        NewsletterSubscriber::query()->create(['email' => 'c-secret@example.com', 'status' => 'pending', 'confirmation_token_hash' => str_repeat('a', 64), 'confirmation_expires_at' => now()->subDay()]);
        NewsletterSubscriber::query()->create(['email' => 'd-secret@example.com', 'status' => 'complained']);
        $before = NewsletterSubscriber::query()->orderBy('id')->get()->map->getAttributes()->all();

        $this->artisan('newsletter:audit-subscribers', ['--json' => true])->assertSuccessful()
            ->doesntExpectOutputToContain('secret@example.com');

        Artisan::call('newsletter:audit-subscribers', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame(4, $report['total_subscribers']);
        $this->assertSame(2, $report['active_subscribed']);
        $this->assertSame(1, $report['pending_confirmation']);
        $this->assertSame(1, $report['complained']);
        $this->assertSame(3, $report['consent']['missing_consented_at_total']);
        $this->assertSame(1, $report['consent']['active_missing_confirmed_at']);
        $this->assertSame(1, $report['pending']['with_expired_token']);

        $this->assertSame($before, NewsletterSubscriber::query()->orderBy('id')->get()->map->getAttributes()->all());
    }
}
