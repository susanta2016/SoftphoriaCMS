<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guide accuracy fix (AdSense remediation, Phase C review of the 19 tool
 * guides). The Pinterest and Social Media Image Sizes guides said Pinterest
 * publishes no official Pin specification. Pinterest's Help Center
 * "Pinterest product specs" page (checked 16 December 2026) recommends a
 * 2:3 ratio, 1000 × 1500 px, and warns that taller Pins may be cut off —
 * so those statements are corrected and the page is cited. The 20 MB
 * file-size figure is still unconfirmed on that page and stays labelled
 * as widely published.
 *
 * Only exact original sentences are replaced, so admin edits are never
 * overwritten. down() restores the sections it changed, unless edited since.
 */
return new class extends Migration
{
    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_17_cite_pinterest_official_specs';

    private const URL = 'https://help.pinterest.com/en/business/article/pinterest-product-specs';

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function replacements(): array
    {
        $link = '<a href="'.self::URL.'">Pinterest Help: product specs</a>';

        return [
            'pinterest_source' => ['~<li>Pinterest Pin sizes: widely published guidance; no single official specification page found</li>~u', '<li>'.$link.' (recommends 2:3, 1000 × 1500 px; checked 16 December 2026)</li>'],
            'hub_source' => ['~<li>Pinterest sizes: widely published guides \(no single official page found\)</li>~u', '<li>'.$link.' (recommends 2:3, 1000 × 1500 px; checked 16 December 2026)</li>'],
            'pinterest_note' => ['~<p>Pinterest doesn\'t publish its organic Pin specifications on a single official page we could confirm, so every value here is a recommendation rather than a hard rule\.</p>~u', '<p>Pinterest\'s own <a href="'.self::URL.'">product specs</a> recommend a 2:3 ratio, which is 1000 × 1500 px, and warn that Pins taller than 2:3 may be cut off in the feed. These are recommendations rather than hard limits; the file-size figure below is widely published but not confirmed on that page.</p>'],
            'hub_note' => ['~Pinterest doesn\'t publish its organic Pin limits in one official place, so treat the widely quoted 20 MB maximum~u', 'Pinterest\'s <a href="'.self::URL.'">product specs</a> recommend that size, but we could not confirm a file-size limit there, so treat the widely quoted 20 MB maximum'],
            'pin_table_level' => ['~(1000 × 1500 px</td><td>2:3</td><td>)Third-party recommendation~u', '$1Official recommendation'],
            'pin_page_table_level' => ['~(Standard Pin</td><td>1000 × 1500 px \(2:3\)</td><td>)Third-party recommendation~u', '$1Official recommendation'],
        ];
    }

    public static function apply(mixed $value, array &$applied): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::apply($item, $applied);
            }

            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        foreach (self::replacements() as $label => [$pattern, $replacement]) {
            $new = preg_replace($pattern, $replacement, $value, -1, $count);

            if ($new !== null && $count > 0) {
                $value = $new;
                $applied[] = $label;
            }
        }

        return $value;
    }

    public function up(): void
    {
        if (DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $pageIds = DB::table('pages')->whereIn('slug', ['pinterest-image-sizes', 'social-media-image-sizes'])->where('is_tool_guide', true)->pluck('id');
        $changed = [];

        foreach (DB::table('page_sections')->whereIn('page_id', $pageIds)->get(['id', 'content_json']) as $section) {
            $applied = [];
            $content = self::apply(json_decode((string) $section->content_json, true), $applied);

            if ($applied === []) {
                continue;
            }

            $after = json_encode($content);
            $changed[] = ['id' => $section->id, 'before' => $section->content_json, 'after' => $after, 'applied' => $applied];
            DB::table('page_sections')->where('id', $section->id)->update(['content_json' => $after, 'updated_at' => now()]);
        }

        if ($changed === []) {
            return;
        }

        DB::table('pages')->whereIn('id', $pageIds)->update(['updated_at' => now()]);
        DB::table('settings')->insert([
            'group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY, 'type' => 'string',
            'value' => json_encode($changed), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        if (! $value) {
            return;
        }

        foreach (json_decode($value, true) as $row) {
            DB::table('page_sections')->where('id', $row['id'])->where('content_json', $row['after'])->update(['content_json' => $row['before']]);
        }

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }
};
