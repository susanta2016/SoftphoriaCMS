<?php

namespace Tests\Feature\Spam;

use App\Enums\EmailRecipientType;
use App\Models\ContactSubmission;
use App\Models\EmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Spam\FormTimeTrap;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\Newsletter\SignsUpForNewsletter;
use Tests\Support\PassesFormTimeTrap;
use Tests\TestCase;

/**
 * - A failed delivery (SMTP/SES error) still uses up its slot: it can't be
 *   retried in a loop to get around the caps, and nothing retries it.
 * - The 2026_12_16 migration that makes the stored receipt templates
 *   generic on existing databases, and its rollback.
 */
class FailedDeliveryAndReceiptMigrationTest extends TestCase
{
    use PassesFormTimeTrap, RefreshDatabase, SignsUpForNewsletter;

    private const string MIGRATION = '2026_12_16_100000_make_public_form_receipt_templates_generic.php';

    /**
     * Every send attempt throws, as if SES/SMTP were down; counts attempts.
     */
    private function failingMailer(): \ArrayObject
    {
        $attempts = new \ArrayObject;

        $this->mock(TemplatedMailer::class, function ($mock) use ($attempts): void {
            $mock->shouldReceive('send')->andReturnUsing(function (string $key, EmailRecipientType $type, string $to) use ($attempts): void {
                $attempts[] = "{$key}:{$type->value}:{$to}";

                throw new RuntimeException('SES unavailable');
            });
        });

        return $attempts;
    }

    public function test_a_failed_newsletter_confirmation_send_is_not_retried_and_does_not_bypass_the_cooldown(): void
    {
        $attempts = $this->failingMailer();

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->signUp(['email' => 'victim@example.com'])
                ->assertRedirect(); // never a 500 for the visitor
        }

        $this->assertCount(1, $attempts);
        $this->assertSame('pending', NewsletterSubscriber::query()->sole()->status);
    }

    public function test_failed_sends_still_count_toward_the_site_wide_cap(): void
    {
        config(['newsletter.confirmation.global_max_per_hour' => 2]);
        $attempts = $this->failingMailer();

        for ($i = 0; $i < 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->signUp(['email' => "v{$i}@example.com"]);
        }

        $this->assertCount(2, $attempts);
    }

    public function test_a_failed_contact_receipt_still_saves_the_submission_and_is_not_retried(): void
    {
        $attempts = $this->failingMailer();

        foreach ([1, 2] as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->post(route('contact.submit'), [
                'name' => 'Jane',
                'email' => 'victim@example.com',
                'message' => 'Hello',
                FormTimeTrap::FIELD => $this->formStartedToken(),
            ])->assertRedirect();
        }

        $this->assertSame(2, ContactSubmission::query()->count());
        $receipts = array_filter($attempts->getArrayCopy(), fn (string $a): bool => str_starts_with($a, 'contact_form_submitted:user:'));
        $this->assertCount(1, $receipts);
    }

    // --- Migration --------------------------------------------------------

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function userRow(string $key): EmailTemplate
    {
        return EmailTemplate::query()->where('notification_key', $key)->where('recipient_type', 'user')->sole();
    }

    public function test_the_migration_replaces_receipts_that_echo_visitor_input_and_can_be_rolled_back(): void
    {
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);

        // As on production: receipts still built around the visitor's input.
        $legacy = [
            'contact_form_submitted' => ['Thanks {{name}}', 'Hi {{name}}, you wrote: "{{message}}"', null],
            'poetry_prose_submission_pending' => ['We got "{{subject}}"', 'Hi {{submitter_name}}', 'Hi {{submitter_name}}'],
        ];
        foreach ($legacy as $key => [$subject, $html, $text]) {
            $this->userRow($key)->forceFill(['subject' => $subject, 'html_body' => $html, 'text_body' => $text, 'available_variables' => ['old']])->save();
        }
        // An admin already wrote a safe custom receipt: only the variable
        // list may change, never the copy.
        $this->userRow('inspirational_resource_pending')->forceFill(['subject' => 'Custom {{site_name}}', 'html_body' => 'Our own words.', 'text_body' => null, 'is_enabled' => false])->save();
        $adminBefore = EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'admin')->sole()->toArray();

        $this->migration()->up();

        $contact = $this->userRow('contact_form_submitted');
        $this->assertStringNotContainsString('{{message}}', $contact->html_body);
        $this->assertStringNotContainsString('{{name}}', $contact->html_body.$contact->subject.$contact->text_body);
        $this->assertStringContainsString("We've received your message", $contact->html_body);
        $this->assertSame(['site_name'], $contact->available_variables);
        $this->assertStringNotContainsString('{{submitter_name}}', $this->userRow('poetry_prose_submission_pending')->html_body);

        $custom = $this->userRow('inspirational_resource_pending');
        $this->assertSame('Our own words.', $custom->html_body);
        $this->assertFalse($custom->is_enabled);
        $this->assertSame(['site_name'], $custom->available_variables);

        $this->assertSame($adminBefore['html_body'], EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'admin')->sole()->html_body);
        Storage::disk('local')->assertExists('email-template-backups/2026_12_16_public_form_receipts.json');

        $this->migration()->down();

        $restored = $this->userRow('contact_form_submitted');
        $this->assertSame('Hi {{name}}, you wrote: "{{message}}"', $restored->html_body);
        $this->assertSame('Thanks {{name}}', $restored->subject);
        $this->assertSame(['old'], $restored->available_variables);
    }

    public function test_running_the_migration_twice_keeps_the_original_backup_for_rollback(): void
    {
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);
        $this->userRow('contact_form_submitted')->forceFill(['html_body' => 'Original {{message}}'])->save();
        $unrelatedBefore = EmailTemplate::query()->whereNotIn('notification_key', ['contact_form_submitted', 'poetry_prose_submission_pending', 'inspirational_resource_pending'])
            ->orderBy('id')->get(['id', 'subject', 'html_body', 'text_body', 'available_variables'])->toArray();
        $submissions = ContactSubmission::query()->count();

        $this->migration()->up();
        $this->migration()->up(); // second run: rows already generic

        $this->assertStringNotContainsString('{{message}}', $this->userRow('contact_form_submitted')->html_body);
        $this->assertSame($unrelatedBefore, EmailTemplate::query()->whereNotIn('notification_key', ['contact_form_submitted', 'poetry_prose_submission_pending', 'inspirational_resource_pending'])
            ->orderBy('id')->get(['id', 'subject', 'html_body', 'text_body', 'available_variables'])->toArray());
        $this->assertSame($submissions, ContactSubmission::query()->count());

        $this->migration()->down();

        $this->assertSame('Original {{message}}', $this->userRow('contact_form_submitted')->html_body);
    }

    public function test_the_migration_is_a_no_op_without_receipt_rows(): void
    {
        Storage::fake('local');

        $this->migration()->up();

        Storage::disk('local')->assertMissing('email-template-backups/2026_12_16_public_form_receipts.json');
        $this->assertSame(0, EmailTemplate::query()->count());
    }

    public function test_a_fresh_seed_already_has_generic_receipts(): void
    {
        $this->seed(EmailTemplateSeeder::class);

        foreach (['contact_form_submitted', 'poetry_prose_submission_pending', 'inspirational_resource_pending'] as $key) {
            $row = $this->userRow($key);
            $this->assertDoesNotMatchRegularExpression('/\{\{\s*(?!site_name\s*\}\})[a-z_]+\s*\}\}/', $row->subject.$row->html_body.$row->text_body, $key);
            $this->assertSame(['site_name'], $row->available_variables, $key);
        }

        $this->assertSame(['name', 'email', 'phone', 'message', 'site_name'],
            EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', 'admin')->sole()->available_variables);
    }
}
