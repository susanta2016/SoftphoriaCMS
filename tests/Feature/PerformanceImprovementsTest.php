<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\MediaVariant;
use App\Models\Setting;
use App\Models\User;
use App\Shared\Services\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * AdSense remediation performance work: large images are served from the
 * responsive variants the media pipeline already generates, and settings
 * are read once per request instead of once per lookup.
 */
class PerformanceImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_picture_serves_avif_and_webp_variants_with_the_original_as_fallback(): void
    {
        $media = $this->image('image/png', 'media/images/hero.png');
        foreach (['webp', 'avif'] as $format) {
            foreach ([640, 1280] as $width) {
                MediaVariant::query()->create(['media_id' => $media->id, 'type' => 'responsive', 'width' => $width, 'height' => (int) ($width / 2), 'format' => $format, 'disk' => 'public', 'path' => "media/images/variants/hero-responsive-{$width}.{$format}", 'size' => 1000]);
            }
        }
        MediaVariant::query()->create(['media_id' => $media->id, 'type' => 'thumbnail', 'width' => 300, 'height' => 300, 'format' => 'webp', 'disk' => 'public', 'path' => 'media/images/variants/hero-thumbnail.webp', 'size' => 10]);

        $html = $this->render($media);

        $this->assertStringStartsWith('<picture class="contents">', $html);
        $this->assertLessThan(strpos($html, 'type="image/webp"'), strpos($html, 'type="image/avif"'), 'AVIF is offered first');
        $this->assertStringContainsString('hero-responsive-640.webp 640w, ', $html);
        $this->assertStringContainsString('hero-responsive-1280.webp 1280w"', $html);
        $this->assertStringContainsString('sizes="50vw"', $html);
        $this->assertStringNotContainsString('thumbnail', $html, 'thumbnails are not responsive candidates');
        $this->assertMatchesRegularExpression('~<img src="[^"]*/media/images/hero\.png" alt="Hero" class="w-full" fetchpriority="high">~', $html);
    }

    public function test_picture_falls_back_to_a_plain_img_without_variants_or_for_gifs(): void
    {
        $plain = $this->image('image/jpeg', 'media/images/plain.jpg');
        $this->assertStringStartsWith('<img src=', $this->render($plain));

        $gif = $this->image('image/gif', 'media/images/anim.gif');
        MediaVariant::query()->create(['media_id' => $gif->id, 'type' => 'responsive', 'width' => 640, 'height' => 320, 'format' => 'webp', 'disk' => 'public', 'path' => 'media/images/variants/anim-640.webp', 'size' => 10]);
        $this->assertStringStartsWith('<img src=', $this->render($gif), 'an animated GIF keeps its animation');
    }

    public function test_settings_are_read_once_per_group_and_stay_correct_after_writes(): void
    {
        $repository = app(SettingsRepository::class);
        $repository->set('demo', 'a', 'one');
        $repository->set('demo', 'b', 'two');

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertSame('one', $repository->get('demo', 'a'));
        $this->assertSame('two', $repository->get('demo', 'b'));
        $this->assertSame('fallback', $repository->get('demo', 'missing', 'fallback'));
        $this->assertSame(['a' => 'one', 'b' => 'two'], $repository->all('demo'));
        $this->assertCount(1, DB::getQueryLog(), 'one query for the whole group');

        $repository->set('demo', 'a', 'changed');
        $this->assertSame('changed', $repository->get('demo', 'a'), 'set() clears the cache');

        Setting::query()->where('key', 'b')->firstOrFail()->update(['value' => 'model-write']);
        $this->assertSame('model-write', $repository->get('demo', 'b'), 'model writes clear the cache');
    }

    public function test_a_direct_database_write_is_seen_by_the_next_request(): void
    {
        app(SettingsRepository::class)->set('general', 'site_name', 'Before');
        $this->get('/')->assertOk()->assertSee('Before');

        DB::table('settings')->where('group', 'general')->where('key', 'site_name')->update(['value' => 'After']);

        $this->get('/')->assertOk()->assertSee('After');
    }

    public function test_encrypted_values_are_only_decrypted_when_read(): void
    {
        $repository = app(SettingsRepository::class);
        $repository->set('mail', 'host', 'smtp.example.test');
        DB::table('settings')->insert(['group' => 'mail', 'key' => 'password', 'value' => 'not-decryptable', 'type' => 'encrypted', 'created_at' => now(), 'updated_at' => now()]);
        SettingsRepository::flush();

        $this->assertSame('smtp.example.test', $repository->get('mail', 'host'), 'a broken encrypted sibling does not break other keys');
    }

    private function image(string $mime, string $path): Media
    {
        $user = User::factory()->create();

        return Media::query()->forceCreate(['disk' => 'public', 'path' => $path, 'original_filename' => basename($path), 'mime_type' => $mime, 'size' => 1000, 'visibility' => 'public', 'alt_text' => 'Hero', 'uploader_id' => $user->id]);
    }

    private function render(Media $media): string
    {
        return trim(Blade::render('<x-media.picture :media="$media" sizes="50vw" alt="Hero" class="w-full" fetchpriority="high"/>', ['media' => $media->fresh()]));
    }
}
