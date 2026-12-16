<?php

use App\Actions\Media\StoreUploadedMediaAction;
use App\Enums\MediaCategory;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Open Graph / social share images (AdSense remediation, Phase C).
 *
 * The images in database/seeders/assets/share are real screenshots of each
 * tool in use (sample input, actual output), captured from this codebase
 * on 16 December 2026, plus the tools-first homepage as the site-wide
 * default. They are 1200 × 630, the size Facebook, LinkedIn and X use for
 * large link previews.
 *
 * Fill-only: a tool keeps any Open Graph image an admin already chose, and
 * the default share image setting is only set when empty. Tool guides use
 * their tool's image automatically (PageContentRenderer). down() undoes
 * exactly what up() set and removes the imported files.
 */
return new class extends Migration
{
    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_17_add_tool_share_images';

    /** tool slug => alt text */
    public const TOOLS = [
        'exact-image-kb-optimizer' => 'Exact Image KB Optimizer result: a 493.4 KB JPEG compressed to 48.6 KB, under a 50 KB target, with the requirement checks passed',
        'image-requirements-checker' => 'Image Requirements Checker results for a 1080 × 1080 image across Instagram, Facebook, LinkedIn and X placements',
        'social-video-safe-zone-checker' => 'Social Video Safe Zone Checker showing the areas the Instagram Reels and YouTube Shorts interface covers on a 1080 × 1920 frame',
        'subtitle-validator' => 'Subtitle Validator report for a sample SRT file: quality score, cue count, errors and warnings',
        'utm-builder' => 'UTM Builder with source, medium, campaign and content filled in and the finished campaign URL',
        'px-to-rem-converter' => 'PX to REM Converter converting 24px to 1.5rem at a 16px root, with a reference table',
        'fancy-text-generator' => 'Fancy Text Generator showing the text "Softphoria free tools" in bold, italic and other Unicode styles',
        'website-seo-pre-launch-checker' => 'Website SEO Pre-launch Checker report: checklist score, launch blockers, warnings and passed checks by category',
    ];

    public const DEFAULT_ALT = 'The Softphoria homepage: free online tools for creators, developers and businesses';

    public function up(): void
    {
        if (DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $uploader = User::query()->whereHas('roles', fn ($q) => $q->where('slug', 'admin'))->orderBy('id')->first();

        if (! $uploader) {
            return; // fresh install: nothing to attach images to
        }

        $backup = ['media' => [], 'seo' => [], 'default_share' => null];
        $morph = (new Tool)->getMorphClass();

        foreach (self::TOOLS as $slug => $alt) {
            $tool = DB::table('tools')->where('slug', $slug)->first(['id']);
            $seo = $tool ? DB::table('seo_metadata')->where('seoable_type', $morph)->where('seoable_id', $tool->id)->first(['id', 'og_image_media_id']) : null;

            if (! $seo || $seo->og_image_media_id) {
                continue;
            }

            if ($mediaId = $this->import($slug, $alt, $uploader, $backup)) {
                DB::table('seo_metadata')->where('id', $seo->id)->update(['og_image_media_id' => $mediaId]);
                $backup['seo'][] = $seo->id;
            }
        }

        $setting = DB::table('settings')->where('group', 'general')->where('key', 'default_share_image_media_id')->first();

        if (! $setting || blank($setting->value)) {
            if ($mediaId = $this->import('site-default', self::DEFAULT_ALT, $uploader, $backup)) {
                if ($setting) {
                    DB::table('settings')->where('id', $setting->id)->update(['value' => (string) $mediaId, 'updated_at' => now()]);
                    $backup['default_share'] = 'updated';
                } else {
                    DB::table('settings')->insert(['group' => 'general', 'key' => 'default_share_image_media_id', 'value' => (string) $mediaId, 'type' => 'integer', 'created_at' => now(), 'updated_at' => now()]);
                    $backup['default_share'] = 'created';
                }
            }
        }

        if ($backup['media'] === []) {
            return;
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
        $ids = array_column($backup['media'], 'id');

        DB::table('seo_metadata')->whereIn('id', $backup['seo'])->whereIn('og_image_media_id', $ids)->update(['og_image_media_id' => null]);

        $default = DB::table('settings')->where('group', 'general')->where('key', 'default_share_image_media_id');
        if ($backup['default_share'] === 'created') {
            $default->clone()->whereIn('value', array_map('strval', $ids))->delete();
        } elseif ($backup['default_share'] === 'updated') {
            $default->clone()->whereIn('value', array_map('strval', $ids))->update(['value' => null]);
        }

        foreach ($backup['media'] as $media) {
            Storage::disk($media['disk'])->delete($media['path']);
        }
        DB::table('media')->whereIn('id', $ids)->delete();

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }

    /**
     * @param  array{media: list<array{id: int, disk: string, path: string}>}  $backup
     */
    private function import(string $name, string $alt, User $uploader, array &$backup): ?int
    {
        $source = database_path("seeders/assets/share/{$name}.jpg");

        if (! is_file($source)) {
            return null;
        }

        $disk = MediaCategory::Image->diskName();
        $path = trim(config('media.categories.image.directory', 'media/images'), '/')."/share-{$name}.jpg";
        Storage::disk($disk)->put($path, file_get_contents($source));

        $media = app(StoreUploadedMediaAction::class)->handle($disk, $path, $uploader);
        $media->forceFill(['original_filename' => "share-{$name}.jpg", 'alt_text' => $alt])->save();

        $backup['media'][] = ['id' => $media->id, 'disk' => $disk, 'path' => $path];

        return $media->id;
    }
};
