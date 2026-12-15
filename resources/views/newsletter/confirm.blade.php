{{-- GET /newsletter/confirm/{token} (NewsletterController::show). Read-only:
showing this page never subscribes anyone — only the button's POST does,
so an email security scanner that opens the link changes nothing. A plain
HTML form, no JavaScript needed. --}}
<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <main class="mx-auto max-w-xl px-4 pt-32 pb-24 text-center sm:px-6 lg:px-8">
        @if ($state === \App\Enums\NewsletterConfirmationTokenState::Valid)
            <h1 class="text-3xl font-bold text-brand-navy sm:text-4xl">Confirm Your Subscription</h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600">
                Please press the button below to confirm you'd like to receive our newsletter. If you didn't sign up, simply close this page — you won't be subscribed.
            </p>

            <form method="POST" action="{{ route('newsletter.confirm.store') }}" class="mt-8">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <button type="submit" class="inline-block rounded-md bg-brand-accent px-6 py-3 text-base font-semibold text-white transition hover:bg-brand-accent-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-accent focus-visible:ring-offset-2">
                    Confirm Subscription
                </button>
            </form>
        @else
            <h1 class="text-3xl font-bold text-brand-navy sm:text-4xl">
                {{ $state === \App\Enums\NewsletterConfirmationTokenState::Expired ? 'Link Expired' : 'Link Invalid or Already Used' }}
            </h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600">
                @if ($state === \App\Enums\NewsletterConfirmationTokenState::Expired)
                    This confirmation link has expired. Submit your email through the newsletter signup form again to receive a new link.
                @else
                    This confirmation link is invalid or has already been used. If you've already confirmed, you're all set. Otherwise, submit your email through the newsletter signup form again to receive a new link.
                @endif
            </p>

            <a href="{{ route('home') }}" class="mt-6 inline-block rounded-md bg-brand-accent px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-accent-dark">
                Back to Home
            </a>
        @endif
    </main>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>
</x-layouts.site>
