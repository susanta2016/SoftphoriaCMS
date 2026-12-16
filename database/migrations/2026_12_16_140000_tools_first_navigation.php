<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tools-first navigation (AdSense remediation, Phase B).
 *
 * Primary Navigation becomes: Free Tools · Guides · Blog · Services · About ·
 * Contact, with Web Development, Cloud Services and Portfolio under
 * Services. Existing items are reused by URL (so admin edits such as labels
 * on other items are kept); missing ones are added. "Home" is switched off
 * rather than deleted (the logo already links home).
 *
 * Footer Navigation gets a "Free Tools" column first: every live tool, then
 * "All free tools" and "Guides". The existing Services and Company columns
 * stay as they are.
 *
 * Every touched item is backed up in the settings table first; down()
 * restores them and deletes only the items this migration added.
 */
return new class extends Migration
{
    private const BACKUP_GROUP = 'migration_backups';

    private const BACKUP_KEY = '2026_12_16_tools_first_navigation';

    /** @var array<string, mixed> */
    private array $backup = ['items' => [], 'created' => []];

    public function up(): void
    {
        if (DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->exists()) {
            return;
        }

        $primary = DB::table('menus')->where('slug', 'primary-navigation')->first();
        $footer = DB::table('menus')->where('slug', 'footer-navigation')->first();

        if ($primary) {
            $this->primary($primary->id);
        }

        if ($footer) {
            $this->footer($footer->id);
        }

        if ($this->backup['items'] === [] && $this->backup['created'] === []) {
            return; // no menus yet (e.g. a fresh database): nothing to roll back
        }

        DB::table('settings')->insert([
            'group' => self::BACKUP_GROUP, 'key' => self::BACKUP_KEY, 'type' => 'string',
            'value' => json_encode($this->backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $value = DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->value('value');

        if (! $value) {
            return;
        }

        $backup = json_decode($value, true);

        // Children first, so a created parent's cascade can't hit restored rows.
        DB::table('menu_items')->whereIn('id', array_reverse($backup['created']))->orderByDesc('id')->get()
            ->each(fn ($item) => DB::table('menu_items')->where('id', $item->id)->delete());

        foreach ($backup['items'] as $item) {
            DB::table('menu_items')->where('id', $item['id'])->update([
                'label' => $item['label'],
                'parent_id' => $item['parent_id'],
                'sort_order' => $item['sort_order'],
                'is_enabled' => $item['is_enabled'],
            ]);
        }

        DB::table('settings')->where('group', self::BACKUP_GROUP)->where('key', self::BACKUP_KEY)->delete();
    }

    private function primary(int $menuId): void
    {
        $top = [
            ['Free Tools', '/tools'],
            ['Guides', '/guides'],
            ['Blog', '/blog'],
            ['Services', '/services'],
            ['About', '/about'],
            ['Contact', '/contact'],
        ];

        $ids = [];
        foreach ($top as $sort => [$label, $url]) {
            $ids[$url] = $this->place($menuId, null, $label, $url, $sort);
        }

        foreach ([['Web Development', '/services/web-development'], ['Cloud Services', '/services/cloud-devops'], ['Portfolio', '/portfolio']] as $sort => [$label, $url]) {
            $this->place($menuId, $ids['/services'], $label, $url, $sort);
        }

        // Home: off (the logo links home). Anything else at the top level
        // keeps its state and moves after the new items.
        $sort = count($top);
        DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')
            ->whereNotIn('id', array_values($ids))->orderBy('sort_order')->get()
            ->each(function ($item) use (&$sort): void {
                $this->remember($item);
                DB::table('menu_items')->where('id', $item->id)->update([
                    'sort_order' => $sort++,
                    'is_enabled' => $item->url === '/' ? false : $item->is_enabled,
                    'updated_at' => now(),
                ]);
            });
    }

    private function footer(int $menuId): void
    {
        // Existing groups move one place down to make room for Free Tools.
        DB::table('menu_items')->where('menu_id', $menuId)->whereNull('parent_id')->orderBy('sort_order')->get()
            ->each(function ($item): void {
                $this->remember($item);
                DB::table('menu_items')->where('id', $item->id)->update(['sort_order' => $item->sort_order + 1, 'updated_at' => now()]);
            });

        $group = $this->create($menuId, null, 'Free Tools', null, 0, 'group');

        // Published tools whose code is deployed (Tool::live()).
        $tools = DB::table('tools')->where('status', 'published')
            ->whereIn('functionality', app(\App\Tools\ToolRegistry::class)->keys())
            ->orderBy('sort_order')->orderBy('name')->get(['name', 'slug']);

        $sort = 0;
        foreach ($tools as $tool) {
            $this->create($menuId, $group, $tool->name, '/tools/'.$tool->slug, $sort++);
        }
        $this->create($menuId, $group, 'All free tools', '/tools', $sort++);
        $this->create($menuId, $group, 'Guides', '/guides', $sort);
    }

    /**
     * Reuse the item already linking to $url (anywhere in this menu), or add one.
     */
    private function place(int $menuId, ?int $parentId, string $label, string $url, int $sort): int
    {
        $existing = DB::table('menu_items')->where('menu_id', $menuId)->where('url', $url)->orderBy('id')->first();

        if (! $existing) {
            return $this->create($menuId, $parentId, $label, $url, $sort);
        }

        $this->remember($existing);
        DB::table('menu_items')->where('id', $existing->id)->update([
            'label' => $label, 'parent_id' => $parentId, 'sort_order' => $sort, 'is_enabled' => true, 'updated_at' => now(),
        ]);

        return $existing->id;
    }

    private function create(int $menuId, ?int $parentId, string $label, ?string $url, int $sort, string $type = 'url'): int
    {
        $id = DB::table('menu_items')->insertGetId([
            'menu_id' => $menuId, 'parent_id' => $parentId, 'destination_type' => $type, 'label' => $label, 'url' => $url,
            'target' => '_self', 'sort_order' => $sort, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->backup['created'][] = $id;

        return $id;
    }

    private function remember(object $item): void
    {
        if (collect($this->backup['items'])->contains('id', $item->id) || in_array($item->id, $this->backup['created'], true)) {
            return;
        }

        $this->backup['items'][] = [
            'id' => $item->id, 'label' => $item->label, 'parent_id' => $item->parent_id,
            'sort_order' => $item->sort_order, 'is_enabled' => (bool) $item->is_enabled,
        ];
    }
};
