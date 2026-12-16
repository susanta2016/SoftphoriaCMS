<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One entry in a page's, blog post's or tool's editorial history: a status
 * change (e.g. Draft → Editorial review) or a completed content review.
 * Append-only — written by HasEditorialReview, never edited.
 */
class ContentReview extends Model
{
    public const UPDATED_AT = null;

    public const ACTION_STATUS = 'status_changed';

    public const ACTION_REVIEWED = 'reviewed';

    protected $fillable = ['user_id', 'action', 'from_status', 'to_status', 'note', 'checklist'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'created_at' => 'datetime'];
    }

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
