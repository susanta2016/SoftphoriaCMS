{{--
    /guides: every published tool guide grouped by topic (GuideDirectory),
    each group linked to the free tool it supports. Guides keep their own
    /tools/{slug} URLs.
--}}
<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <main class="flex-1">
        <header class="relative isolate overflow-hidden bg-gradient-to-br from-brand-navy-dark via-brand-navy to-brand-accent-dark pt-32 pb-16 text-white sm:pt-40 sm:pb-20">
            <div class="pointer-events-none absolute -top-24 -right-24 -z-10 h-[28rem] w-[28rem] rounded-full bg-brand-accent/40 blur-3xl" aria-hidden="true"></div>
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <x-blog.breadcrumbs :items="[['label' => 'Guides', 'url' => route('guides.index')]]" :dark="true"/>
                <h1 class="mt-6 max-w-3xl text-4xl leading-tight font-bold tracking-tight sm:text-5xl">{{ $title }}</h1>
                <p class="mt-5 max-w-2xl text-lg leading-relaxed text-white/75">{{ $intro }}</p>

                @if ($groups->count() > 1)
                    <nav class="mt-8 flex flex-wrap gap-2" aria-label="Guide topics">
                        @foreach ($groups as $group)
                            <a href="#{{ $group['key'] }}" class="rounded-full bg-white/10 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/20 transition hover:bg-white hover:text-brand-navy">
                                {{ $group['title'] }} <span class="text-white/60">({{ $group['guides']->count() }})</span>
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </header>

        @if ($groups->isEmpty())
            <section class="mx-auto max-w-3xl px-4 py-24 text-center sm:px-6">
                <h2 class="text-2xl font-bold text-brand-navy">Guides are on the way</h2>
                <p class="mt-3 text-brand-navy/70">In the meantime, try our <a href="{{ route('tools.index') }}" class="font-semibold text-brand-accent hover:text-brand-accent-dark">free tools</a>.</p>
            </section>
        @else
            @foreach ($groups as $group)
                <section id="{{ $group['key'] }}" @class(['scroll-mt-24 py-16 sm:py-20', 'bg-white' => $loop->odd, 'bg-brand-mist' => $loop->even]) aria-labelledby="{{ $group['key'] }}-heading">
                    <div class="mx-auto max-w-6xl px-4 sm:px-6">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                            <div class="max-w-2xl">
                                <h2 id="{{ $group['key'] }}-heading" class="text-3xl font-bold tracking-tight text-brand-navy">{{ $group['title'] }}</h2>
                                <p class="mt-3 text-brand-navy/70">{{ $group['description'] }}</p>
                            </div>
                            @if ($group['tool'])
                                <a href="{{ $group['tool']->url() }}" class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-brand-accent px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-accent-dark">
                                    Open the {{ $group['tool']->name }} <x-site.arrow class="h-3.5 w-3.5"/>
                                </a>
                            @endif
                        </div>

                        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($group['guides'] as $guide)
                                <li class="group relative flex h-full flex-col rounded-2xl border border-brand-navy/8 bg-white p-5 shadow-sm shadow-brand-navy/5 transition hover:border-brand-accent/30 hover:shadow-lg">
                                    <h3 class="font-bold text-brand-navy transition group-hover:text-brand-accent">
                                        <a href="{{ $guide->url() }}" class="after:absolute after:inset-0 focus:outline-none focus-visible:after:rounded-2xl focus-visible:after:ring-2 focus-visible:after:ring-brand-accent">{{ $guide->title }}</a>
                                    </h3>
                                    @if ($guide->summary)
                                        <p class="mt-2 text-sm leading-relaxed text-brand-navy/70">{{ $guide->summary }}</p>
                                    @endif
                                    <span class="mt-auto inline-flex items-center gap-1.5 pt-4 text-sm font-semibold text-brand-accent" aria-hidden="true">
                                        Read guide <x-site.arrow class="h-3.5 w-3.5 transition group-hover:translate-x-1"/>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endforeach
        @endif
    </main>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>
</x-layouts.site>
