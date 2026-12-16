<?php

namespace App\Shared\Support\Tools;

use App\Models\Page;
use App\Models\Tool;
use Illuminate\Support\Collection;

/**
 * The published tool guides (Pages with is_tool_guide, served under
 * /tools/{slug}), grouped by topic for the /guides directory and the
 * homepage's Guides section. Guide URLs are never changed here: this only
 * lists them.
 *
 * Topics are matched by slug, so a new guide joins the right group without
 * a schema change; anything unmatched lands in "More guides" rather than
 * disappearing. Each topic names the tool it supports, linked only while
 * that tool is live.
 */
class GuideDirectory
{
    /**
     * key => [title, description, slug matcher, related tool slug]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string|null}>
     */
    public const TOPICS = [
        'image-sizes' => [
            'Social media image sizes',
            'Recommended dimensions, aspect ratios, formats and file sizes for each platform, and how each one crops your image.',
            '/(image-sizes?|thumbnail-size)$/',
            'image-requirements-checker',
        ],
        'image-compression' => [
            'Compress an image to a file size',
            'How to get a photo, signature or screenshot under a specific upload limit while keeping as much quality as possible.',
            '/^compress-image-to-/',
            'exact-image-kb-optimizer',
        ],
        'video-safe-zones' => [
            'Vertical video safe zones',
            'Where the Instagram Reels and YouTube Shorts interface covers a 1080 × 1920 video, measured on real phones.',
            '/safe-zone/',
            'social-video-safe-zone-checker',
        ],
    ];

    /**
     * @return Collection<int, array{key: string, title: string, description: string, tool: Tool|null, guides: Collection<int, Page>}>
     */
    /**
     * The tool a guide belongs to, by the same slug rules as groups().
     */
    public static function toolSlugFor(string $guideSlug): ?string
    {
        foreach (self::TOPICS as [, , $pattern, $toolSlug]) {
            if (preg_match($pattern, $guideSlug)) {
                return $toolSlug;
            }
        }

        return null;
    }

    public function groups(): Collection
    {
        $guides = Page::query()
            ->published()
            ->where('is_tool_guide', true)
            ->with('seo')
            ->get();

        $tools = Tool::query()->live()
            ->whereIn('slug', array_filter(array_column(self::TOPICS, 3)))
            ->get()
            ->keyBy('slug');

        $groups = collect();
        $remaining = $guides;

        foreach (self::TOPICS as $key => [$title, $description, $pattern, $toolSlug]) {
            [$matched, $remaining] = $remaining->partition(fn (Page $page): bool => (bool) preg_match($pattern, $page->slug));

            $groups->push([
                'key' => $key,
                'title' => $title,
                'description' => $description,
                'tool' => $toolSlug ? $tools->get($toolSlug) : null,
                'guides' => $this->sort($key, $matched),
            ]);
        }

        $groups->push([
            'key' => 'more',
            'title' => 'More guides',
            'description' => 'Other practical guides for our tools.',
            'tool' => null,
            'guides' => $remaining->sortBy('title')->values(),
        ]);

        return $groups->filter(fn (array $group): bool => $group['guides']->isNotEmpty())->values();
    }

    public function count(): int
    {
        return Page::query()->published()->where('is_tool_guide', true)->count();
    }

    /**
     * Size targets smallest first (10 KB … 1 MB); overview guides ahead of
     * platform guides; everything else by title.
     *
     * @param  Collection<int, Page>  $guides
     * @return Collection<int, Page>
     */
    private function sort(string $key, Collection $guides): Collection
    {
        $sorted = match ($key) {
            'image-compression' => $guides->sortBy(fn (Page $page): int => self::bytes($page->slug)),
            default => $guides->sortBy(fn (Page $page): string => (preg_match('/^(social-media|1080x1920)/', $page->slug) ? '0' : '1').$page->title),
        };

        return $sorted->values();
    }

    private static function bytes(string $slug): int
    {
        if (! preg_match('/(\d+)(kb|mb)$/', $slug, $m)) {
            return PHP_INT_MAX;
        }

        return (int) $m[1] * ($m[2] === 'mb' ? 1_000_000 : 1_000);
    }
}
