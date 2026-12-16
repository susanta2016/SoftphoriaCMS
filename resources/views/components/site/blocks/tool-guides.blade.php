{{--
    The Tool Guides section type: the published tool guides grouped by topic
    (GuideDirectory, the same grouping as /guides), each topic showing its
    first few guides and a link to the rest. Hidden while Tools is switched
    off or no guide is published.
--}}
@props(['section', 'content', 'first' => false])

@php
    $groups = app(\App\Shared\Support\Features\Features::class)->enabled('tools')
        ? app(\App\Shared\Support\Tools\GuideDirectory::class)->groups()
        : collect();
    $perGroup = 4;
@endphp

@if ($groups->isNotEmpty())
    <x-site.band :background="$content['background'] ?? 'tint'" :anchor="$content['anchor'] ?? null">
        <x-site.section-heading
            :eyebrow="$content['eyebrow'] ?? null"
            :heading="$content['heading'] ?? null"
            :description="$content['description'] ?? null"
            :link-label="$content['link_label'] ?? null"
            :link-url="($content['link_url'] ?? null) ?: route('guides.index')"
        />

        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            @foreach ($groups as $group)
                <section class="flex h-full flex-col rounded-2xl border border-brand-navy/8 bg-white p-6 shadow-sm shadow-brand-navy/5" aria-labelledby="home-guides-{{ $section->id }}-{{ $group['key'] }}">
                    <h3 id="home-guides-{{ $section->id }}-{{ $group['key'] }}" class="text-lg font-bold text-brand-navy">{{ $group['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-brand-navy/70">{{ $group['description'] }}</p>
                    <ul class="mt-4 space-y-2">
                        @foreach ($group['guides']->take($perGroup) as $guide)
                            <li>
                                <a href="{{ $guide->url() }}" class="inline-flex items-start gap-2 text-sm font-medium text-brand-navy transition hover:text-brand-accent">
                                    <x-site.arrow class="mt-1 h-3 w-3 shrink-0 text-brand-accent"/>
                                    <span>{{ $guide->title }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-auto flex flex-wrap gap-x-5 gap-y-2 pt-5 text-sm font-semibold">
                        @if ($group['guides']->count() > $perGroup)
                            <a href="{{ route('guides.index') }}#{{ $group['key'] }}" class="text-brand-accent hover:text-brand-accent-dark">All {{ $group['guides']->count() }} guides</a>
                        @endif
                        @if ($group['tool'])
                            <a href="{{ $group['tool']->url() }}" class="text-brand-navy/70 hover:text-brand-accent">Open the tool</a>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>
    </x-site.band>
@endif
