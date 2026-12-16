<?php

namespace App\Http\Controllers\InspirationalResources;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Modules\InspirationalResources\Actions\CreateResourceSubmissionAction;
use App\Modules\InspirationalResources\Models\ResourceSubmission;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Spam\FormTimeTrap;
use App\Shared\Support\Spam\MaxLinks;
use App\Shared\Support\Spam\Turnstile;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The "Submit Your Writing" form page (client-confirmed 2026-09-02: a
 * dedicated page, reached from the Inspirational Resources listing and
 * from Poetry/Prose's sidebar — see InspirationalResourceController for the
 * public listing/detail pages this is separate from). A submission is a
 * private administrative record until an admin approves it; approving it
 * is what makes it appear on the public listing/detail pages.
 *
 * Spam protection matches Contact Us: honeypot (`hp_website`), link rules,
 * time trap (FormTimeTrap), and the per-IP 'resource-submit' rate limiter
 * (AppServiceProvider). Honeypot/time-trap hits are discarded silently and
 * logged; genuine submissions record the sender's IP and user agent.
 */
class InspirationalResourceSubmissionController extends Controller
{
    /**
     * Fallback copy for the page heading/intro, admin-editable via Website
     * Setup → Settings → Inspirational Resources (which shows these same
     * defaults until saved).
     */
    public const DEFAULT_HEADING = 'Submit Your Writing';

    public const DEFAULT_INTRO = "Has a song, an album, or a moment of reflection touched your life in a meaningful way? We'd love to hear about it. Share your story below — our team reads every submission.";

    public function create(SettingsRepository $settings): View
    {
        $chrome = $this->siteChrome($settings);
        $heading = $settings->get('inspirational_resources', 'submit_page_heading') ?: self::DEFAULT_HEADING;
        $intro = $settings->get('inspirational_resources', 'submit_page_intro') ?: self::DEFAULT_INTRO;

        $seo = SeoTagBuilder::build(null, [
            'title' => "{$heading} — {$chrome['siteName']}",
            'description' => 'Share your story with us.',
            'canonical' => route('inspirational-resources.create'),
            'type' => 'website',
        ], $chrome['general']);

        return view('inspirational-resources.create', [
            ...$chrome,
            'seo' => $seo,
            'heading' => $heading,
            'intro' => $intro,
        ]);
    }

    public function store(Request $request, CreateResourceSubmissionAction $action, FormTimeTrap $timeTrap, Turnstile $turnstile): RedirectResponse
    {
        $user = Auth::user();
        $silentSuccess = fn (): RedirectResponse => redirect()->route('inspirational-resources.create')
            ->with('status', 'Thank you — your submission has been received.');

        // Spam layers — same as Contact Us (see ContactController::store()).
        // A real visitor never sees or fills in this field (it's visually
        // hidden — see the view); a bot that fills every input is discarded
        // silently with the normal success response.
        if (filled($request->input('hp_website'))) {
            $this->logDiscarded($request, 'honeypot');

            return $silentSuccess();
        }

        // A logged-in user never sees or fills in name/email on the form
        // (see inspirational-resources/create.blade.php's @guest block), so
        // these aren't required from the request for them. The subject
        // becomes the public title once approved, so it may not carry links.
        $validator = Validator::make($request->all(), [
            'name' => [$user ? 'sometimes' : 'required', 'string', 'max:255', 'not_regex:/https?:\/\/|www\.|[<>]/i'],
            'email' => [$user ? 'sometimes' : 'required', 'string', 'email', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255', 'not_regex:/https?:\/\/|www\./i'],
            'category' => ['required', 'string', Rule::in([...ResourceSubmission::CATEGORY_OPTIONS, ResourceSubmission::OTHER_CATEGORY])],
            'category_other' => ['nullable', 'required_if:category,'.ResourceSubmission::OTHER_CATEGORY, 'string', 'max:255', 'not_regex:/https?:\/\/|www\./i'],
            'theme' => ['required', 'string', Rule::in(ResourceSubmission::THEME_OPTIONS)],
            'message' => ['required', 'string', 'max:5000', new MaxLinks(3)],
            'reference_url' => ['nullable', 'url', 'max:2048'],
        ], [
            'name.not_regex' => 'Please enter just your name — no links or special characters.',
            'subject.not_regex' => 'Please leave links out of the subject — use the reference link field instead.',
            'category_other.not_regex' => 'Please leave links out of the category.',
        ]);

        if ($validator->fails()) {
            return redirect()->route('inspirational-resources.create')->withErrors($validator)->withInput();
        }

        // Checked after validation on purpose (same as Contact Us): a real
        // visitor who gets corrected can resubmit straight away.
        if (! $timeTrap->passes($request->input(FormTimeTrap::FIELD), FormTimeTrap::SUBMIT_MIN_SECONDS)) {
            $this->logDiscarded($request, 'time-trap');

            return $silentSuccess();
        }

        // Server-side Turnstile check (guests only — see Turnstile::passes()).
        if (! $turnstile->passes($request, 'resource_submission')) {
            $this->logDiscarded($request, 'turnstile');

            return redirect()->route('inspirational-resources.create')
                ->withErrors(['turnstile' => Turnstile::FAILURE_MESSAGE])
                ->withInput();
        }

        $data = $validator->validated();

        // "Other" is only the dropdown's trigger for the typed-in box — the
        // submitter's own category is what gets stored and shown publicly.
        if ($data['category'] === ResourceSubmission::OTHER_CATEGORY) {
            $data['category'] = trim($data['category_other']);
        }
        unset($data['category_other']);

        // Sourced from the authenticated account, never trusted from the
        // request — a logged-in user's name/email are fetched internally
        // rather than taking whatever the client happened to submit.
        // displayName() (Username if set, else the real name) since this
        // becomes the public "Shared by ..." byline on the resource listing
        // (see ResourceSubmission::publicTitle()/entry-card.blade.php) — the
        // same public-identity rule as every other public byline.
        if ($user) {
            $data['name'] = $user->displayName();
            $data['email'] = $user->email;
        }

        $action->handle($data, $user, $request->ip(), $request->userAgent());

        return $silentSuccess();
    }

    private function logDiscarded(Request $request, string $reason): void
    {
        Log::info('Inspirational resource submission discarded as spam', ['reason' => $reason, 'ip' => $request->ip()]);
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
