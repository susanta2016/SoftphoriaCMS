{{-- GET /newsletter/confirm/{token} (NewsletterController::show). Read-only:
showing this page never subscribes anyone — only the button's POST does,
so an email security scanner that opens the link changes nothing. A plain
HTML form, no JavaScript needed. --}}
<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <main class="mx-auto max-w-xl px-4 pt-32 pb-24 text-center sm:px-6 lg:px-8">
        @if ($state === \App\Enums\NewsletterConfirmationTokenState::Valid)
            <span class="inline-flex h-14 w-14 items-center justify-center rounded-full bg-brand-gold/10 text-brand-gold" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-7 w-7">
                    <path d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>

            <h1 class="mt-6 font-serif text-3xl text-brand-navy sm:text-4xl">Confirm Your Subscription</h1>
            <p class="mt-4 text-base leading-relaxed text-brand-navy/80">
                Please press the button below to confirm you'd like to receive our newsletter. If you didn't sign up, simply close this page — you won't be subscribed.
            </p>

            <form method="POST" action="{{ route('newsletter.confirm.store') }}" class="mt-8">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <button type="submit" class="inline-block rounded-md bg-brand-gold px-6 py-3 text-base font-semibold text-white transition hover:bg-brand-gold-light focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-gold focus-visible:ring-offset-2">
                    Confirm Subscription
                </button>
            </form>
        @else
            <h1 class="font-serif text-3xl text-brand-navy sm:text-4xl">
                {{ $state === \App\Enums\NewsletterConfirmationTokenState::Expired ? 'Link Expired' : 'Link Invalid or Already Used' }}
            </h1>
            <p class="mt-4 text-base leading-relaxed text-brand-navy/80">
                @if ($state === \App\Enums\NewsletterConfirmationTokenState::Expired)
                    This confirmation link has expired. Submit your email through the newsletter signup form again to receive a new link.
                @else
                    This confirmation link is invalid or has already been used. If you've already confirmed, you're all set. Otherwise, submit your email through the newsletter signup form again to receive a new link.
                @endif
            </p>

            <a href="{{ route('home') }}" class="mt-6 inline-block rounded-md bg-brand-gold px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-gold-light">
                Back to Home
            </a>
        @endif
    </main>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>
</x-layouts.site>
