<?php

namespace App\Shared\Support\Editorial;

use Illuminate\Database\Eloquent\Model;

/**
 * Draft → Editorial review → Approved → Published.
 *
 * With "Require approval before publishing" on (Content → Content Review),
 * a page, blog post or tool can only become Published or Scheduled from
 * Approved — or when it has been public before (Published, Scheduled,
 * Unpublished, Archived), so existing content and re-publishing keep
 * working. With it off, the extra states are available but optional.
 */
class EditorialWorkflow
{
    /** States from which publishing is allowed while approval is required. */
    public const PUBLISHABLE_FROM = ['approved', 'published', 'scheduled', 'unpublished', 'archived'];

    /** States that make content public now or later. */
    public const PUBLIC_STATES = ['published', 'scheduled'];

    public const BLOCKED_MESSAGE = 'Approval is required before publishing: move this to "Editorial review", then "Approved", and save before publishing it.';

    public function __construct(private readonly EditorialSettings $settings) {}

    public function requiresApproval(): bool
    {
        return (bool) $this->settings->get('require_approval');
    }

    /**
     * May $model (in its saved state) be moved to $targetStatus?
     */
    public function allows(?Model $model, string $targetStatus): bool
    {
        if (! in_array($targetStatus, self::PUBLIC_STATES, true) || ! $this->requiresApproval()) {
            return true;
        }

        $current = $model?->exists ? $model->getRawOriginal('status') : null;

        return in_array($current, self::PUBLISHABLE_FROM, true);
    }
}
