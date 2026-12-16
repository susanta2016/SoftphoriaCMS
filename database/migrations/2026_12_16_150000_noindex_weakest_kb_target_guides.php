<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The eight "Compress an image to N KB" guides share one template, and
 * several pairs are close to identical. The three with the least of their
 * own to say (30 KB, 200 KB, 500 KB) are set to "noindex, follow"
 * (AdSense remediation, Phase B):
 *
 *  - their URLs, content and the optimizer links on them keep working,
 *    and they stay linked from /guides for visitors;
 *  - SitemapController already leaves out pages marked noindex;
 *  - robots.txt is not touched, so search engines can still crawl them
 *    and see the noindex.
 *
 * Only these three rows are touched, and only while the guide is still
 * indexable; down() restores the previous robots value of exactly the
 * rows it changed. An admin can also switch them back in Pages → SEO.
 */
return new class extends Migration
{
    private const SLUGS = ['compress-image-to-30kb', 'compress-image-to-200kb', 'compress-image-to-500kb'];

    private const ROBOTS = 'noindex, follow';

    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_16_noindex_weakest_kb_target_guides';

    public function up(): void
    {
        if (DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $morph = (new Page)->getMorphClass();
        $backup = ['updated' => [], 'created' => []];

        foreach (DB::table('pages')->whereIn('slug', self::SLUGS)->where('is_tool_guide', true)->get(['id']) as $page) {
            $seo = DB::table('seo_metadata')->where('seoable_type', $morph)->where('seoable_id', $page->id)->first();

            if ($seo && str_contains(strtolower((string) $seo->robots), 'noindex')) {
                continue;
            }

            if ($seo) {
                $backup['updated'][] = ['id' => $seo->id, 'robots' => $seo->robots];
                DB::table('seo_metadata')->where('id', $seo->id)->update(['robots' => self::ROBOTS, 'updated_at' => now()]);
            } else {
                $backup['created'][] = DB::table('seo_metadata')->insertGetId([
                    'seoable_type' => $morph, 'seoable_id' => $page->id, 'robots' => self::ROBOTS,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if ($backup['updated'] === [] && $backup['created'] === []) {
            return; // nothing changed (e.g. a fresh database): nothing to roll back
        }

        DB::table('settings')->insert([
            'group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY, 'type' => 'string',
            'value' => json_encode($backup), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        if (! $value) {
            return;
        }

        $backup = json_decode($value, true);

        foreach ($backup['updated'] as $row) {
            DB::table('seo_metadata')->where('id', $row['id'])->where('robots', self::ROBOTS)->update(['robots' => $row['robots']]);
        }

        DB::table('seo_metadata')->whereIn('id', $backup['created'])->where('robots', self::ROBOTS)->delete();

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }
};
