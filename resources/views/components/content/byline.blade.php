{{--
    Visible authorship and dates for guides, tools and articles.
    - author: the User responsible for the content; falls back to the site
      name (the publisher) when none is recorded. Never a made-up person.
    - published / modified / reviewed: shown only when they exist.
      "Updated" appears only when the content changed at least a day after
      publication; "Last reviewed" is set by the editorial review, which
      never changes the other two dates.
--}}
@props(['author' => null, 'siteName' => config('app.name'), 'published' => null, 'modified' => null, 'reviewed' => null])

@php
    $name = filled($author?->name) ? $author->name : $siteName;
    $showModified = $modified && (! $published || $modified->gt($published->copy()->addDay()));
@endphp

<p {{ $attributes->merge(['class' => 'text-sm text-brand-navy/60']) }} data-byline>
    By <a href="{{ url('/about') }}" class="font-semibold text-brand-navy/80 underline-offset-2 hover:underline">{{ $name }}</a>
    @if ($published)
        <span aria-hidden="true">·</span> Published <time datetime="{{ $published->toDateString() }}">{{ $published->format('j F Y') }}</time>
    @endif
    @if ($showModified)
        <span aria-hidden="true">·</span> Updated <time datetime="{{ $modified->toDateString() }}">{{ $modified->format('j F Y') }}</time>
    @endif
    @if ($reviewed)
        <span aria-hidden="true">·</span> Last reviewed <time datetime="{{ $reviewed->toDateString() }}">{{ $reviewed->format('j F Y') }}</time>
    @endif
</p>
