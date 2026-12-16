<?php

namespace Tests\Feature\Public;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\Media;
use App\Models\Page;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tool;
use App\Models\User;
use Database\Seeders\AboutPageSeeder;
use Database\Seeders\ImageSizeGuidesSeeder;
use Database\Seeders\UtmBuilderToolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * AdSense remediation Phase C data migrations: each one changes only what
 * it was written for, against the real content, and rolls back exactly.
 */
class ContentQualityMigrationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->admin = User::factory()->create(['status' => 'active', 'name' => 'Susanta Bera']);
        $this->admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']));
    }

    public function test_aws_guide_corrections_apply_to_the_live_article_and_roll_back(): void
    {
        $original = file_get_contents(base_path('tests/Fixtures/blog/aws-migration-guide-body.html'));
        $post = BlogPost::query()->create([
            'title' => 'A Practical Guide to Migrating Applications to AWS', 'slug' => 'aws-migration-guide',
            'body' => $original, 'status' => BlogPostStatus::Published, 'published_at' => now()->subMonths(2),
        ]);
        $publishedAt = $post->published_at->toDateTimeString();

        $migration = $this->migration('2026_12_17_110000_correct_aws_migration_guide.php');
        $migration->up();

        $body = $post->refresh()->body;
        $this->assertStringNotContainsString('<h1', $body);
        $this->assertStringNotContainsString('In this guide', $body);
        $this->assertStringNotContainsString('INSERT PORTFOLIO URL', $body);
        $this->assertStringContainsString('href="/portfolio/enterprise-b2b-ecommerce-aws-platform"', $body);
        $this->assertStringContainsString('AWS Transform', $body);
        $this->assertStringContainsString('AWS Data Transfer Terminal', $body);
        $this->assertStringContainsString('Cloud &amp; DevOps services</a>', $body);
        $this->assertStringNotContainsString('DevOps team', $body);
        $this->assertStringContainsString('A practical, decision-focused guide', $body, 'the intro paragraph is kept');
        $this->assertStringNotContainsString('such as the AWS Snow Family may be faster', $body);
        $this->assertSame($publishedAt, $post->published_at->toDateTimeString(), 'publication date unchanged');

        $this->get('/blog/aws-migration-guide')->assertOk()->assertSee('AWS migration case study');

        $migration->down();
        $this->assertSame($original, $post->refresh()->body);
    }

    public function test_about_page_gains_ownership_editorial_and_tools_sections_and_rolls_back(): void
    {
        $this->seed(AboutPageSeeder::class);
        $page = Page::query()->where('slug', 'about')->sole();
        $before = $page->sections()->orderBy('id')->get(['id', 'sort_order', 'content_json'])->toArray();

        $migration = $this->migration('2026_12_17_120000_about_page_ownership_and_editorial_policy.php');
        $migration->up();

        $html = $this->get('/about')->assertOk()->getContent();
        foreach (['id="free-tools"', 'id="editorial-standards"', 'id="who-runs-softphoria"', 'sole proprietorship', 'Kolkata, West Bengal, India', 'Nothing is published until Susanta Bera has reviewed and approved it', 'free online tools and practical guides'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        // Order: story → free tools … editorial → founder → ownership → CTA.
        $this->assertLessThan(strpos($html, 'id="free-tools"'), strpos($html, 'id="our-story"'));
        $this->assertLessThan(strpos($html, 'id="founder"'), strpos($html, 'id="editorial-standards"'));
        $this->assertLessThan(strpos($html, 'id="who-runs-softphoria"'), strpos($html, 'id="founder"'));
        $this->assertSame(1, substr_count($html, '<h1'));

        $migration->down();
        $this->assertSame($before, $page->sections()->orderBy('id')->get(['id', 'sort_order', 'content_json'])->toArray());
    }

    public function test_share_images_fill_only_empty_slots_and_roll_back(): void
    {
        $this->seed(UtmBuilderToolSeeder::class);
        Tool::query()->update(['status' => 'published', 'published_at' => now()]);
        $tool = Tool::query()->where('slug', 'utm-builder')->sole();

        $migration = $this->migration('2026_12_17_130000_add_tool_share_images.php');
        $migration->up();

        $media = $tool->seo()->sole()->ogImage;
        $this->assertNotNull($media);
        $this->assertSame('share-utm-builder.jpg', $media->original_filename);
        $this->assertStringStartsWith('UTM Builder with source', $media->alt_text);
        Storage::disk('public')->assertExists($media->path);
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring(Storage::disk('public')->get($media->path)), 0, 2));

        $default = Setting::query()->where('group', 'general')->where('key', 'default_share_image_media_id')->value('value');
        $this->assertNotNull($default);
        $this->get('/tools/utm-builder')->assertSee('share-utm-builder.jpg', false);
        $this->get('/guides')->assertSee('share-site-default.jpg', false);

        $migration->down();
        $this->assertNull($tool->seo()->sole()->og_image_media_id);
        $this->assertSame(0, Media::query()->where('original_filename', 'like', 'share-%')->count());
        Storage::disk('public')->assertMissing($media->path);
    }

    public function test_an_admin_chosen_share_image_is_never_replaced(): void
    {
        $this->seed(UtmBuilderToolSeeder::class);
        $tool = Tool::query()->where('slug', 'utm-builder')->sole();
        $chosen = Media::query()->create(['disk' => 'public', 'path' => 'media/images/own.jpg', 'original_filename' => 'own.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'uploader_id' => $this->admin->id]);
        $tool->seo()->sole()->forceFill(['og_image_media_id' => $chosen->id])->save();

        $this->migration('2026_12_17_130000_add_tool_share_images.php')->up();

        $this->assertSame($chosen->id, $tool->seo()->sole()->og_image_media_id);
    }

    public function test_pinterest_guides_cite_the_official_specs_and_roll_back(): void
    {
        $this->seed(ImageSizeGuidesSeeder::class);
        $page = Page::query()->where('slug', 'pinterest-image-sizes')->sole();
        $section = $page->sections()->where('section_type', 'rich_text')->firstOrFail();

        // Put back the wording the live guide still has.
        $old = json_encode($section->content_json);
        $legacy = str_replace(
            ['Official recommendation', json_encode('<li><a href="https://help.pinterest.com/en/business/article/pinterest-product-specs">Pinterest Help: product specs (recommends 2:3, 1000 × 1500 px; checked 16 December 2026)</a></li>')],
            ['Third-party recommendation', json_encode('<li>Pinterest Pin sizes: widely published guidance; no single official specification page found</li>')],
            $old,
        );
        $legacy = str_replace(trim(json_encode('<li><a href="https://help.pinterest.com/en/business/article/pinterest-product-specs">Pinterest Help: product specs (recommends 2:3, 1000 × 1500 px; checked 16 December 2026)</a></li>'), '"'), trim(json_encode('<li>Pinterest Pin sizes: widely published guidance; no single official specification page found</li>'), '"'), $legacy);
        DB::table('page_sections')->where('id', $section->id)->update(['content_json' => $legacy]);
        $this->assertStringContainsString('Third-party recommendation', $legacy);

        $migration = $this->migration('2026_12_17_140000_cite_pinterest_official_specs.php');
        $migration->up();

        $after = (string) DB::table('page_sections')->where('id', $section->id)->value('content_json');
        $this->assertStringNotContainsString('no single official specification page found', $after);
        $this->assertStringContainsString('pinterest-product-specs', $after);
        $this->assertStringContainsString('Standard Pin</td><td>1000 × 1500 px (2:3)</td><td>Official recommendation', json_decode($after, true)['body']);

        $migration->down();
        $this->assertSame($legacy, (string) DB::table('page_sections')->where('id', $section->id)->value('content_json'));
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/'.$file);
    }
}
