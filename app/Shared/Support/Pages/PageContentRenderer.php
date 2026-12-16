<?php

namespace App\Shared\Support\Pages;

use App\Enums\PageStatus;
use App\Filament\Support\Seo\SeoFields;
use App\Models\Media;
use App\Models\Page;
use App\Models\Tool;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Seo\SchemaOrg;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Tools\GuideDirectory;
use Illuminate\Contracts\View\View;

/**
 * The single place that turns a Page's structured sections into markup —
 * used by both the public CMS page route (PageController) and the
 * admin-only preview route (PreviewPageController), so a page always
 * previews exactly what visitors will see: the real site header/footer
 * chrome (same as HomeController/home.blade.php), not a bare document.
 *
 * Exception: whichever page is currently selected as Website Setup's
 * Maintenance Page renders standalone, with no header/footer, everywhere
 * it's shown (its own public URL, an admin preview, and the actual
 * maintenance-mode 503 display via CheckMaintenanceMode) — its whole point
 * is to stand in when the rest of the site may be down, so it must never
 * link out to normal nav/footer chrome that could itself be broken.
 */
class PageContentRenderer
{
    public function render(Page $page): View
    {
        $page->loadMissing([
            'sections' => fn ($query) => $query->orderBy('sort_order'),
            'featuredImage',
            'seo',
            'author',
        ]);

        $settings = app(SettingsRepository::class);
        $general = $settings->all('general');

        $isMaintenancePage = ((int) ($general['maintenance_page_id'] ?? 0)) === $page->id;

        $siteName = ($general['site_name'] ?? null) ?: config('app.name');
        $tagline = $general['tagline'] ?? null;
        $logoMediaId = $general['logo_media_id'] ?? null;
        $logo = $logoMediaId ? Media::find($logoMediaId) : null;

        $seo = SeoTagBuilder::build($page->seo, [
            'title' => $page->title,
            'description' => $page->summary,
            'canonical' => SeoFields::autoCanonicalUrl($page->publicPath()),
            'image' => $page->featuredImage ?? self::guideToolImage($page),
            'type' => 'article',
            'published_at' => $page->publish_at ?? $page->created_at,
            'modified_at' => $page->updated_at,
            'author_name' => $page->author?->name,
        ], $general);

        // A tool guide (served at /tools/{slug}) also gets its trail,
        // Home → Tools → page, beside the default Article — unless the page
        // has hand-set structured data, which always wins as-is.
        if ($page->is_tool_guide && blank($page->seo?->structured_data)) {
            $article = $seo['structured_data'];
            unset($article['@context']);
            $seo['structured_data'] = [
                '@context' => 'https://schema.org',
                '@graph' => [$article, SchemaOrg::breadcrumbs([['Tools', route('tools.index')], [$page->title, $seo['canonical']]])],
            ];
        }

        // An unpublished page (admin preview) is never indexable, whatever
        // its own saved SEO robots value says — same rule the preview
        // banner/title prefix below enforce.
        if ($page->status !== PageStatus::Published) {
            $seo['robots'] = 'noindex, nofollow';
            $seo['title'] = 'Preview: '.$seo['title'];
        }

        return view('pages.show', [
            'page' => $page,
            'seo' => $seo,
            'siteName' => $siteName,
            'tagline' => $tagline,
            'logo' => $logo,
            'showChrome' => ! $isMaintenancePage,
        ]);
    }

    /**
     * A tool guide without its own image shares its tool's screenshot.
     */
    private static function guideToolImage(Page $page): ?Media
    {
        if (! $page->is_tool_guide || ! ($slug = GuideDirectory::toolSlugFor($page->slug))) {
            return null;
        }

        return Tool::query()->live()->where('slug', $slug)->with('seo.ogImage')->first()?->seo?->ogImage;
    }
}
