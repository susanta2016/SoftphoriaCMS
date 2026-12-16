<?php

namespace App\Models;

use App\Enums\PageStatus;
use App\Enums\PageTemplate;
use App\Models\Concerns\HasPublicId;
use App\Shared\Support\Editorial\HasEditorialReview;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'slug', 'template', 'is_tool_guide', 'status', 'summary', 'publish_at', 'featured_image_id'])]
class Page extends Model
{
    use HasEditorialReview, HasPublicId, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'template' => PageTemplate::class,
            'is_tool_guide' => 'boolean',
            'publish_at' => 'datetime',
        ];
    }

    /**
     * The public path without a leading slash: tool guides live under
     * /tools (served by ToolController::show() when no live Tool has the
     * slug), every other page at the site root.
     */
    public function publicPath(): string
    {
        return ($this->is_tool_guide ? 'tools/' : '').$this->slug;
    }

    public function url(): string
    {
        return $this->is_tool_guide ? route('tools.show', $this->slug) : route('pages.show', $this->slug);
    }

    /**
     * The only query ADMIN-007 Navigation is allowed to run against Pages —
     * a `type=page` menu item may only reference a currently-published page
     * (ADMIN-006 §H). No relation exists in the other direction.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', PageStatus::Published);
    }

    public function featuredImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'featured_image_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PageRevision::class);
    }

    public function faqItems(): HasMany
    {
        return $this->hasMany(PageFaqItem::class);
    }

    public function redirects(): HasMany
    {
        return $this->hasMany(PageRedirect::class);
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }
}
