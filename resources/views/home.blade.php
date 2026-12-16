{{--
    WEB-103 — the redesigned Softphoria homepage. The Hero keeps its own
    bespoke markup (a light two-column band: copy, buttons and stats on
    the left, the hero image on the right — stacked on phones); every other
    section renders through the same x-site.sections component the rest of
    the public site uses, so there's no second copy of that rendering
    logic. See HomeController.
--}}
@php
    $heroImageUrl = $hero['media'] ? \Illuminate\Support\Facades\Storage::disk($hero['media']->disk)->url($hero['media']->path) : null;
    $stats = collect($hero['stats'] ?? [])->filter(fn ($stat) => filled($stat['value'] ?? null) && filled($stat['label'] ?? null));
@endphp

<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <main class="flex-1">
    {{--
        Matched to the reference design: a pale ice-blue band (WEB-103 polish:
        a soft left-to-right gradient rather than a flat fill), the hero
        image bleeding off the right edge from lg up (below the
        copy, full-width, on smaller screens), feathered into the band on its
        left via .hero-image-fade. The band is deliberately a shade deeper
        than the reference so it reads as clearly separate from the white
        "Trusted technologies" strip below (no fade into white).
    --}}
    <div class="relative isolate overflow-hidden border-b border-brand-line bg-gradient-to-r from-brand-ice via-brand-ice to-brand-ice-deep">
        <div class="relative z-10 mx-auto grid max-w-7xl items-center px-4 pt-28 pb-8 sm:px-6 sm:pt-32 lg:min-h-[38rem] lg:grid-cols-12 lg:px-8 lg:pt-32 lg:pb-20">
            <div class="lg:col-span-5">
                @if ($hero['eyebrow'])
                    <p class="text-xs font-semibold tracking-[0.2em] text-brand-accent uppercase">{{ $hero['eyebrow'] }}</p>
                @endif
                <h1 class="mt-4 text-4xl leading-[1.08] font-extrabold tracking-tight text-brand-navy [text-wrap:balance] sm:text-5xl xl:text-[3.5rem]">
                    <span class="whitespace-pre-line">{{ $hero['heading'] }}</span>
                    @if ($hero['heading_highlight'])
                        <span class="block text-brand-accent">{{ $hero['heading_highlight'] }}</span>
                    @endif
                </h1>

                @if ($hero['subheading'])
                    <p class="mt-5 max-w-xl text-base leading-relaxed whitespace-pre-line text-brand-ink/75 sm:text-lg">{{ $hero['subheading'] }}</p>
                @endif

                @if (($hero['cta_label'] && $hero['cta_url']) || ($hero['secondary_cta_label'] && $hero['secondary_cta_url']))
                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                        @if ($hero['cta_label'] && $hero['cta_url'])
                            <x-site.button :href="$hero['cta_url']" size="lg">
                                {{ $hero['cta_label'] }} <x-site.arrow class="h-4 w-4"/>
                            </x-site.button>
                        @endif
                        @if ($hero['secondary_cta_label'] && $hero['secondary_cta_url'])
                            <x-site.button :href="$hero['secondary_cta_url']" variant="outline" size="lg" class="sm:min-w-40">
                                {{ $hero['secondary_cta_label'] }}
                            </x-site.button>
                        @endif
                    </div>
                @endif

                @if ($hero['tertiary_label'])
                    @php $playIcon = '<span class="inline-flex h-7 w-7 items-center justify-center rounded-full border-2 border-brand-accent/60 text-brand-accent"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-2.5 w-2.5"><path d="M8 5v14l11-7z"/></svg></span>'; @endphp
                    @if ($hero['tertiary_video'] || $hero['tertiary_embed_url'])
                        <button type="button" data-video-modal-toggle class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-brand-navy transition hover:text-brand-accent">
                            {!! $playIcon !!} {{ $hero['tertiary_label'] }}
                        </button>
                    @elseif ($hero['tertiary_url'])
                        <a href="{{ $hero['tertiary_url'] }}" class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-brand-navy transition hover:text-brand-accent">
                            {!! $playIcon !!} {{ $hero['tertiary_label'] }}
                        </a>
                    @endif
                @endif

                @if ($stats->isNotEmpty())
                    {{-- Hairline dividers between the figures; a top rule separates them from the buttons. --}}
                    <dl class="mt-10 grid max-w-lg grid-cols-3 divide-x divide-brand-navy/10 border-t border-brand-navy/10 pt-6">
                        @foreach ($stats as $stat)
                            <div class="flex min-w-0 flex-col-reverse justify-end px-2.5 first:pl-0 sm:px-6 lg:px-4 xl:px-6">
                                <dt class="mt-1.5 text-xs leading-snug text-brand-muted sm:text-sm">{{ $stat['label'] }}</dt>
                                <dd class="text-base font-extrabold tracking-tight whitespace-nowrap text-brand-navy min-[360px]:text-lg sm:text-[1.75rem] lg:text-2xl xl:text-[1.75rem]">{{ $stat['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </div>

            @if (! $heroImageUrl && $heroTools->isNotEmpty())
                {{-- No hero image: quick links to the live tools fill the right-hand column instead. --}}
                <div class="mt-10 lg:col-span-6 lg:col-start-7 lg:mt-0">
                    <div class="rounded-3xl border border-white/70 bg-white/80 p-3 shadow-xl shadow-brand-navy/5 backdrop-blur sm:p-4">
                        <p class="px-3 pt-2 pb-3 text-xs font-semibold tracking-[0.15em] text-brand-muted uppercase">Popular free tools</p>
                        <ul class="grid gap-1 sm:grid-cols-2">
                            @foreach ($heroTools as $tool)
                                <li>
                                    <a href="{{ $tool->url() }}" class="group flex min-h-16 items-center gap-3 rounded-2xl p-3 transition hover:bg-brand-sky focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-accent">
                                        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-sky text-brand-accent transition group-hover:bg-brand-accent group-hover:text-white" aria-hidden="true">
                                            <x-site.icon :name="$tool->icon ?: 'code'" class="h-5 w-5"/>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-sm font-bold text-brand-navy group-hover:text-brand-accent">{{ $tool->name }}</span>
                                            @if ($tool->category)
                                                <span class="block text-xs text-brand-muted">{{ $tool->category->name }}</span>
                                            @endif
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('tools.index') }}" class="mt-2 flex items-center justify-center gap-1.5 rounded-2xl px-3 py-3 text-sm font-semibold text-brand-accent transition hover:bg-brand-sky">
                            See all free tools <x-site.arrow class="h-3.5 w-3.5"/>
                        </a>
                    </div>
                </div>
            @endif
        </div>

        @if ($heroImageUrl)
            {{--
                From lg up: pinned to the right edge and vertically centred in
                the space below the fixed header, at its natural aspect ratio
                (width-capped) so the artwork's cards and script are never
                cropped at any desktop width.
            --}}
            <div class="hero-image-fade lg:absolute lg:top-[calc(50%+2.125rem)] lg:right-0 lg:w-[58%] lg:max-w-[56rem] lg:-translate-y-1/2">
                <x-media.picture
                    :media="$hero['media']"
                    sizes="(min-width: 1024px) min(58vw, 56rem), 100vw"
                    alt="{{ $hero['media']->alt_text ?: '' }}"
                    class="h-auto w-full"
                    fetchpriority="high"
                />
            </div>
        @endif
    </div>

    @if ($sections->isNotEmpty())
        <x-site.sections :sections="$sections"/>
    @endif
    </main>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>

    @if ($hero['tertiary_video'] || $hero['tertiary_embed_url'])
        <div data-video-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-black/80 p-4">
            <div class="relative w-full max-w-3xl">
                <button type="button" data-video-modal-close aria-label="Close video" class="absolute -top-10 right-0 text-white transition hover:text-brand-accent-light">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-7 w-7"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
                @if ($hero['tertiary_video'])
                    <video data-video-modal-player controls playsinline preload="none" class="aspect-video w-full rounded-lg bg-black">
                        <source src="{{ route('media.watch', $hero['tertiary_video']) }}" type="{{ $hero['tertiary_video']->mime_type }}">
                    </video>
                @else
                    <iframe
                        data-video-modal-iframe
                        data-src="{{ $hero['tertiary_embed_url'] }}"
                        class="aspect-video w-full rounded-lg bg-black"
                        allow="autoplay; fullscreen; picture-in-picture"
                        allowfullscreen
                        frameborder="0"
                    ></iframe>
                @endif
            </div>
        </div>
    @endif
</x-layouts.site>
