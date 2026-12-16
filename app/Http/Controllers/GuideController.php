<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesSiteChrome;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Seo\SchemaOrg;
use App\Shared\Support\Seo\SeoTagBuilder;
use App\Shared\Support\Tools\GuideDirectory;
use Illuminate\Contracts\View\View;

/**
 * /guides: a directory of every published tool guide, grouped by topic.
 * The guides themselves stay at their existing /tools/{slug} URLs; this
 * page only lists them. 404s while Tools is switched off (route middleware),
 * because the guides themselves do too.
 */
class GuideController extends Controller
{
    use ResolvesSiteChrome;

    public const TITLE = 'Guides for images, video and websites';

    public const INTRO = 'Practical guides that go with our free tools: image sizes for each social platform, how to get an image under an exact file size, and where the Reels and Shorts interface covers a vertical video.';

    public function __invoke(GuideDirectory $directory, SettingsRepository $settings): View
    {
        $chrome = $this->siteChrome($settings);
        $groups = $directory->groups();

        return view('guides.index', $chrome + [
            'groups' => $groups,
            'title' => self::TITLE,
            'intro' => self::INTRO,
            'seo' => SeoTagBuilder::build(null, [
                'title' => "Free Guides: Image Sizes, Compression & Safe Zones | {$chrome['siteName']}",
                'description' => 'Guides to social media image sizes, compressing an image to an exact KB size, and Reels and Shorts safe zones, each linked to a free tool.',
                'canonical' => route('guides.index'),
                'force_canonical' => true,
                'type' => 'website',
                'structured_data' => SchemaOrg::collectionPage(
                    self::TITLE,
                    route('guides.index'),
                    [['Guides', route('guides.index')]],
                    $groups->flatMap(fn (array $group) => $group['guides'])->map(fn ($page): array => [$page->title, $page->url()])->values()->all(),
                ),
            ], $chrome['general']),
        ]);
    }
}
