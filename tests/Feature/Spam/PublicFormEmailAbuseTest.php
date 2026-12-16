<?php

namespace Tests\Feature\Spam;

use App\Enums\UserStatus;
use App\Http\Controllers\NewsletterController;
use App\Models\ContactSubmission;
use App\Models\EmailTemplate;
use App\Models\Role;
use App\Models\User;
use App\Modules\InspirationalResources\Models\ResourceSubmission;
use App\Modules\PoetryProse\Models\PoetryProseSubmission;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Spam\FormTimeTrap;
use App\Shared\Support\Spam\Turnstile;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakesTurnstile;
use Tests\Support\PassesFormTimeTrap;
use Tests\TestCase;

/**
 * Public forms that email an address the visitor types in (December 2026
 * hardening after the SES abuse report): Contact Us, Poetry/Prose and
 * Inspirational Resources submissions, registration and verification
 * resend. Covers server-side Turnstile, the anti-relay receipts (no
 * visitor-typed content), per-address and site-wide caps
 * (OutboundEmailLimiter) and per-IP limits. Newsletter: see
 * tests/Feature/Newsletter/NewsletterAbuseProtectionTest.
 */
class PublicFormEmailAbuseTest extends TestCase
{
    use FakesTurnstile, PassesFormTimeTrap, RefreshDatabase;

    private const string SPAM = 'BUY CHEAP PILLS at pills dot example';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        $this->admin = User::factory()->create(['status' => 'active', 'email' => 'admin@site.test']);
        $this->admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']));
    }

    /** HTML + plain-text parts of a sent email. */
    private function bodyOf(TemplatedNotificationMail $mail): string
    {
        return (fn (): string => $this->htmlBody."\n".$this->textBody)->call($mail);
    }

    private function receiptsTo(string $email): int
    {
        return Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo($email))->count();
    }

    private function fromIp(int $i): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"]);
    }

    // --- Contact Us -------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function contact(array $overrides = []): TestResponse
    {
        return $this->post(route('contact.submit'), [
            'name' => 'Victim Name '.self::SPAM,
            'email' => 'victim@example.com',
            'phone' => '555-0100',
            'message' => self::SPAM.' <a href="https://spam.example">click</a> <b>now</b>',
            FormTimeTrap::FIELD => $this->formStartedToken(),
            ...$overrides,
        ]);
    }

    public function test_the_contact_receipt_carries_no_visitor_typed_content(): void
    {
        $this->contact(['name' => 'Spammy Name']);

        $receipts = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'));
        $this->assertCount(1, $receipts);
        $receipt = $this->bodyOf($receipts->first()).$receipts->first()->subjectLine;

        $this->assertStringNotContainsString('PILLS', $receipt);
        $this->assertStringNotContainsString('Spammy Name', $receipt);
        $this->assertStringNotContainsString('spam.example', $receipt);
        $this->assertStringContainsString('received your message', $receipt);
    }

    public function test_the_full_message_is_kept_on_the_submission_and_escaped_in_the_admin_alert(): void
    {
        $this->contact();

        $this->assertStringContainsString('<b>now</b>', ContactSubmission::query()->sole()->message);

        $alert = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('admin@site.test'))->first();
        $html = (fn (): string => $this->htmlBody)->call($alert);
        $text = (fn (): string => (string) $this->textBody)->call($alert);

        $this->assertStringContainsString('&lt;b&gt;now&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>now</b>', $html);
        $this->assertStringContainsString('PILLS', $text);
    }

    public function test_a_legacy_receipt_template_that_still_uses_message_cannot_echo_it(): void
    {
        // An admin-edited (pre-migration) receipt still referencing the
        // visitor's fields: the action never supplies them, so they can't
        // be relayed — the token stays literal.
        EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'user')
            ->update(['html_body' => 'Hi {{name}}, you wrote: {{message}}', 'text_body' => 'Hi {{name}}, you wrote: {{message}}']);

        $this->contact();

        $receipt = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'))->first();
        $this->assertStringNotContainsString('PILLS', $this->bodyOf($receipt));
    }

    public function test_contact_with_a_failed_turnstile_check_saves_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('contact_form', success: false);

        $this->contact([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
        $this->assertSame(0, ContactSubmission::query()->count());
    }

    public function test_contact_with_a_valid_turnstile_token_goes_through(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('contact_form');

        $this->contact([Turnstile::FIELD => 'ok'])->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        $this->assertSame(1, ContactSubmission::query()->count());
        $this->assertSame(1, $this->receiptsTo('victim@example.com'));
    }

    public function test_a_token_solved_on_another_form_is_rejected_by_contact(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('newsletter_signup');

        $this->contact([Turnstile::FIELD => 'replayed'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
    }

    public function test_contact_receipts_are_capped_per_address_but_submissions_still_reach_the_admins(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fromIp($i)->contact();
        }

        $this->assertSame(4, ContactSubmission::query()->count());
        $this->assertSame(1, $this->receiptsTo('victim@example.com'));
        $this->assertSame(4, $this->receiptsTo('admin@site.test'));
    }

    public function test_contact_receipts_have_a_site_wide_cap(): void
    {
        config(['spam.outbound_email.contact_receipt.global_max_per_hour' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->fromIp($i)->contact(['email' => "victim{$i}@example.com"]);
        }

        $receipts = array_sum(array_map(fn (int $i): int => $this->receiptsTo("victim{$i}@example.com"), range(0, 4)));
        $this->assertSame(2, $receipts);
        $this->assertSame(5, ContactSubmission::query()->count());
    }

    public function test_rate_limited_contact_requests_send_no_email(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->contact(['email' => "c{$i}@example.com"])->assertRedirect();
        }

        Mail::fake();
        $this->contact(['email' => 'blocked@example.com'])->assertStatus(429);

        Mail::assertNothingSent();
    }

    public function test_the_widget_is_shown_to_members_only_where_they_can_type_any_address(): void
    {
        $this->enableTurnstile();
        $member = User::factory()->create(['status' => 'active']);

        $this->get(route('contact.index'))->assertSee('data-action="contact_form"', false);
        // Contact (and the footer newsletter) let a member type any address.
        $this->actingAs($member)->get(route('contact.index'))
            ->assertSee('data-action="contact_form"', false)
            ->assertSee('data-action="newsletter_signup"', false);
        // Poetry/Prose always uses the member's account address.
        $this->actingAs($member)->get(route('poetry-prose.create'))->assertDontSee('data-action="poetry_prose_submission"', false);
    }

    public function test_a_signed_in_member_mailing_another_address_must_pass_turnstile(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('contact_form', success: false);
        $member = User::factory()->create(['status' => 'active', 'email' => 'member@example.com']);

        // A throwaway account must not unlock the forms for strangers' addresses.
        $this->actingAs($member)->contact([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');
        $this->actingAs($member)->from('/')->post(route('newsletter.subscribe'), [
            'email' => 'stranger@example.com',
            FormTimeTrap::FIELD => $this->formStartedToken(),
        ])->assertSessionHasErrors(NewsletterController::TURNSTILE_ERROR_KEY);
        $this->actingAs($member)->register(['email' => 'stranger2@example.com'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
        $this->assertSame(0, ContactSubmission::query()->count());
        $this->assertNull(User::query()->where('email', 'stranger2@example.com')->first());

        // Their own address needs no challenge (no Cloudflare call).
        Http::fake();
        $this->actingAs($member)->contact(['email' => 'Member@Example.com'])->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->assertSame(1, $this->receiptsTo('Member@Example.com'));
    }

    public function test_every_protected_form_renders_the_widget_with_its_controllers_action(): void
    {
        $this->enableTurnstile();

        foreach ([
            'contact.index' => 'contact_form',
            'poetry-prose.create' => 'poetry_prose_submission',
            'inspirational-resources.create' => 'resource_submission',
            'register.show' => 'registration',
        ] as $route => $action) {
            $html = $this->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('data-action="'.$action.'"', $html, $route);
            // The footer newsletter form is on the same page: one script tag only.
            $this->assertSame(1, substr_count($html, 'turnstile/v0/api.js'), $route);
            $this->assertStringNotContainsString('test-secret-key', $html, $route);
        }
    }

    // --- Poetry/Prose -----------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function poetry(array $overrides = []): TestResponse
    {
        return $this->post(route('poetry-prose.submit'), [
            'name' => 'Spammy Name',
            'email' => 'victim@example.com',
            'subject' => self::SPAM,
            'category' => 'Original Poetry',
            'theme' => 'Gratitude',
            'message' => 'A poem.',
            FormTimeTrap::FIELD => $this->formStartedToken(),
            ...$overrides,
        ]);
    }

    public function test_the_poetry_receipt_carries_no_visitor_typed_content_and_the_admin_alert_is_escaped(): void
    {
        $this->poetry(['subject' => '<i>Dawn</i> '.self::SPAM]);

        $receipt = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'))->sole();
        $body = $this->bodyOf($receipt).$receipt->subjectLine;
        $this->assertStringNotContainsString('PILLS', $body);
        $this->assertStringNotContainsString('Spammy Name', $body);

        $alert = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('admin@site.test'))->sole();
        $this->assertStringContainsString('&lt;i&gt;Dawn&lt;/i&gt;', (fn (): string => $this->htmlBody)->call($alert));
        $this->assertSame('<i>Dawn</i> '.self::SPAM, PoetryProseSubmission::query()->sole()->subject);
    }

    public function test_poetry_without_a_time_trap_token_is_silently_discarded(): void
    {
        $this->poetry([FormTimeTrap::FIELD => null])->assertSessionHas('status');

        Mail::assertNothingSent();
        $this->assertSame(0, PoetryProseSubmission::query()->count());
    }

    public function test_poetry_with_a_failed_turnstile_check_saves_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('poetry_prose_submission', success: false);

        $this->poetry([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
        $this->assertSame(0, PoetryProseSubmission::query()->count());
    }

    public function test_signed_in_members_are_not_challenged_on_poetry(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('poetry_prose_submission', success: false);
        $member = User::factory()->create(['status' => 'active', 'email' => 'member@example.com']);

        $this->actingAs($member)->poetry()->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $this->assertSame(1, PoetryProseSubmission::query()->count());
        // The receipt goes to the account address, never the typed one.
        $this->assertSame(1, $this->receiptsTo('member@example.com'));
        $this->assertSame(0, $this->receiptsTo('victim@example.com'));
    }

    public function test_poetry_receipts_are_capped_per_address_and_site_wide(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->fromIp($i)->poetry();
        }
        $this->assertSame(1, $this->receiptsTo('victim@example.com'));

        config(['spam.outbound_email.poetry_prose_receipt.global_max_per_hour' => 2]);
        for ($i = 10; $i < 14; $i++) {
            $this->fromIp($i)->poetry(['email' => "p{$i}@example.com"]);
        }

        $this->assertSame(1, $this->receiptsTo('p10@example.com'));
        $this->assertSame(0, $this->receiptsTo('p11@example.com') + $this->receiptsTo('p12@example.com') + $this->receiptsTo('p13@example.com'));
        $this->assertSame(7, PoetryProseSubmission::query()->count());
    }

    public function test_poetry_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->poetry(['email' => "r{$i}@example.com"]);
        }

        $this->poetry(['email' => 'blocked@example.com'])->assertStatus(429);
        $this->assertSame(0, $this->receiptsTo('blocked@example.com'));
    }

    // --- Inspirational Resources -----------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function resource(array $overrides = []): TestResponse
    {
        return $this->post(route('inspirational-resources.submit'), [
            'name' => 'Spammy Name',
            'email' => 'victim@example.com',
            'subject' => 'Cheap pills today',
            'category' => 'Books',
            'theme' => 'Gratitude',
            'message' => 'Something meaningful happened.',
            FormTimeTrap::FIELD => $this->formStartedToken(),
            ...$overrides,
        ]);
    }

    public function test_the_resource_receipt_carries_no_visitor_typed_content(): void
    {
        $this->resource();

        $receipt = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'))->sole();
        $body = $this->bodyOf($receipt).$receipt->subjectLine;
        $this->assertStringNotContainsString('Cheap pills', $body);
        $this->assertStringNotContainsString('Spammy Name', $body);
        $this->assertSame(1, ResourceSubmission::query()->count());
    }

    public function test_resource_with_a_failed_turnstile_check_saves_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('resource_submission', success: false);

        $this->resource([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
        $this->assertSame(0, ResourceSubmission::query()->count());
    }

    public function test_resource_receipts_are_capped_per_address(): void
    {
        $this->fromIp(1)->resource();
        $this->fromIp(2)->resource();

        $this->assertSame(1, $this->receiptsTo('victim@example.com'));
        $this->assertSame(2, ResourceSubmission::query()->count());
    }

    // --- Registration and verification resend ----------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function register(array $overrides = []): TestResponse
    {
        return $this->post(route('register.free'), [
            'name' => 'Jane Doe',
            'username' => 'jane_doe',
            'email' => 'jane@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            ...$overrides,
        ]);
    }

    public function test_registration_with_a_failed_turnstile_check_creates_no_account_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('registration', success: false);

        $this->register([Turnstile::FIELD => 'forged'])
            ->assertSessionHasErrors('turnstile')
            ->assertSessionMissing('_old_input.password');

        Mail::assertNothingSent();
        $this->assertNull(User::query()->where('email', 'jane@example.com')->first());
    }

    public function test_registration_with_a_valid_turnstile_token_works(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify('registration');

        $this->register([Turnstile::FIELD => 'ok'])->assertRedirect(route('register.free.thank-you'));

        $this->assertNotNull(User::query()->where('email', 'jane@example.com')->first());
        $this->assertSame(2, $this->receiptsTo('jane@example.com'));
    }

    public function test_a_registration_name_cannot_carry_links_into_the_welcome_email(): void
    {
        $this->register(['name' => 'Visit https://spam.example now'])->assertSessionHasErrors('name');
        $this->register(['name' => 'Visit www.spam.example'])->assertSessionHasErrors('name');

        Mail::assertNothingSent();
    }

    public function test_registration_email_has_a_site_wide_cap_but_the_account_is_still_created(): void
    {
        config(['spam.outbound_email.registration.global_max_per_hour' => 1]);

        $this->fromIp(1)->register();
        $this->fromIp(2)->register(['email' => 'second@example.com', 'username' => 'second_user']);

        $this->assertSame(2, $this->receiptsTo('jane@example.com'));
        $this->assertSame(0, $this->receiptsTo('second@example.com'));
        $this->assertSame(UserStatus::PendingVerification->value, User::query()->where('email', 'second@example.com')->sole()->status);
    }

    public function test_verification_resend_is_capped_per_address(): void
    {
        $user = User::factory()->unverified()->create(['status' => UserStatus::PendingVerification->value, 'email' => 'pending@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $this->fromIp($i)->post(route('verification.resend'), ['email' => $user->email])->assertSessionHas('resend_notice');
        }

        $this->assertSame(1, $this->receiptsTo('pending@example.com'));

        $this->travel(6)->minutes();
        $this->fromIp(9)->post(route('verification.resend'), ['email' => $user->email]);

        $this->assertSame(2, $this->receiptsTo('pending@example.com'));
    }
}
