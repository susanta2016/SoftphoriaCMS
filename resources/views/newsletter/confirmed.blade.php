{{-- POST /newsletter/confirm result (NewsletterController::confirm). --}}
<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <main class="mx-auto max-w-xl px-4 pt-32 pb-24 text-center sm:px-6 lg:px-8">
        @if ($confirmed)
            <h1 class="text-3xl font-bold text-brand-navy sm:text-4xl">Subscription Confirmed</h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600">You're all set — you'll now receive our newsletter.</p>
        @else
            <h1 class="text-3xl font-bold text-brand-navy sm:text-4xl">We Couldn't Confirm This Subscription</h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600">
                This confirmation link is invalid, has already been used, or has expired. If you've already confirmed, you're all set. Otherwise, submit your email through the newsletter signup form again to receive a new link.
            </p>
        @endif

        <a href="{{ route('home') }}" class="mt-6 inline-block rounded-md bg-brand-accent px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-accent-dark">
            Back to Home
        </a>
    </main>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>
</x-layouts.site>
