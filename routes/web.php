<?php

use App\Http\Controllers\Account\AlbumZipDownloadController as AccountAlbumZipDownloadController;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\DownloadController as AccountDownloadController;
use App\Http\Controllers\Account\GratitudeJournalController;
use App\Http\Controllers\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Account\PasswordController as AccountPasswordController;
use App\Http\Controllers\Account\ProfileController as AccountProfileController;
use App\Http\Controllers\Account\SubscriptionController as AccountSubscriptionController;
use App\Http\Controllers\Account\TransactionController as AccountTransactionController;
use App\Http\Controllers\Admin\ForceLoginController as AdminForceLoginController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BetaAccessController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InspirationalResources\GratitudeJournalFeedController;
use App\Http\Controllers\InspirationalResources\GratitudeJournalFlagController;
use App\Http\Controllers\InspirationalResources\GratitudeJournalReactionController;
use App\Http\Controllers\InspirationalResources\InspirationalResourceController;
use App\Http\Controllers\InspirationalResources\InspirationalResourceSubmissionController;
use App\Http\Controllers\LightPostController;
use App\Http\Controllers\Media\PublicHeroVideoStreamController;
use App\Http\Controllers\Media\StreamMediaController;
use App\Http\Controllers\Music\CartController;
use App\Http\Controllers\Music\CheckoutController;
use App\Http\Controllers\Music\GuestDownloadController;
use App\Http\Controllers\Music\MusicController;
use App\Http\Controllers\Music\MusicLandingAutoplayStreamController;
use App\Http\Controllers\Music\TrackDownloadController;
use App\Http\Controllers\Music\TrackListenController;
use App\Http\Controllers\Music\TrackReactionController;
use App\Http\Controllers\Music\TrackReviewController;
use App\Http\Controllers\Music\TrackStreamController;
use App\Http\Controllers\Newsletter\SesWebhookController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\Page\PageController;
use App\Http\Controllers\Page\PreviewPageController;
use App\Http\Controllers\Podcast\PodcastController;
use App\Http\Controllers\Podcast\PodcastEpisodeDownloadController;
use App\Http\Controllers\Podcast\PodcastEpisodeReactionController;
use App\Http\Controllers\Podcast\PodcastEpisodeReviewController;
use App\Http\Controllers\Podcast\PodcastEpisodeStreamController;
use App\Http\Controllers\PoetryProse\PoetryProseController;
use App\Http\Controllers\PoetryProse\PoetryProseReactionController;
use App\Http\Controllers\PoetryProse\PoetryProseReviewController;
use App\Http\Controllers\PoetryProse\PoetryProseReviewFlagController;
use App\Http\Controllers\PoetryProse\PoetryProseSubmissionController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\Search\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureAccountIsUsable;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');

// Temporary Beta Access Gate (App\Http\Middleware\BetaAccessGate's own
// docblock) — the show/verify pair the gate itself excludes by path so a
// visitor can actually reach and submit this form, plus the internal check
// Nginx's auth_request calls before serving a /storage/... file directly
// (docker/nginx/prod.conf). throttle:10,1 slows brute-forcing the password.
Route::get('/beta-access', [BetaAccessController::class, 'show'])->name('beta.show');
Route::post('/beta-access', [BetaAccessController::class, 'attempt'])
    ->middleware('throttle:10,1')
    ->name('beta.attempt');
Route::get('/internal/beta-auth-check', [BetaAccessController::class, 'authCheck'])->name('beta.auth-check');

// Public newsletter signup (footer form) — double opt-in: this saves the
// subscriber as `pending` and sends the "newsletter_confirmation" Email
// Template (docs/ARCHITECTURE.md §16.5/§16.6) via TemplatedMailer; the
// confirmation below is what actually subscribes them. Per-IP limits come
// from the 'newsletter-subscribe' limiter (AppServiceProvider); the
// honeypot, time trap and per-address email caps are the other spam
// defenses (see NewsletterController's own docblock).
Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])
    ->middleware(['web', 'throttle:newsletter-subscribe'])
    ->name('newsletter.subscribe');

// Two-step confirmation: the emailed GET link only shows a page with an
// explicit "Confirm subscription" button (read-only — email security
// scanners prefetch links), and that button's CSRF-protected POST is the
// only thing that subscribes. The token travels in the POST body.
Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'show'])
    ->middleware(['web', 'throttle:10,1'])
    ->name('newsletter.confirm');

Route::post('/newsletter/confirm', [NewsletterController::class, 'confirm'])
    ->middleware(['web', 'throttle:newsletter-confirm'])
    ->name('newsletter.confirm.store');

// SES/SNS bounce+complaint feedback loop (docs/SES-SNS-SETUP.md) — a
// technical, backend-only webhook called by Amazon SNS, not a visitor-facing
// route. Authenticated by SNS message signature rather than CSRF (see
// bootstrap/app.php's validateCsrfTokens exclusion), the same way the
// existing Stripe webhook works.
Route::post('/webhooks/ses', SesWebhookController::class)
    ->middleware('web')
    ->name('newsletter.webhooks.ses');

// Public Contact Us — info (admin-configured email/address, Settings'
// Contact tab) plus a submission form. Throttled per IP by the
// 'contact-submit' limiter (AppServiceProvider); the honeypot, link rules
// and time trap are the other spam defenses (see ContactController::store()).
Route::get('/contact', [ContactController::class, 'index'])->name('contact.index');
Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact-submit')
    ->name('contact.submit');

// ADMIN-005: admin-only audio/video playback for the Media Library. Auth is
// enforced inside the controller (same canAccessPanel() gate as /admin),
// not by route middleware, since this isn't a Filament panel route.
Route::get('/admin/media/{media}/stream', StreamMediaController::class)
    ->middleware('web')
    ->name('media.stream');

// Admin > Users "Force Login" (config('features.force_login_enabled')).
// POST + CSRF (web group) + auth + throttle here; the feature flag (404 when
// off), admin authorization (403) and target eligibility are re-checked
// inside ForceLoginController on every request.
Route::post('/admin/force-login/{user}', AdminForceLoginController::class)
    ->middleware(['auth', 'throttle:10,1'])
    ->name('admin.users.force-login');

// Public playback for a Hero section's "Watch Introduction" video (Range
// requests supported for scrubbing). No auth — gated inside the controller
// on the video being attached to a published Hero section right now.
Route::get('/media/{media}/watch', PublicHeroVideoStreamController::class)
    ->middleware('web')
    ->name('media.watch');

// ADMIN-006 review fix: admin-only Page preview, opened in a new tab from
// the edit form's Preview action. Same reasoning as media.stream above.
Route::get('/admin/pages/{page}/preview', PreviewPageController::class)
    ->middleware('web')
    ->name('pages.preview');

// Public registration (Free + Pro via Stripe Embedded Checkout) — every
// public "Register"/"Sign Up" link on the site points here. Registration
// POSTs are rate-limited to slow credential-stuffing/signup abuse; the
// verification link itself is generous (it's a single-use secret, not a
// guessable form submission) while resend is the strictest, since it's the
// one endpoint that fires an email per request regardless of who's asking.
Route::get('/register', [RegistrationController::class, 'show'])->name('register.show');
Route::post('/register/free', [RegistrationController::class, 'registerFree'])
    ->middleware('throttle:6,1')
    ->name('register.free');
Route::post('/register/pro', [RegistrationController::class, 'registerPro'])
    ->middleware('throttle:6,1')
    ->name('register.pro');
Route::get('/register/free/thank-you', [RegistrationController::class, 'freeThankYou'])->name('register.free.thank-you');

// Landing page for Stripe's embedded-Checkout return_url once payment
// completes — signed (RegisterProUserAction::buildReturnUrl()) so the
// `user` parameter can be trusted without a login system. Confirmation is
// decided purely from our own DB (User::hasActiveMembership(), set only by
// the existing Stripe webhook), never by calling Stripe from here — see
// RegistrationController::proComplete().
Route::get('/register/pro/complete/{user}', [RegistrationController::class, 'proComplete'])->name('register.pro.complete');

Route::get('/verify-email/{token}', [EmailVerificationController::class, 'verify'])
    ->middleware('throttle:10,1')
    ->name('verification.verify');
Route::post('/register/resend-verification', [EmailVerificationController::class, 'resend'])
    ->middleware('throttle:3,1')
    ->name('verification.resend');

// Login/logout + password reset. AppServiceProvider::routeResetPasswordThroughEmailTemplates()
// already expects a route named "password.reset" accepting token+email — this
// is that route. Guest-only endpoints are throttled the same as register.free.
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// Authenticated account area. EnsureAccountIsUsable re-checks the user's
// status on every request (an admin suspending/banning them mid-session
// isn't caught by `auth` alone). No route here ever takes a user id/slug —
// every action operates on Auth::user() only.
Route::middleware(['auth', EnsureAccountIsUsable::class])->prefix('account')->name('account.')->group(function () {
    // Bare /account is named in the spec but never a distinct page — it
    // just lands wherever a signed-in member actually wants to be.
    Route::redirect('/', '/account/dashboard')->name('index');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [AccountProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [AccountProfileController::class, 'update'])->name('profile.update');

    Route::get('/password', [AccountPasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [AccountPasswordController::class, 'update'])->name('password.update');

    Route::get('/subscription', AccountSubscriptionController::class)->name('subscription');
    Route::get('/transactions', AccountTransactionController::class)->name('transactions');

    // Phase 4: the registered purchaser's digital purchase/download library —
    // distinct from /account/transactions (the payment/subscription ledger
    // above, unchanged). Scoped entirely through Auth::user()->orders(); see
    // OrderController's own docblock.
    Route::get('/orders', AccountOrderController::class)->name('orders');
    // Full-album ZIP for an Album purchase — ownership is enforced by
    // AuthorizeAlbumZipDownloadAction (entitlement.user_id must be the
    // signed-in user), never inferred from the {entitlement} parameter.
    Route::get('/orders/album-zip/{entitlement:public_id}', AccountAlbumZipDownloadController::class)
        ->name('orders.album-zip');

    // The registered member's own download history (Purchase + Pro
    // Membership downloads alike) — see DownloadController's own docblock
    // for why this is distinct from /account/orders.
    Route::get('/downloads', AccountDownloadController::class)->name('downloads');

    // The registered member's own Gratitude Journal (Gratitude Journal
    // audit §3) — see GratitudeJournalController's own docblock. Entry
    // mutation routes live under their own /entries segment (rather than
    // e.g. PUT /gratitude-journal/{lightPost}) so they never collide with
    // the sibling /gratitude-journal/reminder route below. {lightPost} binds
    // on public_id, the same convention as the public light-posts.show
    // route — GratitudeJournalController itself is what actually enforces
    // ownership + source = journal on every bound entry.
    Route::get('/gratitude-journal', [GratitudeJournalController::class, 'index'])->name('gratitude-journal.index');
    Route::post('/gratitude-journal/entries', [GratitudeJournalController::class, 'store'])->name('gratitude-journal.store');
    Route::put('/gratitude-journal/entries/{lightPost:public_id}', [GratitudeJournalController::class, 'update'])->name('gratitude-journal.update');
    Route::delete('/gratitude-journal/entries/{lightPost:public_id}', [GratitudeJournalController::class, 'destroy'])->name('gratitude-journal.destroy');
    Route::put('/gratitude-journal/reminder', [GratitudeJournalController::class, 'updateReminderFrequency'])->name('gratitude-journal.reminder');
});

// Public Poetry/Prose — fully public once Published (client-confirmed: no
// membership/entitlement gate on viewing in this module).
Route::get('/poetry-prose', [PoetryProseController::class, 'index'])->name('poetry-prose.index');
// The Poetry/Prose "Submit Your Writing" form — registered before the
// {poetryProse:slug} wildcard so /poetry-prose/submit always matches it.
// Throttled per IP by the 'poetry-submit' limiter (AppServiceProvider);
// honeypot, time trap and Turnstile are the other spam layers.
Route::get('/poetry-prose/submit', [PoetryProseSubmissionController::class, 'create'])->name('poetry-prose.create');
Route::post('/poetry-prose/submit', [PoetryProseSubmissionController::class, 'store'])
    ->middleware('throttle:poetry-submit')
    ->name('poetry-prose.submit');
Route::get('/poetry-prose/{poetryProse:slug}', [PoetryProseController::class, 'show'])->name('poetry-prose.show');
Route::post('/poetry-prose/{poetryProse:slug}/reviews', [PoetryProseReviewController::class, 'store'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('poetry-prose.reviews.store');
// The 🙌 reaction (client-confirmed, 2026-09-02) — independent of the
// comment above: its own table/model (App\Models\Reaction), never a
// repurposed Review.rating. Same auth/throttle gate as the comment route.
Route::post('/poetry-prose/{poetryProse:slug}/reactions', [PoetryProseReactionController::class, 'toggle'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('poetry-prose.reactions.toggle');
// The 🚩 "report this comment" action — targets a specific Review (comment)
// row, not the entry itself. Same auth/throttle gate as the comment/
// reaction routes above.
Route::post('/poetry-prose/{poetryProse:slug}/reviews/{review}/flag', [PoetryProseReviewFlagController::class, 'store'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('poetry-prose.reviews.flag');

// Public Inspirational Resources — listing + detail for Approved
// submissions (client-confirmed reversal, 2026-09-02: previously a single
// introductory/submission page only, with no public listing/detail — see
// ResourceSubmission's own docblock). Mirrors Poetry/Prose's public pages,
// minus a hero banner. The literal /submit routes (the "Submit Your
// Writing" form, reached the same way Poetry/Prose's sidebar reaches it)
// are registered before the {resourceSubmission:slug} wildcard so an exact
// "/inspirational-resources/submit" request always matches them first. The
// submit endpoint is throttled per IP by the 'resource-submit' limiter
// (AppServiceProvider); see InspirationalResourceSubmissionController for the
// other spam layers.
Route::get('/inspirational-resources', [InspirationalResourceController::class, 'index'])->name('inspirational-resources.index');
Route::get('/inspirational-resources/submit', [InspirationalResourceSubmissionController::class, 'create'])->name('inspirational-resources.create');
Route::post('/inspirational-resources/submit', [InspirationalResourceSubmissionController::class, 'store'])
    ->middleware('throttle:resource-submit')
    ->name('inspirational-resources.submit');

// The Gratitude Journal shared member feed — a READ-ONLY subpage of
// Inspirational Resources (client suggestion: "maybe as a subpage to the
// 'Inspirations' landing page"), deliberately separate from the member's
// own management area at /account/gratitude-journal
// (App\Http\Controllers\Account\GratitudeJournalController), which remains
// the only place a member creates/edits/deletes their own
// entries or changes visibility/reminder preference. This page has no
// create/edit/delete controls at all, even for a viewer's own entries — see
// GratitudeJournalFeedController's own docblock. Registered before the
// {resourceSubmission:slug} wildcard below for the same reason /submit is:
// an exact "/inspirational-resources/gratitude-journal" request must always
// match here first, never fall through to a slug lookup. Open to guests
// (client-confirmed, 2026-09-10) — only EnsureAccountIsUsable remains, which
// is a no-op for a guest and only acts on an already-authenticated
// blocked/admin member; reacting still requires an account (see the
// reactions route below).
Route::get('/inspirational-resources/gratitude-journal', [GratitudeJournalFeedController::class, 'index'])
    ->middleware([EnsureAccountIsUsable::class])
    ->name('inspirational-resources.gratitude-journal');

// The 🙌 reaction (client-confirmed, 2026-09-05) — same generic
// App\Models\Reaction/ToggleReactionAction as Music/Podcast/Poetry-Prose
// above, scoped to this shared feed's own entries. Registered immediately
// after the feed's own GET route, still ahead of the
// {resourceSubmission:slug} wildcard below, for the same routing-order
// reason. Open to guests at the route level (matching the feed above) so
// GratitudeJournalReactionController::toggle() itself can redirect a guest
// to registration rather than login (client-confirmed, 2026-09-10) — same
// throttle:10,1 the other reaction routes use.
// GratitudeJournalReactionController::toggle() is what actually enforces
// source = journal AND visibility = public on the bound LightPost — this
// route alone does not distinguish it from a registration post or a
// Private journal entry.
Route::post('/inspirational-resources/gratitude-journal/{lightPost:public_id}/reactions', [GratitudeJournalReactionController::class, 'toggle'])
    ->middleware([EnsureAccountIsUsable::class, 'throttle:10,1'])
    ->name('inspirational-resources.gratitude-journal.reactions.toggle');

// The 🚩 "report this entry" action — independent of the 🙌 reaction above,
// same guest-to-registration redirect and source/visibility guard (see
// GratitudeJournalFlagController's own docblock).
Route::post('/inspirational-resources/gratitude-journal/{lightPost:public_id}/flags', [GratitudeJournalFlagController::class, 'store'])
    ->middleware([EnsureAccountIsUsable::class, 'throttle:10,1'])
    ->name('inspirational-resources.gratitude-journal.flags.store');

Route::get('/inspirational-resources/{resourceSubmission:slug}', [InspirationalResourceController::class, 'show'])->name('inspirational-resources.show');

// Public Podcast — landing/all-episodes/episode pages, fully public once
// Published, same shape as Poetry/Prose/Music. An episode's YouTube video
// (embed_url) is the playback experience — free and unrestricted for
// guests too. The on-page audio player (stream route below) is the same:
// open to guests and members alike (client-confirmed, 2026-09-05); only the
// Download route (the uploaded audio file, as an attachment) stays
// auth-only, and independent of Member Subscription.
Route::get('/podcast', [PodcastController::class, 'index'])->name('podcast.index');
Route::get('/podcast/episodes', [PodcastController::class, 'episodes'])->name('podcast.episodes.index');
Route::get('/podcast/episodes/{episode:slug}', [PodcastController::class, 'show'])->name('podcast.episodes.show');
Route::get('/podcast/episodes/{episode:slug}/stream', PodcastEpisodeStreamController::class)
    ->name('podcast.episodes.stream');
Route::get('/podcast/episodes/{episode:slug}/download', PodcastEpisodeDownloadController::class)
    ->middleware('auth')
    ->name('podcast.episodes.download');
Route::post('/podcast/episodes/{episode:slug}/reviews', [PodcastEpisodeReviewController::class, 'store'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('podcast.episodes.reviews.store');
// The 🙌 reaction (client-confirmed, 2026-09-02) — independent of the
// comment above: its own table/model (App\Models\Reaction), never a
// repurposed Review.rating. Same auth/throttle gate as the comment route.
Route::post('/podcast/episodes/{episode:slug}/reactions', [PodcastEpisodeReactionController::class, 'toggle'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('podcast.episodes.reactions.toggle');

// Public Music — landing/catalogue + Album/Single listening pages. Fully
// public once Published, same shape as Poetry/Prose above. The download
// route below is the real Commerce-backed authorization path (active
// Subscription or a paid Entitlement), auth-only.
Route::get('/music', [MusicController::class, 'index'])->name('music.index');
Route::get('/music/albums/{album:slug}', [MusicController::class, 'showAlbum'])->name('music.albums.show');
Route::get('/music/singles/{single:slug}', [MusicController::class, 'showSingle'])->name('music.singles.show');
Route::get('/music/tracks/{track:slug}', [MusicController::class, 'showTrack'])->name('music.tracks.show');
Route::get('/music/tracks/{track:slug}/download', TrackDownloadController::class)
    ->middleware('auth')
    ->name('music.tracks.download');
Route::post('/music/tracks/{track:slug}/reviews', [TrackReviewController::class, 'store'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('music.tracks.reviews.store');
// The 🙌 reaction (client-confirmed, 2026-09-02) — independent of the
// comment above: its own table/model (App\Models\Reaction), never a
// repurposed Review.rating. Same auth/throttle gate as the comment route.
Route::post('/music/tracks/{track:slug}/reactions', [TrackReactionController::class, 'toggle'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('music.tracks.reactions.toggle');

// Native playback (see TrackStreamController's own docblock) — public, no
// auth middleware, since guests must be able to reach it too; the guest
// 30-second truncation and the registered daily-quota check both happen
// inside the controller itself. The completion beacon is auth-only: it is
// the sole writer of a registered user's daily listen count.
Route::get('/music/tracks/{track:slug}/stream', TrackStreamController::class)->name('music.tracks.stream');
Route::post('/music/tracks/{track:slug}/listen-complete', TrackListenController::class)
    ->middleware(['auth', 'throttle:20,1'])
    ->name('music.tracks.listen-complete');

// The Music landing page's autoplay track (client-confirmed 2026-09-16) —
// deliberately its own route with no {track} parameter at all, rather than
// a bypass flag on the stream route above: see
// MusicLandingAutoplayStreamController's own docblock for why. Public, no
// auth middleware — every visitor, guest or registered, gets the full file
// with none of TrackStreamController's guest/quota restrictions.
Route::get('/music/landing-autoplay/stream', MusicLandingAutoplayStreamController::class)
    ->name('music.landing-autoplay.stream');

// Digital-only cart/checkout for Music purchases (Single/Album — see
// CartSession's docblock for why the cart itself is session-only, never a
// DB row, until checkout). No shipping anywhere in this flow — there's
// nothing to fulfil beyond payment + entitlement issuance (handled by the
// existing Stripe webhook, unchanged here). Guest and registered purchasers
// both go through the same routes; only the guest info step differs.
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
Route::get('/cart', [CartController::class, 'show'])->name('cart.show');

Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout', [CheckoutController::class, 'process'])
    ->middleware('throttle:6,1')
    ->name('checkout.process');
Route::get('/checkout/return/{order:public_id}', [CheckoutController::class, 'returnPage'])->name('checkout.return');

// Phase 4: guest download access, reached only via the one-per-order link
// SendGuestDownloadAccessEmailAction sends once an Order is paid. Two
// independent gates (emailed token possession + purchase-email knowledge) —
// see GuestDownloadController's own docblock — with every actual download
// still going through the existing, unmodified AuthorizeTrackDownloadAction.
Route::get('/downloads/guest/{order:public_id}', [GuestDownloadController::class, 'show'])->name('downloads.guest.show');
Route::post('/downloads/guest/{order:public_id}/verify', [GuestDownloadController::class, 'verify'])
    ->middleware('throttle:6,1')
    ->name('downloads.guest.verify');
Route::get('/downloads/guest/{order:public_id}/items', [GuestDownloadController::class, 'items'])->name('downloads.guest.items');
// withoutScopedBindings(): Order has no tracks() relation for Laravel's
// automatic parent-scoped implicit binding to call (a guest order's
// entitlements can cover a whole Album, not a fixed track list) — the
// controller itself already re-derives which entitlement/token covers this
// exact track for this exact order, so route-level scoping would be
// redundant even if it existed.
Route::get('/downloads/guest/{order:public_id}/tracks/{track:slug}', [GuestDownloadController::class, 'download'])
    ->withoutScopedBindings()
    ->name('downloads.guest.track');
Route::get('/downloads/guest/{order:public_id}/album-zip/{entitlement:public_id}', [GuestDownloadController::class, 'downloadAlbumZip'])
    ->withoutScopedBindings()
    ->name('downloads.guest.album-zip');

// Unified site-wide search (Stage C search integration) — full results page
// (paginated, async region-swap like every other public list page — see
// data-search-region in resources/js/app.js) plus a separate autocomplete
// endpoint attached to the header's own expanding search control. Read-only
// across the 7 approved public content models — see SearchService's own
// docblock. Not throttled itself (a normal page view, like music.index/
// poetry-prose.index above); the higher-frequency suggest endpoint is.
Route::get('/search', [SearchController::class, 'index'])->name('search.index');
Route::get('/search/suggest', [SearchController::class, 'suggest'])
    ->middleware('throttle:60,1')
    ->name('search.suggest');

// A single public Light Post's own minimal detail page — added only so a
// Light Post has a canonical URL a search result can link to (see
// LightPostController's own docblock). Bound on public_id, the same
// convention already used for Order (checkout.return/downloads.guest.show).
Route::get('/light-posts/{lightPost:public_id}', [LightPostController::class, 'show'])->name('light-posts.show');

// Public CMS page viewer (Stage D) — kept last so it never shadows a more
// specific route above; PageController itself 404s anything not published.
Route::get('/{page:slug}', PageController::class)->name('pages.show');
