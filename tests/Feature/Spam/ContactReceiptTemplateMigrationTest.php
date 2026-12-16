<?php

namespace Tests\Feature\Spam;

use App\Models\EmailTemplate;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 2026_12_16_100000_make_contact_receipt_template_generic: an admin-edited
 * Contact Us receipt that still uses visitor-typed tokens is replaced with
 * the generic default (backed up first, restorable by down()); everything
 * else is left alone.
 */
class ContactReceiptTemplateMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = '2026_12_16_100000_make_contact_receipt_template_generic.php';

    private const string BACKUP = 'email-template-backups/2026_12_16_contact_receipt.json';

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function row(string $recipient): EmailTemplate
    {
        return EmailTemplate::query()->where('notification_key', 'contact_form_submitted')->where('recipient_type', $recipient)->sole();
    }

    public function test_a_receipt_that_echoes_visitor_input_is_replaced_and_can_be_rolled_back(): void
    {
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);

        $this->row('user')->forceFill([
            'subject' => 'Thanks {{name}}',
            'html_body' => '<p>You wrote: {{message}}</p>',
            'text_body' => 'You wrote: {{message}}',
            'available_variables' => ['name', 'message', 'site_name'],
            'is_enabled' => false,
        ])->save();
        $admin = $this->row('admin')->only(['subject', 'html_body', 'text_body', 'available_variables']);

        $this->migration()->up();

        $user = $this->row('user');
        $this->assertSame('{{site_name}} — We Received Your Message', $user->subject);
        $this->assertStringNotContainsString('{{message}}', $user->html_body.$user->text_body);
        $this->assertSame(['site_name'], $user->available_variables);
        $this->assertFalse((bool) $user->is_enabled, 'is_enabled is never changed');
        $this->assertSame($admin, $this->row('admin')->only(['subject', 'html_body', 'text_body', 'available_variables']));
        Storage::disk('local')->assertExists(self::BACKUP);

        $this->migration()->down();

        $this->assertSame('Thanks {{name}}', $this->row('user')->subject);
        $this->assertSame('You wrote: {{message}}', $this->row('user')->text_body);
    }

    public function test_an_already_generic_admin_edit_keeps_its_wording(): void
    {
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);
        $this->row('user')->forceFill(['subject' => 'Got it — {{site_name}}', 'html_body' => '<p>Our own words.</p>', 'text_body' => null])->save();

        $this->migration()->up();

        $this->assertSame('Got it — {{site_name}}', $this->row('user')->subject);
        $this->assertSame('<p>Our own words.</p>', $this->row('user')->html_body);
    }

    public function test_running_twice_keeps_the_original_backup(): void
    {
        Storage::fake('local');
        $this->seed(EmailTemplateSeeder::class);
        $this->row('user')->forceFill(['html_body' => 'Hi {{name}}'])->save();

        $this->migration()->up();
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame('Hi {{name}}', $this->row('user')->html_body);
    }

    public function test_it_is_a_no_op_without_the_row(): void
    {
        Storage::fake('local');

        $this->migration()->up();

        Storage::disk('local')->assertMissing(self::BACKUP);
    }
}
