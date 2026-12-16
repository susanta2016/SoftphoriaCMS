<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * About page (AdSense remediation, Phase C): say who runs the site, what it
 * offers (including the free tools and guides) and who is responsible for
 * its content. Everything here restates facts already published elsewhere
 * on the site — the Terms of Service (sole proprietorship, Kolkata), the
 * existing About copy (founder Susanta Bera) and the tool pages (which
 * tools run in the browser) — plus the editorial workflow added in the
 * same release. Nothing is invented: no team members, credentials or
 * figures are added.
 *
 * Adds three sections and widens the hero subheading; every existing
 * section, its text and images are kept. A backup of the page's sections
 * is stored and down() restores it exactly.
 */
return new class extends Migration
{
    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_17_about_page_ownership_and_editorial_policy';

    private const HERO_SUBHEADING = 'We design, build and support websites, custom software and integrations for businesses, and we publish free online tools and practical guides for creators, developers and businesses — all with the care and accountability of a founder-led studio.';

    /**
     * @return array<string, array<string, mixed>> anchor => section row (without page_id/sort_order)
     */
    public static function newSections(): array
    {
        return [
            'free-tools' => [
                'section_type' => 'image_text',
                'title' => 'Free tools and guides',
                'content_json' => [
                    'style' => 'split',
                    'background' => 'tint',
                    'anchor' => 'free-tools',
                    'eyebrow' => 'Free tools and guides',
                    'heading' => 'Free tools and guides, built and maintained here.',
                    'text' => "Alongside client projects, Softphoria publishes free online tools: an exact-size image compressor, an image requirements checker for social platforms, a vertical-video safe-zone checker, a subtitle validator, a UTM link builder, a PX to REM converter, a fancy text generator and a website SEO pre-launch checker. No sign-up is needed.\n\nEvery tool except the SEO pre-launch checker runs entirely in your browser, so the files and text you use with them are not uploaded to our server. The SEO checker has to fetch the address you enter from our server; that address is not stored.\n\nThe guides explain the numbers the tools check — image sizes, file-size limits and safe zones — using our own measurements where we have them, and link to the official sources where a platform publishes its own figures.",
                    'cta_label' => 'Browse the free tools',
                    'cta_url' => '/tools',
                    'media_id' => null,
                ],
            ],
            'editorial-standards' => [
                'section_type' => 'gallery',
                'title' => 'How we create and review content',
                'content_json' => [
                    'display' => 'features',
                    'background' => 'white',
                    'anchor' => 'editorial-standards',
                    'eyebrow' => 'Editorial standards',
                    'heading' => "How we create\nand review content.",
                    'description' => 'Who is responsible for what you read here, and how it is checked before and after it is published.',
                    'link_label' => 'Report an error',
                    'link_url' => '/contact',
                    'gallery_items' => [
                        ['media_id' => null, 'url' => null, 'icon' => 'search', 'title' => 'Based on real use', 'description' => 'Guides start from what our tools check and from our own tests, such as safe zones measured on real phones, not from rewording other sites.'],
                        ['media_id' => null, 'url' => null, 'icon' => 'plan', 'title' => 'Checked before publishing', 'description' => 'Each page is checked for accuracy, working links, clear authorship, readable structure and sources wherever a claim needs one.'],
                        ['media_id' => null, 'url' => null, 'icon' => 'handshake', 'title' => 'Approved by a person', 'description' => 'Some drafts are prepared with the help of AI writing tools. Nothing is published until Susanta Bera has reviewed and approved it.'],
                        ['media_id' => null, 'url' => null, 'icon' => 'gear', 'title' => 'Reviewed and dated', 'description' => 'Guides, tools and articles show when they were published and last reviewed. Spot an error? Tell us and we will correct it.'],
                    ],
                ],
            ],
            'who-runs-softphoria' => [
                'section_type' => 'image_text',
                'title' => 'Who runs Softphoria',
                'content_json' => [
                    'style' => 'split',
                    'background' => 'tint',
                    'anchor' => 'who-runs-softphoria',
                    'eyebrow' => 'Ownership and responsibility',
                    'heading' => 'Who runs Softphoria.',
                    'text' => "Softphoria is a sole proprietorship founded and run by Susanta Bera, with its principal place of business in Kolkata, West Bengal, India.\n\nSusanta is responsible for the tools, guides and articles published on this website. Questions, corrections and complaints about our content can be sent through the contact page; formal complaints can also be sent to the Grievance Officer named in our Privacy Policy.\n\nHow we handle personal data, cookies and use of this website is described in our Privacy Policy, Cookie Policy and Terms of Service, linked at the bottom of every page.",
                    'cta_label' => 'Contact us',
                    'cta_url' => '/contact',
                    'media_id' => null,
                ],
            ],
        ];
    }

    public function up(): void
    {
        $page = DB::table('pages')->where('slug', 'about')->whereNull('deleted_at')->first(['id']);

        if (! $page || DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $existing = DB::table('page_sections')->where('page_id', $page->id)->orderBy('sort_order')->orderBy('id')->get();
        $anchors = $existing->map(fn ($s) => json_decode((string) $s->content_json, true)['anchor'] ?? null)->filter()->all();

        if (array_intersect(array_keys(self::newSections()), $anchors) !== []) {
            return; // already added by hand
        }

        DB::table('settings')->insert([
            'group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY, 'type' => 'string',
            'value' => json_encode(['page_id' => $page->id, 'sections' => $existing->map(fn ($s) => ['id' => $s->id, 'sort_order' => $s->sort_order, 'content_json' => $s->content_json])->all()]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Build the new order: free tools after "Our Story", editorial
        // standards before the founder profile, ownership after it. Anything
        // the admin has renamed or removed falls back to "before the CTA".
        $order = [];
        $placed = [];
        $place = function (string $key) use (&$order, &$placed): void {
            if (! isset($placed[$key])) {
                $order[] = ['new' => $key];
                $placed[$key] = true;
            }
        };

        foreach ($existing as $section) {
            $content = json_decode((string) $section->content_json, true) ?: [];
            $anchor = $content['anchor'] ?? null;

            if ($anchor === 'founder') {
                $place('editorial-standards');
            }
            if ($section->section_type === 'cta') {
                foreach (array_keys(self::newSections()) as $key) {
                    $place($key);
                }
            }

            $order[] = ['id' => $section->id, 'section' => $section];

            if ($section->section_type === 'hero') {
                $content['subheading'] = self::HERO_SUBHEADING;
                DB::table('page_sections')->where('id', $section->id)->update(['content_json' => json_encode($content), 'updated_at' => now()]);
            }
            if ($anchor === 'our-story') {
                $place('free-tools');
            }
            if ($anchor === 'founder') {
                $place('who-runs-softphoria');
            }
        }

        foreach (array_keys(self::newSections()) as $key) {
            $place($key);
        }

        $created = [];

        foreach ($order as $sort => $entry) {
            if (isset($entry['new'])) {
                $row = self::newSections()[$entry['new']];
                $created[] = DB::table('page_sections')->insertGetId([
                    'page_id' => $page->id,
                    'section_type' => $row['section_type'],
                    'title' => $row['title'],
                    'content_json' => json_encode($row['content_json']),
                    'sort_order' => $sort,
                    'is_enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('page_sections')->where('id', $entry['id'])->update(['sort_order' => $sort]);
            }
        }

        $backup = json_decode((string) DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value'), true);
        $backup['created'] = $created;
        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->update(['value' => json_encode($backup)]);

        DB::table('pages')->where('id', $page->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        if (! $value) {
            return;
        }

        $backup = json_decode($value, true);

        DB::table('page_sections')->whereIn('id', $backup['created'] ?? [])->delete();

        foreach ($backup['sections'] as $section) {
            DB::table('page_sections')->where('id', $section['id'])->update(['sort_order' => $section['sort_order'], 'content_json' => $section['content_json']]);
        }

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }
};
