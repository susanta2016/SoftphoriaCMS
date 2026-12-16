<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The AdSense publisher ID used to be hardcoded in the <head> partial,
 * which loaded the ad script on every page without consent. It now lives in
 * Website Setup → Analytics & Tracking. This copies the ID that was in the
 * code, so the google-adsense-account verification tag and /ads.txt keep
 * working right after deploy. Ad serving starts switched off.
 *
 * Never overwrites an ID an admin has already saved. down() removes only
 * the values this migration wrote.
 */
return new class extends Migration
{
    private const PUBLISHER_ID = 'ca-pub-2063854153286945';

    public function up(): void
    {
        $now = now();

        if (! DB::table('settings')->where('group', 'analytics')->where('key', 'adsense_publisher_id')->exists()) {
            DB::table('settings')->insert([
                'group' => 'analytics', 'key' => 'adsense_publisher_id', 'value' => self::PUBLISHER_ID, 'type' => 'string',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if (! DB::table('settings')->where('group', 'analytics')->where('key', 'adsense_serving_enabled')->exists()) {
            DB::table('settings')->insert([
                'group' => 'analytics', 'key' => 'adsense_serving_enabled', 'value' => '0', 'type' => 'boolean',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('group', 'analytics')->where('key', 'adsense_publisher_id')
            ->where('value', self::PUBLISHER_ID)->delete();

        DB::table('settings')->where('group', 'analytics')->where('key', 'adsense_serving_enabled')
            ->where('value', '0')->delete();
    }
};
