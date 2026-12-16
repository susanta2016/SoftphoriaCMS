<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUserAction;
use App\Http\Controllers\Concerns\ResolvesSiteChrome;
use App\Http\Controllers\Controller;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Spam\Turnstile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Public self-registration (AUTH-001) — Guest/Registered only, thin per
 * this project's controller convention (ContactController): validation
 * only, the actual account creation lives in RegisterUserAction.
 *
 * Every view here is `robots: noindex, nofollow` — transactional pages,
 * never sitemap or search-result candidates.
 *
 * Spam protection: the same honeypot pattern as ContactController::store()
 * (`hp_website`, hidden from real visitors via CSS). Project-wide rule:
 * every public-facing submission form gets this same honeypot. On top:
 * Cloudflare Turnstile (when TURNSTILE_ENABLED), no links in the name (it
 * is echoed in the emails), and a site-wide cap on registration email
 * (RegisterUserAction).
 */
class RegisteredUserController extends Controller
{
    use ResolvesSiteChrome;

    /** The Turnstile widget's data-action on the registration form. */
    public const TURNSTILE_ACTION = 'registration';

    public function create(SettingsRepository $settings): View
    {
        $chrome = $this->siteChrome($settings);

        $seo = SeoTagBuilder::build(null, [
            'title' => "Register — {$chrome['siteName']}",
            'description' => 'Create your free account.',
            'canonical' => route('register'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return view('auth.register', [
            ...$chrome,
            'seo' => $seo,
        ]);
    }

    public function store(Request $request, RegisterUserAction $action, Turnstile $turnstile): RedirectResponse
    {
        // A real visitor never sees or fills in this field. A bot that
        // blindly fills every input trips it, and the request is discarded
        // silently: same redirect a genuine submission would get, so the
        // bot gets no signal that it was caught.
        if (filled($request->input('hp_website'))) {
            return redirect()->route('register.thank-you');
        }

        $validator = Validator::make($request->all(), [
            // No links or markup: the name is echoed in the welcome and
            // verification emails sent to the typed-in address.
            'name' => ['required', 'string', 'max:255', 'not_regex:/https?:\/\/|www\.|[<>]/i'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.not_regex' => 'Please enter just your name — no links or special characters.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('register')->withErrors($validator)->withInput($request->except('password', 'password_confirmation'));
        }

        // Server-side Turnstile check (registration emails the typed-in
        // address). Shown, not silent, so a real person can retry.
        if (! $turnstile->passes($request, self::TURNSTILE_ACTION, (string) $validator->validated()['email'])) {
            Log::info('Registration discarded: Turnstile check failed', [
                'ip_hash' => substr(hash('sha256', (string) $request->ip()), 0, 16),
            ]);

            return redirect()->route('register')
                ->withErrors(['turnstile' => Turnstile::FAILURE_MESSAGE])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $action->handle($validator->validated());

        return redirect()->route('register.thank-you');
    }

    public function thankYou(SettingsRepository $settings): View
    {
        $chrome = $this->siteChrome($settings);

        $seo = SeoTagBuilder::build(null, [
            'title' => "Thank You — {$chrome['siteName']}",
            'description' => 'Registration confirmation.',
            'canonical' => route('register.thank-you'),
            'type' => 'website',
            'robots' => SeoTagBuilder::ROBOTS_NOINDEX,
        ], $chrome['general']);

        return view('auth.register-thank-you', [
            ...$chrome,
            'seo' => $seo,
        ]);
    }
}
