<?php

namespace Tests\Feature\Spam;

use App\Enums\UserStatus;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\NewsletterController;
use App\Models\ContactRequest;
use App\Models\EmailTemplate;
use App\Models\Role;
use App\Models\User;
use App\Shared\Mail\TemplatedNotificationMail;
use App\Shared\Support\Features\Features;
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
 * hardening, ported from the allthethingslight.com SES remediation):
 * Contact Us (page form, widget and popup share one endpoint),
 * registration and verification resend. Covers server-side Turnstile, the
 * anti-relay contact receipt (no visitor-typed content), and per-address
 * and site-wide caps (OutboundEmailLimiter). Newsletter: see
 * tests/Feature/Newsletter/NewsletterAbuseProtectionTest.
 */
class PublicFormEmailAbuseTest extends TestCase
{
    use FakesTurnstile;
    use PassesFormTimeTrap;
    use RefreshDatabase;

    private const string SPAM = 'BUY CHEAP PILLS at pills dot example';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seed(EmailTemplateSeeder::class);

        $admin = User::factory()->create(['status' => UserStatus::Active->value, 'email' => 'admin@site.test']);
        $admin->roles()->attach(Role::query()->firstOrCreate(['slug' => Role::ADMIN_SLUG], ['name' => 'Administrator']));
    }

    /** Subject + HTML + plain-text parts of a sent email. */
    private function contentOf(TemplatedNotificationMail $mail): string
    {
        return $mail->subjectLine."\n".(fn (): string => $this->htmlBody."\n".$this->textBody)->call($mail);
    }

    private function sentTo(string $email): int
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
    private function contact(array $overrides = [], bool $json = false): TestResponse
    {
        $data = [
            'name' => 'Spammy Name',
            'email' => 'victim@example.com',
            'subject' => 'Hello',
            'message' => self::SPAM.' <b>now</b>',
            FormTimeTrap::FIELD => $this->formStartedToken(),
            ...$overrides,
        ];

        return $json ? $this->postJson(route('contact.submit'), $data) : $this->post(route('contact.submit'), $data);
    }

    public function test_the_contact_receipt_carries_no_visitor_typed_content(): void
    {
        $this->contact();

        $receipts = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'));
        $this->assertCount(1, $receipts);
        $receipt = $this->contentOf($receipts->first());

        $this->assertStringNotContainsString('PILLS', $receipt);
        $this->assertStringNotContainsString('Spammy Name', $receipt);
        $this->assertStringContainsString('received your message', $receipt);
    }

    public function test_the_admin_alert_still_carries_the_full_escaped_message(): void
    {
        $this->contact();

        $this->assertStringContainsString('<b>now</b>', ContactRequest::query()->sole()->message);

        $alert = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('admin@site.test'))->sole();
        $html = (fn (): string => $this->htmlBody)->call($alert);

        $this->assertStringContainsString('PILLS', $html);
        $this->assertStringContainsString('&lt;b&gt;now&lt;/b&gt;', $html);
    }

    public function test_an_admin_edited_receipt_that_still_uses_message_cannot_echo_it(): void
    {
        EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'user')
            ->update(['subject' => 'Re: {{subject}}', 'html_body' => 'Hi {{name}}, you wrote: {{message}}', 'text_body' => 'Hi {{name}}, you wrote: {{message}}']);

        $this->contact();

        $receipt = Mail::sent(TemplatedNotificationMail::class, fn (TemplatedNotificationMail $mail): bool => $mail->hasTo('victim@example.com'))->sole();
        $this->assertStringNotContainsString('PILLS', $this->contentOf($receipt));
        $this->assertStringNotContainsString('Spammy Name', $this->contentOf($receipt));
    }

    public function test_the_receipt_template_offers_only_site_name_in_the_editor(): void
    {
        $this->assertSame(['site_name'], EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'user')->sole()->available_variables);
        $this->assertContains('message', EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'admin')->sole()->available_variables);
    }

    public function test_contact_with_a_failed_turnstile_check_saves_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(ContactController::TURNSTILE_ACTION, success: false);

        $this->contact([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_the_json_widget_and_popup_get_a_turnstile_field_error(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(ContactController::TURNSTILE_ACTION, success: false);

        $this->contact([Turnstile::FIELD => 'forged'], json: true)
            ->assertStatus(422)
            ->assertJsonPath('errors.turnstile.0', Turnstile::FAILURE_MESSAGE);

        Mail::assertNothingSent();
        $this->assertSame(0, ContactRequest::query()->count());
    }

    public function test_contact_with_a_valid_turnstile_token_goes_through(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(ContactController::TURNSTILE_ACTION);

        $this->contact([Turnstile::FIELD => 'ok'], json: true)->assertOk();

        Http::assertSentCount(1);
        $this->assertSame(1, ContactRequest::query()->count());
        $this->assertSame(1, $this->sentTo('victim@example.com'));
    }

    public function test_a_token_solved_on_another_form_is_rejected_by_contact(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(NewsletterController::TURNSTILE_ACTION);

        $this->contact([Turnstile::FIELD => 'replayed'])->assertSessionHasErrors('turnstile');

        Mail::assertNothingSent();
    }

    public function test_bot_traps_run_before_turnstile(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(ContactController::TURNSTILE_ACTION);

        $this->contact(['hp_website' => 'x', Turnstile::FIELD => 'ok']);

        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_a_signed_in_member_writing_from_their_own_address_is_not_challenged(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(ContactController::TURNSTILE_ACTION, success: false);
        $member = User::factory()->create(['status' => UserStatus::Active->value, 'email' => 'member@example.com']);

        $this->actingAs($member)->contact(['email' => 'member@example.com'])->assertSessionHasNoErrors();
        Http::assertNothingSent();

        // ...but a different address must pass the check.
        $this->actingAs($member)->contact(['email' => 'stranger@example.com'])->assertSessionHasErrors('turnstile');
    }

    public function test_contact_receipts_are_capped_per_address_but_submissions_still_reach_the_admins(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->fromIp($i)->contact();
        }

        $this->assertSame(4, ContactRequest::query()->count());
        $this->assertSame(1, $this->sentTo('victim@example.com'));
        $this->assertSame(4, $this->sentTo('admin@site.test'));
    }

    public function test_contact_receipts_have_a_site_wide_cap(): void
    {
        config(['spam.outbound_email.contact_receipt.global_max_per_hour' => 2]);

        for ($i = 0; $i < 5; $i++) {
            $this->fromIp($i)->contact(['email' => "victim{$i}@example.com"]);
        }

        $receipts = array_sum(array_map(fn (int $i): int => $this->sentTo("victim{$i}@example.com"), range(0, 4)));
        $this->assertSame(2, $receipts);
        $this->assertSame(5, ContactRequest::query()->count());
    }

    public function test_every_protected_form_renders_its_placeholder_only_when_enabled(): void
    {
        $this->assertStringNotContainsString('data-turnstile', $this->get(route('contact.index'))->getContent());

        $this->enableTurnstile();

        $contact = $this->get(route('contact.index'))->getContent();
        // The /contact page shows only its own form (no widget or popup there).
        $this->assertSame(1, substr_count($contact, 'data-action="'.ContactController::TURNSTILE_ACTION.'"'));

        // Any other page: the side widget and the popup.
        app(Features::class)->set('contact_widget', true);
        app(Features::class)->set('contact_popup', true);
        $register = $this->get(route('register'))->getContent();
        $this->assertStringContainsString('data-action="'.RegisteredUserController::TURNSTILE_ACTION.'"', $register);
        $this->assertSame(2, substr_count($register, 'data-action="'.ContactController::TURNSTILE_ACTION.'"'));
        $this->assertStringNotContainsString('test-secret-key', $register);
    }

    // --- Registration and verification resend ----------------------------

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function register(array $overrides = []): TestResponse
    {
        return $this->post(route('register.store'), [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            ...$overrides,
        ]);
    }

    public function test_registration_with_a_failed_turnstile_check_creates_no_account_and_sends_nothing(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(RegisteredUserController::TURNSTILE_ACTION, success: false);

        $this->register([Turnstile::FIELD => 'forged'])->assertSessionHasErrors('turnstile');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        Mail::assertNothingSent();
    }

    public function test_registration_with_a_valid_turnstile_token_works(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(RegisteredUserController::TURNSTILE_ACTION);

        $this->register([Turnstile::FIELD => 'ok'])->assertRedirect(route('register.thank-you'));

        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);
        $this->assertSame(2, $this->sentTo('new@example.com'));
    }

    public function test_a_registration_name_cannot_carry_links_into_the_emails(): void
    {
        $this->register(['name' => 'Visit https://spam.example now'])->assertSessionHasErrors('name');
        $this->register(['name' => 'Visit www.spam.example'])->assertSessionHasErrors('name');
        $this->register(['name' => '<b>Bold</b>'])->assertSessionHasErrors('name');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_registration_email_has_a_site_wide_cap_but_the_account_is_still_created(): void
    {
        config(['spam.outbound_email.registration.global_max_per_hour' => 1]);

        $this->fromIp(1)->register();
        $this->fromIp(2)->register(['email' => 'second@example.com']);

        $this->assertDatabaseHas('users', ['email' => 'second@example.com']);
        $this->assertSame(2, $this->sentTo('new@example.com'));
        $this->assertSame(0, $this->sentTo('second@example.com'));
        // The admins still hear about both.
        $this->assertSame(2, $this->sentTo('admin@site.test'));
    }

    public function test_verification_resend_is_capped_per_address(): void
    {
        $user = User::factory()->create(['status' => UserStatus::PendingVerification->value, 'email' => 'pending@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $this->fromIp($i)->post(route('verification.resend'), ['email' => $user->email])->assertSessionHas('status');
        }

        // One per 5-minute cooldown.
        $this->assertSame(1, $this->sentTo('pending@example.com'));

        $this->travel(6)->minutes();
        $this->fromIp(9)->post(route('verification.resend'), ['email' => $user->email]);

        $this->assertSame(2, $this->sentTo('pending@example.com'));
    }
}
