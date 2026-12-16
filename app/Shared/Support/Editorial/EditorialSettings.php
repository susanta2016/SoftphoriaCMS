<?php

namespace App\Shared\Support\Editorial;

use App\Shared\Support\Settings\DefaultedSettings;

/**
 * Content → Content Review settings, stored in the `settings` table under
 * group "editorial".
 */
class EditorialSettings extends DefaultedSettings
{
    public const GROUP = 'editorial';

    /**
     * key => [default, storage type]
     */
    public const FIELDS = [
        // When on, content that has never been published can only be
        // published (or scheduled) after it has been moved to Approved.
        'require_approval' => [false, 'boolean'],
        // A published item counts as "due for review" after this many months.
        'review_interval_months' => [12, 'integer'],
    ];
}
