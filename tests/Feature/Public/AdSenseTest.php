<?php

namespace Tests\Feature\Public;

use App\Filament\Pages\AnalyticsTracking;
use App\Models\Role;
use App\Models\User;
use App\Shared\Services\Settings\SettingsRepository;
use App\Shared\Support\Analytics\AnalyticsSettings;
use Database\Seeders\LegalPagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Google AdSense: the publisher ID only verifies the site (meta tag +
 * /ads.txt); the ad script loads only when serving is switched on, and then
 * only inside a Targeting-consent template. The policies describe whichever
 * state the site is in.
 */
class AdSenseTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLISHER = 'ca-pub-2063854153286945';

    public function test_the_migration_carries_over_the_previously_hardcoded_id_with_serving_off(): void
    {
        $settings = app(SettingsRepository::class);

        $this->assertSame(self::PUBLISHER, $settings->get('analytics', 'adsense_publisher_id'));
        $this->assertFalse($settings->get('analytics', 'adsense_serving_enabled'));
    }

    public function test_the_migration_never_overwrites_a_saved_id_and_rolls_back_only_its_own_values(): void
    {
        $migration = require database_path('migrations/2026_12_16_120000_move_adsense_publisher_id_to_settings.php');

        $migration->down();
        $this->assertSame(0, DB::table('settings')->where('group', 'analytics')->where('key', 'like', 'adsense_%')->count());

        app(SettingsRepository::class)->set('analytics', 'adsense_publisher_id', 'ca-pub-1111111111111111');
        $migration->up();
        $this->assertSame('ca-pub-1111111111111111', app(SettingsRepository::class)->get('analytics', 'adsense_publisher_id'));

        $migration->down();
        $this->assertSame('ca-pub-1111111111111111', app(SettingsRepository::class)->get('analytics', 'adsense_publisher_id'));
    }

    public function test_while_awaiting_approval_only_the_verification_tag_is_output(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="google-adsense-account" content="'.self::PUBLISHER.'">', $html);
        $this->assertStringNotContainsString('adsbygoogle', $html);
        $this->assertStringNotContainsString('googlesyndication', $html);
    }

    public function test_once_serving_is_on_the_ad_script_waits_for_targeting_consent(): void
    {
        app(AnalyticsSettings::class)->save(['adsense_serving_enabled' => true]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<template data-consent-scripts="targeting" data-consent-tool="adsense">', $html);
        $this->assertStringContainsString('adsbygoogle.js?client='.self::PUBLISHER, $html);

        $withoutTemplates = preg_replace('/<template data-consent-scripts.*?<\/template>/s', '', $html);
        $this->assertStringNotContainsString('googlesyndication', $withoutTemplates);

        // The banner now lists it under Targeting and advertising, and the
        // browser clears its first-party cookies on withdrawal.
        $this->assertStringContainsString('Google AdSense', $html);
        $this->assertStringContainsString('"targeting":["__gads","__gpi","__eoi"]', $html);
    }

    public function test_no_ad_script_when_the_cookie_banner_is_off(): void
    {
        app(AnalyticsSettings::class)->save(['adsense_serving_enabled' => true]);
        app(SettingsRepository::class)->set('cookies', 'enabled', false, 'boolean');

        $this->get('/')->assertOk()
            ->assertDontSee('googlesyndication', false)
            ->assertSee('<meta name="google-adsense-account" content="'.self::PUBLISHER.'">', false);
    }

    public function test_ads_txt_is_generated_from_the_publisher_id(): void
    {
        $response = $this->get('/ads.txt')->assertOk();

        $this->assertSame("google.com, pub-2063854153286945, DIRECT, f08c47fec0942fa0\n", $response->getContent());
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_ads_txt_is_404_without_a_valid_publisher_id(): void
    {
        DB::table('settings')->where('group', 'analytics')->where('key', 'adsense_publisher_id')->delete();

        $this->get('/ads.txt')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('google-adsense-account', false);
    }

    public function test_the_policies_describe_the_current_advertising_state(): void
    {
        User::factory()->create(['status' => 'active']); // the seeder needs an author
        $this->seed(LegalPagesSeeder::class);

        foreach (['/privacy-policy', '/cookie-policy'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('This Website does not currently show ads and loads no advertising code.')
                ->assertDontSee('Advertising by Google');
        }

        app(AnalyticsSettings::class)->save(['adsense_serving_enabled' => true]);

        foreach (['/privacy-policy', '/cookie-policy'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Advertising by Google')
                ->assertSee('Third-party vendors, including Google, use cookies to serve ads')
                ->assertSee('https://adssettings.google.com/', false)
                ->assertSee('__gads (13 months)')
                ->assertDontSee('This Website does not currently show ads');
        }
    }

    public function test_admin_can_save_the_publisher_id_and_rejects_a_malformed_one(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']));

        Livewire::actingAs($admin)->test(AnalyticsTracking::class)
            ->fillForm(['adsense_publisher_id' => 'pub-123"><script>'])
            ->call('save')
            ->assertHasFormErrors(['adsense_publisher_id']);

        Livewire::actingAs($admin)->test(AnalyticsTracking::class)
            ->fillForm(['adsense_publisher_id' => ' ca-pub-1234567890123456 ', 'adsense_serving_enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('ca-pub-1234567890123456', app(SettingsRepository::class)->get('analytics', 'adsense_publisher_id'));
    }
}
