@props([
    // Must match the action the controller passes to Turnstile::passes().
    'action',
    // Validation-error key this form's controller uses for a failed check
    // (pages can carry two protected forms, e.g. contact + footer newsletter).
    'errorKey' => 'turnstile',
    // false on forms where a signed-in member can still type any address
    // (newsletter, contact, registration) — the server then requires the
    // check for them too unless the address is their own.
    'guestsOnly' => true,
])

{{-- Cloudflare Turnstile widget, rendered only when TURNSTILE_ENABLED, for guests,
and for members too where guestsOnly is false (see
App\Shared\Support\Spam\Turnstile::passes()). The widget adds a one-time
token field to the surrounding form; the controller verifies it server-side
with the secret key — the widget alone proves nothing. "interaction-only"
keeps it invisible unless Cloudflare needs the visitor to click. --}}
@php($turnstile = app(\App\Shared\Support\Spam\Turnstile::class))
@if ($turnstile->shouldRender(request(), $guestsOnly))
    <div
        {{ $attributes->class(['cf-turnstile']) }}
        data-sitekey="{{ $turnstile->siteKey() }}"
        data-action="{{ $action }}"
        data-appearance="interaction-only"
        data-size="flexible"
    ></div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
@endif
@error($errorKey)
    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
@enderror
