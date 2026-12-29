<?php

namespace App\Actions\Page;

use App\Enums\PageStatus;
use App\Models\PageRedirect;
use Illuminate\Http\RedirectResponse;

/**
 * WEB-101 item G — page_redirects rows are already written automatically
 * (UpdatePageAction, whenever a published page's slug changes) but were
 * never consulted by routing, so visiting an old slug just 404'd. This is
 * the public {page:slug} route's `missing()` fallback (routes/web.php):
 * it only runs once implicit route-model binding has already failed to
 * find a *live* Page with the requested slug, so it can never shadow a
 * normal page view. It also can't loop: it always redirects straight to
 * the target page's *current* slug/URL, which — being a live slug — the
 * primary route resolves directly on the next request without ever
 * reaching this fallback again.
 */
class ResolvePageRedirectAction
{
    /**
     * WordPress-era single-slug URLs Google still crawls (Search Console
     * "Not found (404)" / "Crawled - not indexed"), mapped to their current
     * equivalents. Consulted last, so a live Page or an admin page_redirects
     * row with the same slug always wins.
     */
    public const array LEGACY_PATHS = [
        'contact-us' => '/contact',
        'about-us' => '/about',
        'solutions' => '/services',
        'references' => '/portfolio',
        'feed' => '/blog/feed',
    ];

    public function handle(string $oldSlug): ?RedirectResponse
    {
        $redirect = PageRedirect::query()
            ->where('old_path', $oldSlug)
            ->where('is_active', true)
            ->first();

        if (! $redirect) {
            return isset(self::LEGACY_PATHS[$oldSlug]) ? redirect(self::LEGACY_PATHS[$oldSlug], 301) : null;
        }

        $page = $redirect->page;

        if (! $page || $page->status !== PageStatus::Published) {
            return null;
        }

        $status = (int) $redirect->redirect_type;
        $status = in_array($status, [301, 302, 307, 308], true) ? $status : 301;

        $url = $page->slug === 'home' ? route('home') : $page->url();

        return redirect($url, $status);
    }
}
