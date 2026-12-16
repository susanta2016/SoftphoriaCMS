<?php

namespace Tests\Feature\Public;

use App\Enums\PageStatus;
use App\Enums\ToolStatus;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Role;
use App\Models\Tool;
use App\Models\User;
use App\Shared\Support\Features\Features;
use Database\Seeders\HomePageSeeder;
use Database\Seeders\ImageKbOptimizerToolSeeder;
use Database\Seeders\ImageSizeGuidesSeeder;
use Database\Seeders\KbTargetGuidesSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Database\Seeders\SocialVideoSafeZoneGuidesSeeder;
use Database\Seeders\UtmBuilderToolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AdSense remediation Phase B: the tools-first homepage, navigation, /guides
 * directory and the three noindexed KB guides. The data migrations are run
 * against seeded content here (on a fresh test database they find nothing
 * to change), then rolled back to prove they restore the previous state.
 */
class ToolsFirstSiteTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = '2026_12_16_130000_make_homepage_tools_first.php';

    private const NAV = '2026_12_16_140000_tools_first_navigation.php';

    private const NOINDEX = '2026_12_16_150000_noindex_weakest_kb_target_guides.php';

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']));

        foreach ([ImageKbOptimizerToolSeeder::class, UtmBuilderToolSeeder::class, ImageSizeGuidesSeeder::class, KbTargetGuidesSeeder::class, SocialVideoSafeZoneGuidesSeeder::class] as $seeder) {
            $this->seed($seeder);
        }

        Tool::query()->update(['status' => ToolStatus::Published->value, 'published_at' => now()->subMinute()]);
        Page::query()->where('is_tool_guide', true)->update(['status' => PageStatus::Published->value, 'publish_at' => now()->subMinute()]);
    }

    public function test_guides_directory_lists_every_published_guide_by_topic_at_its_existing_url(): void
    {
        $response = $this->get('/guides')->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('guides.index').'">', false)
            ->assertSee('Social media image sizes')
            ->assertSee('Compress an image to a file size')
            ->assertSee('Vertical video safe zones')
            ->assertSee('"@type":"CollectionPage"', false);

        $guides = Page::query()->published()->where('is_tool_guide', true)->get();
        $this->assertGreaterThanOrEqual(19, $guides->count());

        foreach ($guides as $guide) {
            $response->assertSee('href="'.url('/tools/'.$guide->slug).'"', false);
        }

        // KB targets run smallest first.
        $html = $response->getContent();
        $this->assertLessThan(strpos($html, 'compress-image-to-1mb'), strpos($html, 'compress-image-to-10kb'));
    }

    public function test_guides_directory_follows_the_tools_switch(): void
    {
        app(Features::class)->set('tools', false);

        $this->get('/guides')->assertNotFound();
        $this->assertStringNotContainsString('/guides', $this->get('/sitemap.xml')->getContent());
    }

    public function test_three_weakest_kb_guides_are_noindexed_and_left_out_of_the_sitemap_but_still_served(): void
    {
        $migration = require database_path('migrations/'.self::NOINDEX);
        $migration->up();

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.route('guides.index').'</loc>', $sitemap);

        foreach (['30kb', '200kb', '500kb'] as $size) {
            $this->get("/tools/compress-image-to-{$size}")->assertOk()
                ->assertSee('<meta name="robots" content="noindex, follow">', false)
                ->assertSee('<link rel="canonical" href="'.url("/tools/compress-image-to-{$size}").'">', false);
            $this->assertStringNotContainsString("compress-image-to-{$size}<", $sitemap);
        }

        foreach (['10kb', '20kb', '50kb', '100kb', '1mb'] as $size) {
            $this->get("/tools/compress-image-to-{$size}")->assertOk()->assertDontSee('noindex', false);
            $this->assertStringContainsString("compress-image-to-{$size}</loc>", $sitemap);
        }

        $this->get('/robots.txt')->assertOk()->assertDontSee('compress-image');

        $migration->down();
        $this->get('/tools/compress-image-to-30kb')->assertOk()->assertDontSee('noindex', false);
    }

    public function test_homepage_migration_puts_tools_first_keeps_business_content_and_rolls_back(): void
    {
        $this->seed(NavigationMenuSeeder::class);
        $this->seed(HomePageSeeder::class);
        $before = $this->sectionsSnapshot();

        $migration = require database_path('migrations/'.self::HOME);
        $migration->up();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Free online tools for creators,', $html);
        $this->assertStringContainsString('href="/tools"', $html);
        $this->assertStringContainsString('Popular free tools', $html);
        $this->assertStringContainsString('data-tools-hub', $html);
        $this->assertStringContainsString('Know the numbers before you upload.', $html);
        $this->assertStringContainsString('Need a website or software built?', $html);
        $this->assertStringContainsString(Tool::query()->first()->url(), $html);
        // Business blocks moved off the homepage still show on /services.
        $this->assertStringNotContainsString('More than a website.', $html);
        $this->get('/services')->assertOk()
            ->assertSee('More than a website.')
            ->assertSee('id="technologies"', false)
            ->assertSee('From idea to launch.');
        // Order: tools before business.
        $this->assertLessThan(strpos($html, 'Need a website or software built?'), strpos($html, 'Pick a tool and get it done.'));

        $migration->down();

        $this->assertSame($before, $this->sectionsSnapshot());
        $this->get('/')->assertOk()->assertSee('More than a website.');
    }

    public function test_navigation_migration_builds_the_tools_first_menu_and_rolls_back(): void
    {
        $this->seed(NavigationMenuSeeder::class);
        $before = MenuItem::query()->orderBy('id')->get(['id', 'label', 'url', 'parent_id', 'sort_order', 'is_enabled'])->toArray();

        $migration = require database_path('migrations/'.self::NAV);
        $migration->up();

        $primary = Menu::query()->where('slug', 'primary-navigation')->sole();
        $top = $primary->items()->whereNull('parent_id')->where('is_enabled', true)->orderBy('sort_order')->pluck('label')->all();
        $this->assertSame(['Free Tools', 'Guides', 'Blog', 'Services', 'About', 'Contact'], $top);

        $services = $primary->items()->whereNull('parent_id')->where('url', '/services')->sole();
        $this->assertSame(['Web Development', 'Cloud Services', 'Portfolio'], $services->children()->orderBy('sort_order')->pluck('label')->all());

        $html = $this->get('/guides')->assertOk()->getContent();
        $this->assertStringContainsString('data-nav-dropdown', $html);
        $this->assertStringContainsString('href="/services/cloud-devops"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);

        $footer = Menu::query()->where('slug', 'footer-navigation')->sole();
        $toolsGroup = $footer->items()->whereNull('parent_id')->orderBy('sort_order')->first();
        $this->assertSame('Free Tools', $toolsGroup->label);
        $this->assertContains('/guides', $toolsGroup->children()->pluck('url')->all());

        $migration->down();

        $this->assertSame($before, MenuItem::query()->orderBy('id')->get(['id', 'label', 'url', 'parent_id', 'sort_order', 'is_enabled'])->toArray());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sectionsSnapshot(): array
    {
        return Page::query()->where('slug', 'home')->sole()->sections()->orderBy('id')->get()
            ->map(fn ($section): array => [$section->id, $section->sort_order, (bool) $section->is_enabled, $section->content_json])
            ->all();
    }
}
