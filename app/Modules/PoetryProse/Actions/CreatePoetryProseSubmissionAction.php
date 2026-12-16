<?php

namespace App\Modules\PoetryProse\Actions;

use App\Enums\EmailRecipientType;
use App\Models\Role;
use App\Models\User;
use App\Modules\PoetryProse\Models\PoetryProseSubmission;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Spam\OutboundEmailLimiter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The public Poetry/Prose "Submit Your Writing" form handler — same shape
 * as Inspirational Resources' CreateResourceSubmissionAction: guest-
 * friendly (user_id nullable), notifies every `admin`-role user, and sends
 * the submitter a "received, pending review" acknowledgement. Mail
 * failures are logged, never surfaced — the submission itself is already
 * saved.
 */
class CreatePoetryProseSubmissionAction
{
    public function __construct(
        private readonly TemplatedMailer $mailer,
        private readonly OutboundEmailLimiter $limiter,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?User $submitter): PoetryProseSubmission
    {
        $submission = new PoetryProseSubmission;
        $submission->fill($data);
        $submission->user_id = $submitter?->getKey();
        $submission->save();

        $this->notifyAdmins($submission);
        $this->notifySubmitter($submission);

        return $submission;
    }

    private function notifyAdmins(PoetryProseSubmission $submission): void
    {
        $adminRole = Role::query()->where('slug', 'admin')->first();

        if ($adminRole === null) {
            return;
        }

        $plain = [
            'submitter_name' => (string) $submission->name,
            'submitter_email' => (string) $submission->email,
            'subject' => (string) ($submission->subject ?? ''),
            'category' => (string) $submission->category,
        ];
        // Visitor-typed text: escaped for the HTML part, raw for the
        // subject and plain-text part.
        $html = array_map(fn (string $value): string => e($value), $plain);

        foreach ($adminRole->users as $admin) {
            try {
                $this->mailer->send('poetry_prose_submitted', EmailRecipientType::Admin, $admin->email, $html, $plain);
            } catch (Throwable $exception) {
                Log::warning('Poetry/Prose submission admin notification failed to send', [
                    'submission_id' => $submission->id,
                    'admin_id' => $admin->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function notifySubmitter(PoetryProseSubmission $submission): void
    {
        // Goes to a typed-in address: capped (config/spam.php 'poetry_prose_receipt') and
        // carries no visitor-typed content (no name, no subject), so it
        // can't be used to relay text to a stranger.
        if (! $this->limiter->allow('poetry_prose_receipt', $submission->email)) {
            return;
        }

        try {
            $this->mailer->send('poetry_prose_submission_pending', EmailRecipientType::User, $submission->email);
        } catch (Throwable $exception) {
            Log::warning('Poetry/Prose submission acknowledgement email failed to send', [
                'submission_id' => $submission->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
