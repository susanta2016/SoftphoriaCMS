<?php

namespace App\Http\Controllers;

use App\Actions\Registration\RegisterFreeUserAction;
use App\Actions\Registration\RegisterProUserAction;
use App\Models\Media;
use App\Models\User;
use App\Modules\Commerce\Services\Pricing\GlobalPricingResolver;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Marketing\UtmAttribution;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Spam\Turnstile;
use App\Shared\Support\Users\UsernameRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ExceptionInterface;

/**
 * Public registration (points 1-6 of the confirmed spec) — one shared form,
 * two distinct server-side entry points (registerFree/registerPro) so the
 * server, never a submitted field, decides which flow runs. Thin per the
 * project's controller convention (NewsletterController): validation only,
 * the actual account/Checkout Session creation lives in the Registration
 * Actions.
 *
 * Every view here is crawlable but deliberately `robots: noindex, nofollow`
 * (docs/development instructions for SEO.docx §5 explicitly lists
 * Registration/Checkout/"Thank you" confirmation pages) — these are
 * transactional pages, not content search should surface, and none of them
 * are ever candidates for the sitemap.
 *
 * Spam protection: the same honeypot pattern as ContactController::store()
 * (`hp_website`, hidden from real visitors via CSS — see
 * resources/views/register/show.blade.php). Project-wide rule: every new
 * public-facing submission form gets this same honeypot.
 *
 * UTM attribution: the session's first-touch attribution (UtmAttribution,
 * captured by CaptureUtmAttribution) is handed to the Action, stored on a
 * newly created account only, then forgotten.
 */
class RegistrationController extends Controller
{
    public function show(SettingsRepository $settings, GlobalPricingResolver $pricing): View
    {
        $chrome = $this->siteChrome($settings);

        $seo = SeoTagBuilder::build(null, [
            'title' => "Register — {$chrome['siteName']}",
            'description' => 'Create your free account, or become a Pro Member for full access.',
            'canonical' => route('register.show'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return view('register.show', [
            ...$chrome,
            'seo' => $seo,
            'proPrice' => $pricing->proMemberMonthlyPrice(),
            'cancellationNote' => $settings->get(
                'pricing',
                'pro_member_cancellation_note',
                'If you cancel, your Pro membership stays active until the end of your current billing period — you will not lose access immediately.',
            ),
            'lightPostMaxLength' => (int) config('features.light_post_max_length'),
        ]);
    }

    public function registerFree(Request $request, RegisterFreeUserAction $action, UtmAttribution $utm): RedirectResponse
    {
        // A real visitor never sees or fills in this field. A bot that
        // blindly fills every input trips it, and the request is discarded
        // silently: same redirect a genuine submission would get, so the
        // bot gets no signal that it was caught (same pattern as
        // ContactController::store()).
        if (filled($request->input('hp_website'))) {
            return redirect()->route('register.free.thank-you');
        }

        $validator = Validator::make($request->all(), [
            // No links or markup: the name is echoed in the welcome and
            // verification emails sent to the typed-in address.
            'name' => ['required', 'string', 'max:255', 'not_regex:/https?:\/\/|www\.|[<>]/i'],
            'username' => UsernameRules::rules(required: true),
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            ...self::lightPostRules(),
        ]);

        if ($validator->fails()) {
            return redirect()->route('register.show')->withErrors($validator)->withInput();
        }

        if ($response = $this->failedTurnstile($request)) {
            return $response;
        }

        $action->handle($validator->validated(), $utm->forUser($request->session()));
        $utm->forget($request->session());

        return redirect()->route('register.free.thank-you');
    }

    public function freeThankYou(SettingsRepository $settings): View
    {
        $chrome = $this->siteChrome($settings);

        $seo = SeoTagBuilder::build(null, [
            'title' => "Thank You — {$chrome['siteName']}",
            'description' => 'Registration confirmation.',
            'canonical' => route('register.free.thank-you'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return view('register.free-thank-you', [
            ...$chrome,
            'seo' => $seo,
            'message' => $settings->get(
                'registration',
                'free_confirmation_message',
                'Thank you for your registration! Please verify your registered email from your mailbox.',
            ),
        ]);
    }

    public function registerPro(Request $request, UtmAttribution $utm): View|RedirectResponse
    {
        // Same honeypot as registerFree() above — discarded before any
        // validation or Stripe call, with the same fake-success redirect a
        // real visitor's free signup would get (no Stripe Checkout Session
        // is ever created for a caught bot).
        if (filled($request->input('hp_website'))) {
            return redirect()->route('register.free.thank-you');
        }

        $validator = Validator::make($request->all(), [
            // No links or markup: the name is echoed in the welcome and
            // verification emails sent to the typed-in address.
            'name' => ['required', 'string', 'max:255', 'not_regex:/https?:\/\/|www\.|[<>]/i'],
            'username' => UsernameRules::rules(required: true, enforceUniqueness: false),
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            ...self::lightPostRules(),
        ]);

        if ($validator->fails()) {
            return redirect()->route('register.show')->withErrors($validator)->withInput();
        }

        if ($response = $this->failedTurnstile($request)) {
            return $response;
        }

        try {
            // Resolved here, inside the try, rather than as a typed method
            // parameter — Laravel builds a typed parameter (including its
            // own StripeClient dependency) before this method body runs,
            // which would let a Stripe SDK exception (e.g. a missing/empty
            // API key) escape uncaught.
            $outcome = app(RegisterProUserAction::class)->handle($validator->validated(), $utm->forUser($request->session()));
        } catch (ValidationException $exception) {
            return redirect()->route('register.show')->withErrors($exception->errors())->withInput();
        } catch (ExceptionInterface $exception) {
            Log::error('Stripe embedded Checkout Session creation failed', ['exception' => $exception->getMessage()]);

            return redirect()->route('register.show')
                ->withErrors(['email' => 'Payment setup is temporarily unavailable. Please try again shortly.'])
                ->withInput();
        }

        $utm->forget($request->session());

        if ($outcome->alreadyPaidAwaitingVerification) {
            return redirect()->route('register.show')
                ->with('registration_notice', "You've already registered and completed payment — please check your email to verify your account.");
        }

        $chrome = $this->siteChrome(app(SettingsRepository::class));

        $seo = SeoTagBuilder::build(null, [
            'title' => "Complete Your Payment — {$chrome['siteName']}",
            'description' => 'Complete your Pro Membership payment.',
            'canonical' => route('register.pro'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return view('register.pro-checkout', [
            ...$chrome,
            'seo' => $seo,
            'clientSecret' => $outcome->clientSecret,
            'stripeKey' => (string) config('services.stripe.key'),
        ]);
    }

    public function proComplete(Request $request, User $user): View
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['session_id', 'attempt']), 403);

        $settings = app(SettingsRepository::class);
        $chrome = $this->siteChrome($settings);

        $seo = SeoTagBuilder::build(null, [
            'title' => "Thank You — {$chrome['siteName']}",
            'description' => 'Pro Membership confirmation.',
            'canonical' => url()->current(),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        $confirmed = $user->hasActiveMembership();
        $attempt = (int) $request->query('attempt', 0);

        return view('register.pro-complete', [
            ...$chrome,
            'seo' => $seo,
            'confirmed' => $confirmed,
            'attempt' => $attempt,
            'message' => $confirmed
                ? $settings->get(
                    'registration',
                    'pro_confirmation_message',
                    'Thank you for your registration and for becoming a Pro Member! Please verify your registered email from your mailbox.',
                )
                : null,
        ]);
    }

    /**
     * The "Leave a Little Light ✨" registration prompt (Phase 1, replacing
     * Biography) — light_post_action distinguishes "Share My Light" from
     * "Share Another Time" (see CreatesLightPostOnRegistration, which is the
     * only place that decides whether a Light Post actually gets created).
     * The max length is server-configured (config('features.light_post_max_length'))
     * rather than hard-coded, since the client has not confirmed a final
     * number for this specific flow.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function lightPostRules(): array
    {
        return [
            'light_post_action' => ['nullable', 'in:share,skip'],
            'light_message' => ['nullable', 'string', 'max:'.config('features.light_post_max_length')],
        ];
    }

    /**
     * Site-wide header chrome, same source/shape as HomeController's — kept
     * a private helper here rather than a shared service, matching this
     * codebase's convention (see e.g. CreatesCommerceFixtures's own
     * docblock) of only extracting shared code once duplication across 2+
     * unrelated classes is genuinely the better trade-off; both call sites
     * needing it are methods of this one controller.
     *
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

    /**
     * Server-side Turnstile check shared by the free and Pro submit buttons
     * (one form, one widget). Registration emails the typed-in address, so
     * it is protected like the other public forms. Null = passed.
     */
    private function failedTurnstile(Request $request): ?RedirectResponse
    {
        if (app(Turnstile::class)->passes($request, 'registration', (string) $request->input('email'))) {
            return null;
        }

        Log::info('Registration discarded: Turnstile check failed', [
            'ip_hash' => substr(hash('sha256', (string) $request->ip()), 0, 16),
        ]);

        return redirect()->route('register.show')
            ->withErrors(['turnstile' => Turnstile::FAILURE_MESSAGE])
            ->withInput($request->except(['password', 'password_confirmation']));
    }
}
