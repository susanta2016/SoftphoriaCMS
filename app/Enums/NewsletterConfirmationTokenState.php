<?php

namespace App\Enums;

/**
 * What the GET confirmation page found for a token — see
 * App\Actions\Newsletter\ConfirmNewsletterSubscriptionAction::inspect().
 * A consumed (already used) token is indistinguishable from an invalid one
 * by design: its hash is cleared on use.
 */
enum NewsletterConfirmationTokenState
{
    case Valid;
    case Expired;
    case Invalid;
}
