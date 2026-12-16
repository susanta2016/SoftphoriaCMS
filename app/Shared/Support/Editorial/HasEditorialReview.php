<?php

namespace App\Shared\Support\Editorial;

use App\Models\ContentReview;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Editorial history for Page, BlogPost and Tool: every status change is
 * logged to content_reviews, and markReviewed() records a completed review.
 *
 * @property Carbon|null $last_reviewed_at
 */
trait HasEditorialReview
{
    /** A note to store with the next logged status change (e.g. why it was returned). */
    protected ?string $editorialNote = null;

    public static function bootHasEditorialReview(): void
    {
        static::created(function (self $model): void {
            $model->logEditorial(ContentReview::ACTION_STATUS, null, $model->rawStatus());
        });

        static::updated(function (self $model): void {
            if ($model->wasChanged('status')) {
                $model->logEditorial(ContentReview::ACTION_STATUS, $model->getRawOriginal('status'), $model->rawStatus(), $model->editorialNote);
                $model->editorialNote = null;
            }
        });
    }

    public function initializeHasEditorialReview(): void
    {
        $this->mergeCasts(['last_reviewed_at' => 'datetime']);
    }

    public function withEditorialNote(?string $note): static
    {
        $this->editorialNote = filled($note) ? $note : null;

        return $this;
    }

    public function editorialHistory(): MorphMany
    {
        return $this->morphMany(ContentReview::class, 'reviewable')->latest('created_at')->latest('id');
    }

    public function lastReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_reviewed_by');
    }

    /**
     * Record that $reviewer checked the content against the editorial
     * checklist. Deliberately touches neither updated_at nor the
     * publication date: a review is not an edit.
     *
     * @param  list<string>  $checklist  keys of EditorialChecklist::ITEMS
     */
    public function markReviewed(User $reviewer, array $checklist, ?string $note = null): ContentReview
    {
        static::withoutTimestamps(fn () => $this->forceFill([
            'last_reviewed_at' => now(),
            'last_reviewed_by' => $reviewer->getKey(),
        ])->saveQuietly());

        return $this->logEditorial(ContentReview::ACTION_REVIEWED, null, null, $note, array_values($checklist), $reviewer->getKey());
    }

    public function rawStatus(): ?string
    {
        $status = $this->getAttribute('status');

        return $status instanceof BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }

    /**
     * @param  list<string>|null  $checklist
     */
    protected function logEditorial(string $action, ?string $from, ?string $to, ?string $note = null, ?array $checklist = null, ?int $userId = null): ContentReview
    {
        return $this->editorialHistory()->create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'checklist' => $checklist,
        ]);
    }
}
