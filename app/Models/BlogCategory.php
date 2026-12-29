<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A blog category (Admin → Blog → Categories). Each post has at most one;
 * each category has an indexable archive at /blog/category/{slug}.
 */
#[Fillable(['name', 'slug', 'description', 'sort_order', 'created_by', 'updated_by'])]
class BlogCategory extends Model
{
    /**
     * An archive with fewer live posts than this is thin (it repeats the
     * post cards already on /blog), so it renders noindex, follow and stays
     * out of the sitemap. An admin-set Robots value on the category's SEO
     * tab still wins.
     */
    public const int MIN_INDEXABLE_POSTS = 3;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public function url(): string
    {
        return route('blog.category', $this);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
