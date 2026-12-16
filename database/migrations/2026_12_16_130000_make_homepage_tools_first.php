<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Makes the homepage tools-first (AdSense remediation, Phase B):
 *
 *  - the Hero now explains the free tools (its agency artwork is replaced by
 *    quick links to the live tools; the image itself stays in the Media
 *    Library);
 *  - new "Free Tools" and "Tool Guides" sections follow the Hero;
 *  - the business content stays, grouped lower down: Services, Portfolio,
 *    Testimonials and the contact call to action;
 *  - "Why Softphoria", "Technologies" and "Our Process" are hidden on the
 *    homepage only (they still show on /services, which reuses them); the
 *    duplicate technology logo strip is hidden the same way, and the
 *    "AI, cloud and growth" spotlight is switched off: each of those
 *    services already has its own page under /services.
 *
 * Nothing is deleted. Every touched row (sections and the home SEO row) is
 * backed up in the settings table first; down() restores them exactly and
 * removes the two sections this migration added.
 */
return new class extends Migration
{
    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_16_homepage_tools_first';

    public function up(): void
    {
        $page = DB::table('pages')->where('slug', 'home')->first();

        if (! $page || $this->backup() !== null) {
            return;
        }

        $sections = DB::table('page_sections')->where('page_id', $page->id)->orderBy('sort_order')->get();
        $seo = DB::table('seo_metadata')->where('seoable_type', (new Page)->getMorphClass())->where('seoable_id', $page->id)->first();

        $backup = [
            'page' => ['summary' => $page->summary],
            'sections' => $sections->map(fn ($section): array => [
                'id' => $section->id,
                'sort_order' => $section->sort_order,
                'is_enabled' => (bool) $section->is_enabled,
                'content_json' => $section->content_json,
            ])->all(),
            'seo' => $seo ? ['id' => $seo->id, 'meta_title' => $seo->meta_title, 'meta_description' => $seo->meta_description] : null,
            'created_section_ids' => [],
        ];

        $now = now();
        $content = fn ($section): array => json_decode((string) $section->content_json, true) ?: [];
        $find = fn (string $type, ?callable $test = null) => $sections->first(
            fn ($section): bool => $section->section_type === $type && ($test === null || $test($content($section))),
        );
        $gallery = fn (string $display) => $find('gallery', fn (array $c): bool => ($c['display'] ?? null) === $display);

        $update = function ($section, array $changes, ?int $sort = null, ?bool $enabled = null) use ($content, $now): void {
            if (! $section) {
                return;
            }

            $values = ['content_json' => json_encode([...$content($section), ...$changes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => $now];
            if ($sort !== null) {
                $values['sort_order'] = $sort;
            }
            if ($enabled !== null) {
                $values['is_enabled'] = $enabled;
            }

            DB::table('page_sections')->where('id', $section->id)->update($values);
        };

        // 0. Hero: what the site offers, in plain words.
        $update($find('hero'), [
            'eyebrow' => 'Free online tools',
            'heading' => 'Free online tools for creators,',
            'heading_highlight' => 'developers and businesses.',
            'subheading' => 'Compress an image to an exact file size, check image and video dimensions for each social platform, validate subtitle files, build campaign links and check a page before launch. No sign-up needed.',
            'cta_label' => 'Browse free tools',
            'cta_url' => '/tools',
            'secondary_cta_label' => 'Read the guides',
            'secondary_cta_url' => '/guides',
            'stats' => [],
            'media_id' => null,
        ], 0);

        // 1–2. New: the tools and the guides.
        $insert = function (string $type, string $title, array $json, int $sort) use ($page, $now, &$backup): void {
            $backup['created_section_ids'][] = DB::table('page_sections')->insertGetId([
                'page_id' => $page->id, 'section_type' => $type, 'title' => $title, 'sort_order' => $sort, 'is_enabled' => true,
                'content_json' => json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        };

        // Save the backup before inserting, so a failure part-way can still be rolled back.
        $this->saveBackup($backup);

        $insert('tools', 'Free tools', [
            'anchor' => 'free-tools',
            'eyebrow' => 'Free tools',
            'heading' => 'Pick a tool and get it done.',
            'description' => 'Each tool does one job well and explains how it works, what it checks and where its limits are.',
            'link_label' => 'View All Tools',
            'link_url' => '/tools',
            'background' => 'white',
            'show_search' => true,
            'note' => 'Every tool except the Website SEO Pre-launch Checker runs entirely in your browser: your images, videos, subtitle files and text are never uploaded to Softphoria. The SEO checker is different because it has to read a public web page: our server fetches the address you enter and returns the report.',
        ], 1);

        $insert('tool_guides', 'Guides', [
            'anchor' => 'guides',
            'eyebrow' => 'Guides',
            'heading' => 'Know the numbers before you upload.',
            'description' => 'Guides to the image sizes, file-size limits and video safe zones the tools check, each linked to the tool that does the work.',
            'link_label' => 'View All Guides',
            'link_url' => '/guides',
            'background' => 'tint',
        ], 2);

        $this->saveBackup($backup);

        // 3. Articles.
        $update($find('blog_posts'), ['eyebrow' => 'From the blog', 'heading' => 'Latest articles.'], 3);

        // 4–7. Business: services, work, what clients say, contact.
        $update($find('services', fn (array $c): bool => ($c['style'] ?? null) !== 'spotlight'), [
            'eyebrow' => 'Softphoria Services',
            'heading' => 'Need a website or software built?',
            'description' => 'Besides the free tools, Softphoria is a web development studio. We design, build and support websites, custom software, cloud infrastructure and integrations.',
        ], 4);
        $update($find('portfolio'), ['limit' => 3], 5);
        $update($find('testimonials'), [], 6);
        $update($find('cta'), [], 7);

        // Off the homepage only; /services keeps showing why/technologies/process.
        $sort = 8;
        foreach (['logos', 'features', 'tech_groups', 'steps'] as $display) {
            $update($gallery($display), ['hide_on_home' => true], $sort++);
        }
        $update($find('services', fn (array $c): bool => ($c['style'] ?? null) === 'spotlight'), [], $sort++, false);

        DB::table('pages')->where('id', $page->id)->update([
            'summary' => 'Free online tools and guides for images, video, subtitles, campaign links and website SEO, from Softphoria, a web development studio.',
            'updated_at' => $now,
        ]);

        if ($seo) {
            DB::table('seo_metadata')->where('id', $seo->id)->update([
                'meta_title' => 'Free Online Tools for Creators & Developers | Softphoria',
                'meta_description' => 'Free tools to compress images to an exact KB size, check image and video sizes for social media, validate subtitles, build UTM links and check SEO.',
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $backup = $this->backup();

        if ($backup === null) {
            return;
        }

        DB::table('page_sections')->whereIn('id', $backup['created_section_ids'] ?? [])->delete();

        foreach ($backup['sections'] as $section) {
            DB::table('page_sections')->where('id', $section['id'])->update([
                'sort_order' => $section['sort_order'],
                'is_enabled' => $section['is_enabled'],
                'content_json' => $section['content_json'],
            ]);
        }

        DB::table('pages')->where('slug', 'home')->update(['summary' => $backup['page']['summary']]);

        if ($backup['seo']) {
            DB::table('seo_metadata')->where('id', $backup['seo']['id'])->update([
                'meta_title' => $backup['seo']['meta_title'],
                'meta_description' => $backup['seo']['meta_description'],
            ]);
        }

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function backup(): ?array
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        return $value ? json_decode($value, true) : null;
    }

    /**
     * @param  array<string, mixed>  $backup
     */
    private function saveBackup(array $backup): void
    {
        DB::table('settings')->updateOrInsert(
            ['group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY],
            ['value' => json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'type' => 'string', 'created_at' => now(), 'updated_at' => now()],
        );
    }
};
