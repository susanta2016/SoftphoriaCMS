<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Anti-relay (December 2026): the three receipts a public form sends to the
 * address the visitor typed in no longer receive any visitor-typed values
 * (see SubmitContactFormAction, CreatePoetryProseSubmissionAction,
 * CreateResourceSubmissionAction). Existing rows were seeded with — and may
 * have been edited around — {{message}}, {{name}}, {{submitter_name}},
 * {{subject}}; left alone, those tokens would now show literally.
 *
 * For each of these USER-recipient rows only:
 * - available_variables becomes ['site_name'] (what the editor lists);
 * - if subject/html_body/text_body reference any token other than
 *   {{site_name}}, the row's copy is replaced with the new generic default
 *   from config/email_templates.php. Rows already free of such tokens
 *   (e.g. an admin already wrote a generic receipt) are not touched.
 * The previous values of every changed row are saved first to
 * storage/app/private/email-template-backups/ and down() restores them.
 * is_enabled and the admin-recipient rows are never changed.
 */
return new class extends Migration
{
    private const array TEMPLATES = [
        'contact_form_submitted',
        'poetry_prose_submission_pending',
        'inspirational_resource_pending',
    ];

    private const string BACKUP = 'email-template-backups/2026_12_16_public_form_receipts.json';

    public function up(): void
    {
        if (! Schema::hasTable('email_templates')) {
            return;
        }

        $backup = [];
        $updates = [];

        foreach (self::TEMPLATES as $key) {
            $row = DB::table('email_templates')->where('notification_key', $key)->where('recipient_type', 'user')->first();

            if ($row === null) {
                continue;
            }

            $backup[] = (array) $row;
            $changes = ['available_variables' => json_encode(['site_name']), 'updated_at' => now()];

            if ($this->usesVisitorTokens($row->subject, $row->html_body, $row->text_body)) {
                $changes += [
                    'subject' => $this->default($key, 'default_subject'),
                    'html_body' => $this->default($key, 'default_html_body'),
                    'text_body' => $this->default($key, 'default_text_body'),
                ];
            }

            $updates[$row->id] = $changes;
        }

        if ($updates === []) {
            return;
        }

        // Backup FIRST, so a failed write changes nothing. Never overwrite an
        // existing backup: on a second run the rows are already generic and
        // replacing the file would lose the originals down() needs.
        $disk = Storage::disk('local');

        if (! $disk->exists(self::BACKUP)) {
            if (! $disk->put(self::BACKUP, (string) json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
                throw new RuntimeException('Could not write the email template backup; nothing was changed.');
            }
        }

        DB::transaction(function () use ($updates): void {
            foreach ($updates as $id => $changes) {
                DB::table('email_templates')->where('id', $id)->update($changes);
            }
        });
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

    private function default(string $key, string $field): ?string
    {
        $value = config("email_templates.{$key}.{$field}");

        return is_array($value) ? ($value['user'] ?? null) : $value;
    }
};
