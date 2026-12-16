<?php

namespace App\Http\Controllers;

use App\Actions\Newsletter\ConfirmNewsletterSubscriptionAction;
use App\Actions\Newsletter\SubscribeToNewsletterAction;
use App\Enums\NewsletterConfirmationTokenState;
use App\Models\Media;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Spam\FormTimeTrap;
use App\Shared\Support\Spam\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Public newsletter signup (footer form) and the double opt-in confirmation
 * it emails out. Thin per the project's controller convention —
 * validation/messaging only, the actual save + email send lives in
 * SubscribeToNewsletterAction / ConfirmNewsletterSubscriptionAction.
 *
 * Spam protection on subscribe(): the hp_website honeypot (hidden from real
 * visitors — see resources/views/components/site/newsletter-form.blade.php),
 * the FormTimeTrap time trap (same as Contact Us), Cloudflare Turnstile
 * verified server-side (when TURNSTILE_ENABLED), per-IP limits (the
 * `newsletter-subscribe` limiter, AppServiceProvider) and per-address +
 * site-wide confirmation-email caps (SubscribeToNewsletterAction). Every
 * outcome — real signup, caught bot, already subscribed, suppressed,
 * throttled — gets the same message, so the form reveals nothing about an
 * address. Only a failed Turnstile check is reported, so a person can retry.
 *
 * Confirmation is two steps: GET only shows a page with a "Confirm
 * subscription" button (email scanners prefetch links; a GET must never
 * subscribe anyone), the POST that button sends does the confirming.
 */
class NewsletterController extends Controller
{
    public const GENERIC_SIGNUP_MESSAGE = "Thank you! If this address isn't already subscribed, you'll receive an email shortly with a link to confirm your subscription.";

    /** The Turnstile widget's data-action on the signup form. */
    public const TURNSTILE_ACTION = 'newsletter_signup';

    /** Its own error key: the footer form shares pages with other protected forms. */
    public const TURNSTILE_ERROR_KEY = 'newsletter_turnstile';

    public function subscribe(Request $request, SubscribeToNewsletterAction $action, FormTimeTrap $timeTrap, Turnstile $turnstile): RedirectResponse
    {
        // Redirects back to the footer's newsletter card specifically (not
        // just the previous page) so the message is visible immediately.
        $target = url()->previous().'#newsletter-subscribe';

        $silentSuccess = fn (): RedirectResponse => redirect($target)->with('newsletter_status', self::GENERIC_SIGNUP_MESSAGE);

        // A real visitor never sees or fills in this field. A bot that
        // blindly fills every input trips it, and the request is discarded
        // silently: nothing saved or emailed.
        if (filled($request->input('hp_website'))) {
            $this->logDiscarded($request, 'honeypot');

            return $silentSuccess();
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect($target)->withErrors($validator)->withInput();
        }

        // After validation on purpose (as ContactController): validation
        // errors only tell a bot what the markup already declares.
        if (! $timeTrap->passes($request->input(FormTimeTrap::FIELD), FormTimeTrap::SUBMIT_MIN_SECONDS)) {
            $this->logDiscarded($request, 'time-trap');

            return $silentSuccess();
        }

        // Server-side Turnstile check — the widget's token is worthless
        // until Cloudflare confirms it (see Turnstile's docblock). Last of
        // the checks because it is the only one that makes a network call.
        // Unlike the silent bot traps above, a failure here tells the
        // visitor, so a real person whose widget didn't finish can retry.
        if (! $turnstile->passes($request, self::TURNSTILE_ACTION, (string) $validator->validated()['email'])) {
            $this->logDiscarded($request, 'turnstile');

            return redirect($target)
                ->withErrors([self::TURNSTILE_ERROR_KEY => Turnstile::FAILURE_MESSAGE])
                ->withInput($request->only('email'));
        }

        $action->handle($validator->validated()['email']);

        return $silentSuccess();
    }

    /**
     * GET /newsletter/confirm/{token} — read-only. Shows the explicit
     * confirmation button for a valid token; never changes anything.
     */
    public function show(string $token, ConfirmNewsletterSubscriptionAction $action): Response
    {
        $state = $action->inspect($token);

        return $this->page('newsletter.confirm', [
            'state' => $state,
            'token' => $state === NewsletterConfirmationTokenState::Valid ? $token : null,
        ]);
    }

    /**
     * POST /newsletter/confirm — the explicit confirmation. CSRF-protected
     * (web middleware) and rate limited (routes/web.php).
     */
    public function confirm(Request $request, ConfirmNewsletterSubscriptionAction $action): Response
    {
        $token = $request->input('token');

        $subscriber = is_string($token) && $token !== '' && strlen($token) <= 128
            ? $action->confirm($token)
            : null;

        return $this->page('newsletter.confirmed', ['confirmed' => $subscriber !== null]);
    }

    /**
     * Both confirmation pages: noindex, never cached, and no Referer sent
     * onward — the GET page's own URL carries the token.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, array $data): Response
    {
        $chrome = $this->siteChrome(app(SettingsRepository::class));

        $seo = SeoTagBuilder::build(null, [
            'title' => "Newsletter Confirmation — {$chrome['siteName']}",
            'description' => 'Newsletter subscription confirmation.',
            'canonical' => route('home'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return response()
            ->view($view, [...$chrome, 'seo' => $seo, ...$data])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * No email address, no token — just why, and a truncated hash of the
     * IP so bursts from one source can be correlated.
     */
    private function logDiscarded(Request $request, string $reason): void
    {
        Log::info('Newsletter signup discarded as spam', [
            'reason' => $reason,
            'ip_hash' => substr(hash('sha256', (string) $request->ip()), 0, 16),
        ]);
    }

    /**
     * @return array{siteName: string, tagline: ?string, logo: ?Media, general: array<string, mixed>}
     */
    private function siteChrome(SettingsRepository $settings): array
    {
        $general = $settings->all('general');
        $logoMediaId = $general['logo_media_id'] ?? null;

        return [
            'siteName' => ($general['site_name'] ?? null) ?: config('app.name'),
            'tagline' => $general['tagline'] ?? null,
            'logo' => $logoMediaId ? Media::find($logoMediaId) : null,
            'general' => $general,
        ];
    }
}
