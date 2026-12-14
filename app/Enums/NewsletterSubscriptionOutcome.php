<?php

namespace App\Enums;

/**
 * What SubscribeToNewsletterAction actually did with a signup submission.
 * Internal only: NewsletterController deliberately shows every outcome the
 * same generic message, so the form can't be used to find out whether an
 * address is subscribed, suppressed, bounced or complained.
 */
enum NewsletterSubscriptionOutcome
{
    case ConfirmationSent;
    // A pending address asked again too soon or too often — the link
    // already emailed stays valid, no new email is sent.
    case ConfirmationThrottled;
    case AlreadySubscribed;
    case Suppressed;
}
