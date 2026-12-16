<?php

namespace App\Modules\InspirationalResources\Actions;

use App\Enums\EmailRecipientType;
use App\Models\Role;
use App\Models\User;
use App\Modules\InspirationalResources\Models\ResourceSubmission;
use App\Shared\Services\Notifications\TemplatedMailer;
use App\Shared\Support\Spam\OutboundEmailLimiter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The public "Inspirational Resources" form handler. Guest-friendly
 * (`user_id` is nullable — same as Order's guest-checkout precedent);
 * redirects back to the submission form with a generic thank-you message,
 * matching this codebase's other public forms — the new submission isn't
 * publicly visible yet regardless (see ResourceSubmission's Approved-only
 * public listing/detail pages), so there's nothing to send the submitter
 * on to.
 *
 * No existing "who is the admin" resolution exists anywhere in this
 * codebase (no admin-notification-email setting, no prior Admin-recipient
 * send) — rather than inventing a new settings key, this notifies every
 * user holding the `admin` role, fully derivable from data that already
 * exists.
 */
class CreateResourceSubmissionAction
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
    public function handle(array $data, ?User $submitter, ?string $ipAddress = null, ?string $userAgent = null): ResourceSubmission
    {
        $submission = new ResourceSubmission;
        $submission->fill($data);
        $submission->user_id = $submitter?->getKey();
        $submission->ip_address = $ipAddress;
        $submission->user_agent = $userAgent !== null ? mb_substr($userAgent, 0, 512) : null;
        // Generated once here, never user-supplied — this is what an
        // Approved submission's public detail page URL uses (see
        // ResourceSubmission::sitemapEntries() / routes/web.php's
        // inspirational-resources.show).
        $submission->slug = ResourceSubmission::uniqueSlug($submission->subject ?: $submission->name);
        $submission->save();

        $this->notifyAdmins($submission);
        $this->notifySubmitter($submission);

        return $submission;
    }

    private function notifyAdmins(ResourceSubmission $submission): void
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
                $this->mailer->send('inspirational_resource_submitted', EmailRecipientType::Admin, $admin->email, $html, $plain);
            } catch (Throwable $exception) {
                Log::warning('Inspirational resource submission admin notification failed to send', [
                    'submission_id' => $submission->id,
                    'admin_id' => $admin->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * Sent to the submitter in addition to notifyAdmins() above, never
     * instead of it — deliberately says "pending review", never
     * "published"; ApproveResourceSubmissionAction is the only place that
     * ever sends a "published" email, and only once Approved.
     */
    private function notifySubmitter(ResourceSubmission $submission): void
    {
        // Goes to a typed-in address: capped (config/spam.php 'resource_receipt') and
        // carries no visitor-typed content (no name, no subject), so it
        // can't be used to relay text to a stranger.
        if (! $this->limiter->allow('resource_receipt', $submission->email)) {
            return;
        }

        try {
            $this->mailer->send('inspirational_resource_pending', EmailRecipientType::User, $submission->email);
        } catch (Throwable $exception) {
            Log::warning('Inspirational resource submission acknowledgement email failed to send', [
                'submission_id' => $submission->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
