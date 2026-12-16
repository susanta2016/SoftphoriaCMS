@props(['siteName' => null, 'tagline' => null])

@php
    $siteName = $siteName ?: config('app.name');
    $settings = app(\App\Shared\Services\Settings\SettingsRepository::class);

    $footerLogoMediaId = $settings->get('footer', 'logo_media_id');
    $footerLogo = $footerLogoMediaId ? \App\Models\Media::find($footerLogoMediaId) : null;
    // WEB-102: no fabricated Softphoria tagline here — an empty setting
    // just omits the subheading line rather than guessing at company copy.
    $footerSubheading = $settings->get('footer', 'subheading');

    $socialLinks = \App\Models\SocialLink::query()
        ->with('icon')
        ->where('is_enabled', true)
        ->orderBy('sort_order')
        ->get();

    $footerMenus = \App\Models\Menu::query()
        ->whereIn('slug', ['footer-navigation', 'footer-legal'])
        ->where('is_active', true)
        ->with(['items' => fn ($query) => $query
            ->whereNull('parent_id')
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->with(['children' => fn ($children) => $children
                ->where('is_enabled', true)
                ->orderBy('sort_order')]),
        ])
        ->get()
        ->keyBy('slug');

    // Links to a switched-off frontend feature (Features Activation) are
    // dropped so the footer never points at a 404.
    $features = app(\App\Shared\Support\Features\Features::class);
    $visible = fn ($items) => $items->reject(fn ($item) => $features->hidesLink($item->resolvedUrl()))->values();
    $footerSections = $visible($footerMenus->get('footer-navigation')?->items ?? collect())
        ->each(fn ($section) => $section->setRelation('children', $visible($section->children)));
    $newsletterOn = $features->enabled('newsletter');
    // WEB-103: the bottom bar's small links (Privacy Policy, Terms, Sitemap)
    // — their own flat menu so they're editable in Menus like everything else.
    $legalLinks = $visible($footerMenus->get('footer-legal')?->items ?? collect());

    $footerBackgroundMediaId = $settings->get('footer', 'background_media_id');
    $footerBackgroundMedia = $footerBackgroundMediaId ? \App\Models\Media::find($footerBackgroundMediaId) : null;
    $footerBackgroundUrl = $footerBackgroundMedia
        ? \Illuminate\Support\Facades\Storage::disk($footerBackgroundMedia->disk)->url($footerBackgroundMedia->path)
        : null;

    $footerCopyrightText = $settings->get('footer', 'copyright_text')
        ?: '© {year} '.$siteName.'. All rights reserved.';
    $footerCopyrightText = str_replace('{year}', now()->year, $footerCopyrightText);
@endphp

{{--
    WEB-103 redesign — brand column, the Footer Navigation menu's groups
    (e.g. Services / Company / Expertise), a Follow Us column (social links
    + the newsletter signup), and a bottom bar with the copyright, the
    Footer Legal Links menu. (Cookie choices are reopened from the
    bottom-left Consent Preferences button — see x-site.cookie-consent.)

    WEB-103 polish: a very dark navy band (darker than the Expertise
    section) with light text and blue link hovers. The Footer Logo setting
    sits directly on the navy, so it should be a light version (one is
    kept in database/seeders/assets/brand/). Social icons blend with
    `screen`, so an icon uploaded as a white glyph on a black disc shows
    as just the glyph. An optional footer background image is kept as a faint
    texture only. The site's email/phone are deliberately not printed here
    — they're only ever shown masked (x-site.contact-info) to stop address
    harvesting. Extra bottom padding on phones keeps the floating Contact
    Us button (x-site.contact-widget) clear of the last row.
--}}
<footer class="relative isolate mt-auto overflow-hidden bg-brand-navy-dark text-white">
    @if ($footerBackgroundUrl)
        <div class="absolute inset-0 -z-10 bg-cover bg-center bg-no-repeat opacity-10" style="background-image: url('{{ $footerBackgroundUrl }}')" aria-hidden="true"></div>
    @endif
    <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-px bg-gradient-to-r from-transparent via-brand-accent/60 to-transparent" aria-hidden="true"></div>

    <div class="mx-auto max-w-7xl px-4 pt-16 pb-24 sm:px-6 sm:pb-8 lg:px-8 lg:pt-20">
        <div class="grid gap-12 lg:grid-cols-12 lg:gap-8">
            <div class="lg:col-span-4">
                <a href="{{ route('home') }}" class="inline-block rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
                    @if ($footerLogo)
                        <img
                            src="{{ \Illuminate\Support\Facades\Storage::disk($footerLogo->disk)->url($footerLogo->path) }}"
                            alt="{{ $siteName }}"
                            class="h-11 w-auto max-w-[240px] object-contain"
                        >
                    @else
                        <x-site.brand-mark :site-name="$siteName" :tagline="$tagline" :on-dark="true"/>
                    @endif
                </a>
                @if ($footerSubheading)
                    <p class="mt-5 max-w-xs text-[0.9375rem] leading-relaxed text-white/70">
                        {{ $footerSubheading }}
                    </p>
                @endif
            </div>

            {{-- Menu groups + the Follow Us column share the remaining width evenly, however many groups the Footer Navigation menu has. --}}
            <div class="grid grid-cols-2 gap-x-8 gap-y-10 sm:grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] lg:col-span-8">
                @foreach ($footerSections as $section)
                    <div>
                        <h3 class="text-sm font-semibold tracking-wide text-white">{{ $section->label }}</h3>
                        <ul class="mt-5 space-y-3">
                            @foreach ($section->children as $link)
                                <li><a href="{{ $link->resolvedUrl() ?? '#' }}" class="text-[0.9375rem] text-white/65 transition hover:text-brand-accent-light">{{ $link->label }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <div id="newsletter-subscribe" class="col-span-2 scroll-mt-24 sm:col-span-1">
                    @if ($socialLinks->isNotEmpty())
                        <h3 class="text-sm font-semibold tracking-wide text-white">{{ $settings->get('footer', 'social_heading') ?: 'Follow Us' }}</h3>
                        <div class="mt-5 flex flex-wrap gap-2.5">
                            @foreach ($socialLinks as $link)
                                <a href="{{ $link->url }}" aria-label="{{ $link->label }}" target="_blank" rel="noopener" class="inline-flex h-10 w-10 items-center justify-center overflow-hidden rounded-full bg-white/10 text-white ring-1 ring-white/10 transition hover:bg-brand-accent hover:ring-brand-accent focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                    @if ($link->icon)
                                        <img
                                            src="{{ \Illuminate\Support\Facades\Storage::disk($link->icon->disk)->url($link->icon->path) }}"
                                            alt=""
                                            class="h-full w-full rounded-full object-cover mix-blend-screen"
                                        >
                                    @else
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4" aria-hidden="true">
                                            <path d="M10 13a5 5 0 0 0 7.07 0l2.83-2.83a5 5 0 0 0-7.07-7.07L11.5 4.5" stroke-linecap="round" stroke-linejoin="round"/>
                                            <path d="M14 11a5 5 0 0 0-7.07 0L4.1 13.83a5 5 0 0 0 7.07 7.07l1.36-1.36" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($newsletterOn)
                    <h3 @class(['text-sm font-semibold tracking-wide text-white', 'mt-8' => $socialLinks->isNotEmpty()])>{{ $settings->get('footer', 'newsletter_heading') ?: 'Newsletter' }}</h3>
                    @if (session('newsletter_status'))
                        <p class="mt-4 rounded-md border border-brand-accent-light/30 bg-white/5 px-3 py-2.5 text-sm text-white/90">
                            {{ session('newsletter_status') }}
                        </p>
                    @else
                        <form method="POST" action="{{ route('newsletter.subscribe') }}" class="mt-4 max-w-sm">
                            @csrf
                            {{-- Honeypot — see NewsletterController::subscribe(). --}}
                            <div style="position:absolute;left:-9999px;height:0;width:0;overflow:hidden" aria-hidden="true">
                                <label for="footer-newsletter-hp_website">Website</label>
                                <input type="text" id="footer-newsletter-hp_website" name="hp_website" tabindex="-1" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore>
                            </div>
                            {{-- Time trap: when this form was served (encrypted) — see FormTimeTrap / NewsletterController::subscribe(). --}}
                            <input type="hidden" name="{{ \App\Shared\Support\Spam\FormTimeTrap::FIELD }}" value="{{ app(\App\Shared\Support\Spam\FormTimeTrap::class)->issue() }}">
                            <div @class([
                                'flex overflow-hidden rounded-md border bg-white/5 transition focus-within:border-brand-accent-light',
                                'border-red-400' => $errors->has('email'),
                                'border-white/15' => ! $errors->has('email'),
                            ])>
                                <label for="footer-newsletter-email" class="sr-only">Email address</label>
                                <input
                                    id="footer-newsletter-email"
                                    name="email"
                                    type="email"
                                    value="{{ old('email') }}"
                                    placeholder="Your email"
                                    required
                                    class="w-full min-w-0 border-0 bg-transparent px-3 py-2.5 text-sm text-white placeholder:text-white/45 focus:outline-none"
                                >
                                <button type="submit" aria-label="Subscribe" class="shrink-0 bg-brand-accent px-3.5 py-2.5 text-white transition hover:bg-brand-blue focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white">
                                    <x-site.arrow class="h-4 w-4"/>
                                </button>
                            </div>
                            @error('email')
                                <p class="mt-2 text-xs text-red-300">{{ $message }}</p>
                            @enderror

                            {{-- Turnstile — verified server-side by NewsletterController. --}}
                            <x-turnstile class="mt-3" :guests-only="false" error-class="text-red-300" :action="\App\Http\Controllers\NewsletterController::TURNSTILE_ACTION" :error-key="\App\Http\Controllers\NewsletterController::TURNSTILE_ERROR_KEY"/>
                        </form>
                    @endif
                    @endif
                </div>
            </div>
        </div>

        <div class="mt-14 flex flex-col gap-4 border-t border-white/10 pt-7 text-sm text-white/60 sm:flex-row sm:items-center sm:justify-between">
            <p>{{ $footerCopyrightText }}</p>
            <ul class="flex flex-wrap items-center gap-x-6 gap-y-2">
                @foreach ($legalLinks as $link)
                    <li><a href="{{ $link->resolvedUrl() ?? '#' }}" class="transition hover:text-brand-accent-light">{{ $link->label }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</footer>
