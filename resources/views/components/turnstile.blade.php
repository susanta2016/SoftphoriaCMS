@props([
    // Must match the action the controller passes to Turnstile::passes().
    'action',
    // Validation-error key this form's controller uses for a failed check
    // (pages carry several protected forms, e.g. contact + footer newsletter).
    'errorKey' => 'turnstile',
    // false on forms where a signed-in member can still type any address
    // (newsletter, contact) — the server then requires the check for them
    // too unless the address is their own.
    'guestsOnly' => true,
    // Error text colour (the footer and blog forms sit on dark backgrounds).
    'errorClass' => 'text-red-600',
    // false where another copy of the same form on the page shows the error
    // (the blog newsletter box: the redirect lands on the footer form).
    'showError' => true,
])

{{--
    Cloudflare Turnstile placeholder, rendered only when TURNSTILE_ENABLED, for
    guests, and for members too where guestsOnly is false (see
    App\Shared\Support\Spam\Turnstile::passes()). resources/js/app.js
    ([data-turnstile]) loads Cloudflare's script and renders the widget into
    this element the first time the visitor focuses or points at the
    surrounding form, and holds the submit until its one-time token is ready.
    The token is verified server-side with the secret key: the widget alone
    proves nothing. "interaction-only" keeps it invisible unless Cloudflare
    needs the visitor to click.
--}}
@php($turnstile = app(\App\Shared\Support\Spam\Turnstile::class))
@if ($turnstile->shouldRender(request(), $guestsOnly))
    <div
        {{ $attributes->class(['empty:hidden']) }}
        data-turnstile
        data-sitekey="{{ $turnstile->siteKey() }}"
        data-action="{{ $action }}"
    ></div>
@endif
@if ($showError)
@error($errorKey)
    <p class="mt-2 text-sm {{ $errorClass }}" role="alert">{{ $message }}</p>
@enderror
@endif
