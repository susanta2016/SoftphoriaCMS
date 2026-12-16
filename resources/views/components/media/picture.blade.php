{{--
    A Media Library image served from its existing responsive variants
    (AVIF, then WebP, at the widths GenerateImageVariantsJob made), with the
    original upload kept as the <img> fallback. Renders a plain <img> when
    the image has no responsive variants yet, and never uses variants for
    GIF or SVG originals (a variant would drop animation or vector quality).

    The <picture> is display: contents, so it adds no box of its own and
    layout matches a bare <img>. Every other attribute (class, alt, loading,
    fetchpriority…) is passed to the <img>.

    Props: media (App\Models\Media), sizes (the image's rendered width,
    e.g. "(min-width: 1024px) 58vw, 100vw").
--}}
@props(['media', 'sizes' => '100vw'])
@php
    $src = \Illuminate\Support\Facades\Storage::disk($media->disk)->url($media->path);
    $sources = collect();

    if (in_array($media->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $sources = $media->variants
            ->where('type', 'responsive')
            ->sortBy('width')
            ->groupBy('format')
            ->sortBy(fn ($group, string $format): int => $format === 'avif' ? 0 : 1)
            ->map(fn ($group) => $group
                ->map(fn ($variant): string => \Illuminate\Support\Facades\Storage::disk($variant->disk ?: $media->disk)->url($variant->path).' '.$variant->width.'w')
                ->implode(', '));
    }
@endphp
@if ($sources->isEmpty())
    <img src="{{ $src }}" {{ $attributes }}>
@else
    <picture class="contents">
        @foreach ($sources as $format => $srcset)
            <source type="image/{{ $format }}" srcset="{{ $srcset }}" sizes="{{ $sizes }}">
        @endforeach
        <img src="{{ $src }}" {{ $attributes }}>
    </picture>
@endif
