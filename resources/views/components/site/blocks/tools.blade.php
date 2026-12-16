{{--
    The Free Tools section type: every live tool (featured first, then sort
    order) as the same cards the /tools hub uses, with the hub's instant
    search when content_json.show_search is on (resources/js/tools/hub.js),
    and an optional note under the grid (content_json.note), e.g. how the
    tools handle visitors' files. Hidden while Tools is switched off or no
    tool is live.
--}}
@props(['section', 'content', 'first' => false])

@php
    $tools = app(\App\Shared\Support\Features\Features::class)->enabled('tools')
        ? \App\Models\Tool::query()->live()->ordered()->with('category')->get()
            ->sortByDesc(fn ($tool) => (int) $tool->is_featured)->values()
        : collect();
    $showSearch = ($content['show_search'] ?? true) && $tools->count() > 1;
    $headingId = 'tools-heading-'.$section->id;
@endphp

@if ($tools->isNotEmpty())
    <x-site.band :background="$content['background'] ?? 'white'" :anchor="$content['anchor'] ?? null">
        <div data-tools-hub>
            <x-site.section-heading
                :eyebrow="$content['eyebrow'] ?? null"
                :heading="$content['heading'] ?? null"
                :description="$content['description'] ?? null"
                :link-label="$content['link_label'] ?? null"
                :link-url="($content['link_url'] ?? null) ?: route('tools.index')"
            />

            @if ($showSearch)
                @once
                    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
                        @vite(['resources/js/tools/hub.js'])
                    @endif
                @endonce
                <form class="mt-8 max-w-xl" role="search" data-tools-search-form>
                    <label for="home-tools-search-{{ $section->id }}" class="sr-only">Search the free tools</label>
                    <div class="flex items-center gap-3 rounded-2xl border border-brand-navy/10 bg-white px-4 py-1 text-brand-navy shadow-sm focus-within:ring-2 focus-within:ring-brand-accent">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-5 w-5 shrink-0 text-brand-navy/40" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                        <input id="home-tools-search-{{ $section->id }}" type="search" placeholder="Search tools, e.g. image, subtitle, SEO…" autocomplete="off"
                               class="w-full border-0 bg-transparent py-3 text-base placeholder:text-brand-navy/40 focus:ring-0 focus:outline-none" data-tools-search>
                    </div>
                </form>
                <p class="sr-only" aria-live="polite" data-tools-status></p>
            @endif

            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3" data-tools-list>
                @foreach ($tools as $tool)
                    <x-tool.card :tool="$tool" heading-level="h3"/>
                @endforeach
            </div>

            @if ($showSearch)
                <p class="mt-8 rounded-2xl bg-brand-mist p-6 text-center text-brand-navy/70" hidden data-tools-empty>
                    No tools match your search. <a href="{{ route('tools.index') }}" class="font-semibold text-brand-accent hover:text-brand-accent-dark">See all tools</a>
                </p>
            @endif

            @if (filled($content['note'] ?? null))
                <p class="mt-8 flex items-start gap-3 rounded-2xl border border-brand-accent/15 bg-brand-sky/50 p-5 text-sm leading-relaxed text-brand-navy/80">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="mt-0.5 h-5 w-5 shrink-0 text-brand-accent" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span>{{ $content['note'] }}</span>
                </p>
            @endif
        </div>
    </x-site.band>
@endif
