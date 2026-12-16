{{--
    AUTH-001 public registration page — shares the real site header/footer
    chrome (x-layouts.site, same as contact/index.blade.php) rather than
    any client-specific styling. Guest/Registered only: no membership tier,
    no payment step.
--}}
<x-layouts.site :seo="$seo">
    <x-site.header :site-name="$siteName" :tagline="$tagline" :logo="$logo"/>

    <style>
        .auth-page { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #111827; }
        .auth-page main { max-width: 480px; margin: 0 auto; padding: 7rem 1.5rem 4rem; }
        .auth-page h1 { font-size: 2rem; margin: 0 0 1.5rem; }
        .auth-page .status-message { border: 1px solid #a7f3d0; background: #ecfdf5; color: #065f46; padding: 0.75rem 1rem; border-radius: 0.375rem; margin-bottom: 1.5rem; }
        .auth-page .error-list { border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c; padding: 0.75rem 1rem; border-radius: 0.375rem; margin-bottom: 1.5rem; }
        .auth-page .error-list ul { margin: 0; padding-left: 1.25rem; }
        .auth-page form { display: grid; gap: 1rem; }
        .auth-page label { display: block; font-weight: 600; margin-bottom: 0.25rem; }
        .auth-page input { width: 100%; padding: 0.625rem; border: 1px solid #d1d5db; border-radius: 0.375rem; font: inherit; }
        .auth-page .honeypot-field { position: absolute; left: -9999px; height: 0; width: 0; overflow: hidden; }
        .auth-page button[type="submit"] { justify-self: start; padding: 0.625rem 1.5rem; background: #111827; color: #fff; border: none; border-radius: 0.375rem; cursor: pointer; }
        .auth-page .auth-links { margin-top: 1.5rem; font-size: 0.875rem; }
        .auth-page .auth-links a { color: #111827; }
    </style>

    <div class="auth-page">
        <main>
            <h1>Create Your Account</h1>

            @if ($errors->any())
                <div class="error-list">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('register.store') }}">
                @csrf

                {{--
                    Honeypot: a real visitor never sees or fills this in
                    (visually hidden, tabindex -1, no autocomplete) — see
                    RegisteredUserController::store().
                --}}
                <div class="honeypot-field" aria-hidden="true">
                    <label for="hp_website">Website</label>
                    <input type="text" id="hp_website" name="hp_website" tabindex="-1" autocomplete="off">
                </div>

                <div>
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required>
                </div>

                <div>
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required>
                </div>

                <div>
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required>
                </div>

                <div>
                    <label for="password_confirmation">Confirm Password *</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required>
                </div>

                <p style="font-size:0.8125rem;color:#6b7280;">By creating an account you agree to our <a href="/terms-of-service">Terms of Service</a> and confirm you have read our <a href="/privacy-policy">Privacy Policy</a>.</p>

                {{-- Turnstile — verified server-side by RegisteredUserController::store(); its error is in the list above. --}}
                <x-turnstile :guests-only="false" :show-error="false" :action="\App\Http\Controllers\Auth\RegisteredUserController::TURNSTILE_ACTION"/>

                <button type="submit">Create Account</button>
            </form>

            {{-- AUTH-002 (login) lands in a later commit — guarded the same way AppServiceProvider guards password.reset, so this page works standalone until that route exists. --}}
            @if (Route::has('login'))
                <p class="auth-links">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
            @endif
        </main>
    </div>

    <x-site.footer :site-name="$siteName" :tagline="$tagline"/>
</x-layouts.site>
