<?php

namespace App\Actions\Contact;

use App\Enums\EmailRecipientType;
use App\Models\ContactSubmission;
use App\Models\Role;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Spam\OutboundEmailLimiter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The public Contact Us form's only entry point (docs/ARCHITECTURE.md
 * §16.5/§16.7 — every module sends email through TemplatedMailer, never a
 * bespoke Mailable). Sends the "contact_form_submitted" Email Template to
 * both the submitter (a receipt/acknowledgement) and every admin-role user
 * — mirrors CreateResourceSubmissionAction's exact admin-resolution
 * pattern (no admin-notification-email setting exists anywhere in this
 * codebase; every `admin`-role user is notified instead). A broken SMTP
 * config must never turn a successful submission into a 500 for the
 * visitor — the submission row is always saved first.
 *
 * Anti-relay (December 2026): the submitter receipt goes to an address
 * anyone can type, so it carries NO visitor-typed content at all — not the
 * message, not even the name. Only {{site_name}} is supplied; a template
 * that still references {{message}}/{{name}} shows the literal token, it
 * can never echo what was typed. The receipt is also capped per address
 * and site-wide (config/spam.php `contact_receipt`); a capped receipt is
 * skipped but the submission is still saved and the admins still notified.
 * The full message lives on in the saved submission and the admin alert,
 * where it is HTML-escaped.
 */
class SubmitContactFormAction
{
    public function __construct(
        private readonly TemplatedMailer $mailer,
        private readonly OutboundEmailLimiter $limiter,
    ) {}

    /**
     * $ipAddress/$userAgent record the submission's source so spam that
     * still gets through can be recognised in the admin panel.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?string $ipAddress = null, ?string $userAgent = null): ContactSubmission
    {
        $submission = ContactSubmission::query()->create([
            ...$data,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
        ]);

        $this->notifySubmitter($submission);
        $this->notifyAdmins($submission);

        return $submission;
    }

    private function notifySubmitter(ContactSubmission $submission): void
    {
        if (! $this->limiter->allow('contact_receipt', $submission->email)) {
            return;
        }

        try {
            // Deliberately no variables: see the class docblock.
            $this->mailer->send('contact_form_submitted', EmailRecipientType::User, $submission->email);
        } catch (Throwable $exception) {
            Log::warning('Contact form submitter receipt email failed to send', [
                'submission_id' => $submission->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function notifyAdmins(ContactSubmission $submission): void
    {
        $adminRole = Role::query()->where('slug', 'admin')->first();

        if ($adminRole === null) {
            return;
        }

        $plain = [
            'name' => (string) $submission->name,
            'email' => (string) $submission->email,
            'phone' => (string) ($submission->phone ?? ''),
            'message' => (string) $submission->message,
        ];
        // Visitor-typed text is escaped for the HTML part; the subject and
        // plain-text part get the raw values.
        $html = array_map(fn (string $value): string => e($value), $plain);

        foreach ($adminRole->users as $admin) {
            try {
                $this->mailer->send('contact_form_submitted', EmailRecipientType::Admin, $admin->email, $html, $plain);
            } catch (Throwable $exception) {
                Log::warning('Contact form admin notification failed to send', [
                    'submission_id' => $submission->id,
                    'admin_id' => $admin->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }
}
