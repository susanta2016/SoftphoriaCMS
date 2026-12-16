<?php

namespace Tests\Feature;

use App\Actions\Page\PublishPageAction;
use App\Enums\BlogPostStatus;
use App\Enums\PageStatus;
use App\Enums\ToolStatus;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Models\BlogPost;
use App\Models\ContentReview;
use App\Models\Page;
use App\Models\Tool;
use App\Shared\Support\Blog\BlogContent;
use App\Shared\Support\Editorial\EditorialChecklist;
use App\Shared\Support\Editorial\EditorialSettings;
use App\Shared\Support\Editorial\EditorialWorkflow;
use App\Tools\ToolPublisher;
use Database\Seeders\UtmBuilderToolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\CreatesBlogContent;
use Tests\TestCase;

/**
 * AdSense remediation Phase C: Draft → Editorial review → Approved →
 * Published, the review log, "Mark as reviewed" (which must not touch
 * publication or modified dates), the approval gate and the public
 * bylines.
 */
class EditorialWorkflowTest extends TestCase
{
    use CreatesBlogContent, RefreshDatabase;

    public function test_status_changes_are_logged_with_who_and_an_optional_note(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $post = $this->livePost(['status' => BlogPostStatus::Draft]);

        $post->withEditorialNote('Ready for a check')->forceFill(['status' => 'in_review'])->save();

        $entries = $post->editorialHistory()->get();
        $this->assertCount(2, $entries); // created + submitted
        $latest = $entries->first();
        $this->assertSame(['draft', 'in_review'], [$latest->from_status, $latest->to_status]);
        $this->assertSame('Ready for a check', $latest->note);
        $this->assertSame($admin->id, $latest->user_id);
        $this->assertSame(BlogPostStatus::InReview, $post->refresh()->status);
    }

    public function test_marking_reviewed_changes_neither_the_publication_nor_the_modified_date(): void
    {
        $admin = $this->admin();
        $post = $this->livePost();
        $published = $post->published_at->toDateTimeString();
        $updated = $post->updated_at->toDateTimeString();

        Carbon::setTestNow(now()->addMonth());
        $post->markReviewed($admin, array_keys(EditorialChecklist::ITEMS), 'Links checked');
        Carbon::setTestNow();

        $post->refresh();
        $this->assertSame($published, $post->published_at->toDateTimeString());
        $this->assertSame($updated, $post->updated_at->toDateTimeString());
        $this->assertTrue($post->last_reviewed_at->gt($post->updated_at));
        $this->assertSame($admin->id, $post->last_reviewed_by);

        $review = $post->editorialHistory()->where('action', ContentReview::ACTION_REVIEWED)->sole();
        $this->assertSame(array_keys(EditorialChecklist::ITEMS), $review->checklist);
        $this->assertSame('Links checked', $review->note);
    }

    public function test_admin_moves_a_post_through_review_and_approval_with_the_full_checklist(): void
    {
        $admin = $this->admin();
        $post = $this->livePost(['status' => BlogPostStatus::Draft]);

        $page = fn () => Livewire::actingAs($admin)->test(EditBlogPost::class, ['record' => $post->getRouteKey()]);

        $page()->callAction('submitForReview', data: ['note' => 'Please check'])->assertHasNoActionErrors();
        $this->assertSame(BlogPostStatus::InReview, $post->refresh()->status);

        $page()->callAction('approveContent', data: ['checklist' => ['original', 'useful']])
            ->assertHasActionErrors(['checklist']);
        $this->assertSame(BlogPostStatus::InReview, $post->refresh()->status);

        $page()->callAction('approveContent', data: ['checklist' => array_keys(EditorialChecklist::ITEMS)])->assertHasNoActionErrors();
        $post->refresh();
        $this->assertSame(BlogPostStatus::Approved, $post->status);
        $this->assertNotNull($post->last_reviewed_at);

        $page()->callAction('returnToDraft', data: ['note' => ''])->assertHasActionErrors(['note']);
        $page()->callAction('returnToDraft', data: ['note' => 'Needs a source'])->assertHasNoActionErrors();
        $this->assertSame(BlogPostStatus::Draft, $post->refresh()->status);
    }

    public function test_approval_gate_blocks_publishing_unapproved_content_only_when_switched_on(): void
    {
        $admin = $this->admin();
        $page = Page::query()->create(['title' => 'Draft page', 'slug' => 'draft-page', 'status' => PageStatus::Draft, 'template' => 'standard']);

        $workflow = app(EditorialWorkflow::class);
        $this->assertTrue($workflow->allows($page, 'published'), 'off by default');

        app(EditorialSettings::class)->save(['require_approval' => true, 'review_interval_months' => 12]);
        $workflow = app(EditorialWorkflow::class);
        $this->assertFalse($workflow->allows($page, 'published'));
        $this->assertFalse($workflow->allows($page, 'scheduled'));
        $this->assertTrue($workflow->allows($page, 'in_review'));

        try {
            app(PublishPageAction::class)->handle($page, $admin);
            $this->fail('Publishing a draft should be refused');
        } catch (ValidationException) {
            $this->assertSame(PageStatus::Draft, $page->refresh()->status);
        }

        $page->forceFill(['status' => 'approved'])->save();
        app(PublishPageAction::class)->handle($page->refresh(), $admin);
        $this->assertSame(PageStatus::Published, $page->refresh()->status);
        $this->assertNotNull($page->publish_at);

        // Already-public content can be republished.
        $page->forceFill(['status' => 'archived'])->save();
        $this->assertTrue($workflow->allows($page->refresh(), 'published'));
    }

    public function test_tool_publisher_lists_editorial_approval_as_a_requirement_when_required(): void
    {
        $this->admin();
        $this->seed(UtmBuilderToolSeeder::class);
        $tool = Tool::query()->where('slug', 'utm-builder')->sole();
        $publisher = app(ToolPublisher::class);

        $this->assertSame([], $publisher->missingRequirements($tool));

        app(EditorialSettings::class)->save(['require_approval' => true, 'review_interval_months' => 12]);
        $this->assertContains('Editorial approval (move it to Editorial review, then Approved)', $publisher->missingRequirements($tool));

        $tool->forceFill(['status' => ToolStatus::Approved])->save();
        $this->assertSame([], $publisher->missingRequirements($tool->refresh()));
    }

    public function test_new_workflow_states_are_never_public(): void
    {
        $this->livePost(['slug' => 'in-review', 'status' => BlogPostStatus::InReview]);
        $this->livePost(['slug' => 'approved', 'status' => BlogPostStatus::Approved]);

        $this->get('/blog/in-review')->assertNotFound();
        $this->get('/blog/approved')->assertNotFound();
        $this->assertSame(0, BlogPost::query()->live()->count());
    }

    public function test_public_bylines_show_the_author_and_dates_and_fall_back_to_the_site_name(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['name' => 'Susanta Bera'])->save();
        $post = $this->livePost(['slug' => 'with-author', 'author_id' => $admin->id]);
        $post->markReviewed($admin, array_keys(EditorialChecklist::ITEMS));

        $this->get('/blog/with-author')->assertOk()
            ->assertSee('Susanta Bera')
            ->assertSee('Last reviewed', false)
            ->assertSee('<a href="'.url('/about').'" class="hover:underline">Susanta Bera</a>', false);

        $this->livePost(['slug' => 'no-author']);
        $this->get('/blog/no-author')->assertOk()->assertSee('By <a href="'.url('/about').'"', false);

        $this->seed(UtmBuilderToolSeeder::class);
        Tool::query()->where('slug', 'utm-builder')->update(['status' => 'published', 'published_at' => now()->subDays(3), 'created_by' => null]);
        $this->get('/tools/utm-builder')->assertOk()
            ->assertSee('data-byline', false)
            ->assertSee('Published <time', false)
            ->assertDontSee('Last reviewed', false);
    }

    public function test_an_h1_in_a_post_body_is_shown_as_a_section_heading(): void
    {
        $prepared = BlogContent::prepare('<h1>Duplicate title</h1><p>Intro</p><h2>Section</h2>');

        $this->assertStringNotContainsString('<h1', $prepared['html']);
        $this->assertStringContainsString('<h2 id="duplicate-title">Duplicate title</h2>', $prepared['html']);
    }

    public function test_content_review_screen_lists_the_queues(): void
    {
        $admin = $this->admin();
        $this->livePost(['title' => 'Waiting post', 'status' => BlogPostStatus::InReview]);
        $this->livePost(['title' => 'Never reviewed post']);

        $this->actingAs($admin)->get('/admin/website-setup/content-review')->assertOk()
            ->assertSee('Waiting for editorial review')
            ->assertSee('Waiting post')
            ->assertSee('Never reviewed post')
            ->assertSee('Require approval before publishing');
    }
}
