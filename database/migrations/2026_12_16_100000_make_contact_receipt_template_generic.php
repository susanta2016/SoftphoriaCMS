<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Anti-relay (December 2026): the Contact Us receipt sent to the address
 * the visitor typed in no longer receives any visitor-typed values (see
 * SubmitContactRequestAction::notifySubmitter()). An admin may have edited
 * that row to use {{name}}, {{message}}, {{subject}}, …; left alone, those
 * tokens would now show literally.
 *
 * For the contact_form_submitted USER row only:
 * - available_variables becomes ['site_name'] (what the editor lists);
 * - if subject/html_body/text_body reference any token other than
 *   {{site_name}}, the row's copy is replaced with the new generic default
 *   from config/email_templates.php. A row already free of such tokens
 *   (e.g. the never-edited seeded placeholder) is not rewritten here —
 *   EmailTemplateSeeder upgrades a never-edited one.
 * The previous values are saved first to
 * storage/app/private/email-template-backups/ and down() restores them.
 * is_enabled and the admin row are never changed.
 */
return new class extends Migration
{
    private const string KEY = 'contact_form_submitted';

    private const string BACKUP = 'email-template-backups/2026_12_16_contact_receipt.json';

    public function up(): void
    {
        if (! Schema::hasTable('email_templates')) {
            return;
        }

        $row = DB::table('email_templates')->where('notification_key', self::KEY)->where('recipient_type', 'user')->first();

        if ($row === null) {
            return;
        }

        $changes = ['available_variables' => json_encode(['site_name']), 'updated_at' => now()];

        if ($this->usesVisitorTokens($row->subject, $row->html_body, $row->text_body)) {
            $changes += [
                'subject' => $this->default('default_subject'),
                'html_body' => $this->default('default_html_body'),
                'text_body' => $this->default('default_text_body'),
            ];
        }

        // Backup FIRST, so a failed write changes nothing. Never overwrite an
        // existing backup: on a second run the row is already generic and
        // replacing the file would lose the original down() needs.
        $disk = Storage::disk('local');

        if (! $disk->exists(self::BACKUP)) {
            if (! $disk->put(self::BACKUP, (string) json_encode([(array) $row], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
                throw new RuntimeException('Could not write the email template backup; nothing was changed.');
            }
        }

        DB::table('email_templates')->where('id', $row->id)->update($changes);
    }

    public function down(): void
    {
        if (! Storage::disk('local')->exists(self::BACKUP)) {
            return;
        }

        foreach ((array) json_decode((string) Storage::disk('local')->get(self::BACKUP), true) as $row) {
            DB::table('email_templates')->where('id', $row['id'])->update([
                'subject' => $row['subject'],
                'html_body' => $row['html_body'],
                'text_body' => $row['text_body'],
                'available_variables' => $row['available_variables'],
                'updated_at' => now(),
            ]);
        }
    }

    private function usesVisitorTokens(?string ...$parts): bool
    {
        foreach ($parts as $part) {
            if ($part !== null && preg_match('/\{\{\s*(?!site_name\s*\}\})[A-Za-z0-9_]+\s*\}\}/', $part)) {
                return true;
            }
        }

        return false;
    }

    private function default(string $field): ?string
    {
        $value = config('email_templates.'.self::KEY.".{$field}");

        return is_array($value) ? ($value['user'] ?? null) : $value;
    }
};
