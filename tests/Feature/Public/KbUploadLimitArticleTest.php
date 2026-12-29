<?php

namespace Tests\Feature\Public;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Database\Seeders\KbUploadLimitArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KbUploadLimitArticleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_a_draft_once_and_never_overwrites_edits(): void
    {
        User::factory()->create();

        $this->seed(KbUploadLimitArticleSeeder::class);
        $post = BlogPost::query()->where('slug', KbUploadLimitArticleSeeder::SLUG)->firstOrFail();

        $this->assertSame(BlogPostStatus::Draft, $post->status);
        $this->assertSame('image-media', $post->category->slug);
        $this->assertLessThanOrEqual(60, mb_strlen($post->seo->meta_title));
        $this->assertLessThanOrEqual(160, mb_strlen($post->seo->meta_description));
        $this->assertLessThanOrEqual(300, mb_strlen($post->excerpt));

        $post->update(['title' => 'Edited by an admin']);
        $this->seed(KbUploadLimitArticleSeeder::class);

        $this->assertSame('Edited by an admin', $post->fresh()->title);
        $this->assertSame(1, BlogPost::query()->where('slug', KbUploadLimitArticleSeeder::SLUG)->count());
    }

    public function test_the_published_article_renders_with_its_tables_and_tool_links(): void
    {
        User::factory()->create();
        $this->seed(KbUploadLimitArticleSeeder::class);
        BlogPost::query()->where('slug', KbUploadLimitArticleSeeder::SLUG)
            ->update(['status' => BlogPostStatus::Published, 'published_at' => now()->subMinute()]);

        $this->get('/blog/'.KbUploadLimitArticleSeeder::SLUG)
            ->assertOk()
            ->assertSee('<table>', false)
            ->assertSee('href="/tools/exact-image-kb-optimizer"', false)
            ->assertSee('href="/tools/image-requirements-checker"', false)
            ->assertSee('400,267 bytes');
    }
}
