<?php

namespace App\Filament\Support;

use App\Models\ContentReview;
use App\Models\User;
use App\Shared\Support\Editorial\EditorialChecklist;
use App\Shared\Support\Editorial\EditorialWorkflow;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/**
 * The editorial workflow actions shared by Pages (incl. tool guides), Blog
 * posts and Tools: Draft → Editorial review → Approved → Published, plus
 * "Mark as reviewed" for content that is already live.
 *
 * Approving and reviewing both require the whole EditorialChecklist to be
 * confirmed. None of these actions changes a publication date, and
 * "Mark as reviewed" does not change updated_at either.
 */
final class EditorialActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::submitForReview(), self::approve(), self::returnToDraft(), self::markReviewed()];
    }

    public static function submitForReview(): Action
    {
        return Action::make('submitForReview')
            ->label('Submit for review')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('info')
            ->visible(fn (?Model $record): bool => $record?->rawStatus() === 'draft')
            ->schema([
                Textarea::make('note')->label('Note for the reviewer (optional)')->rows(3)->maxLength(2000),
            ])
            ->modalDescription('Moves this to "Editorial review". It stays hidden from the public.')
            ->action(function (Model $record, array $data, $livewire): void {
                self::transition($record, 'in_review', $data['note'] ?? null, $livewire);
                Notification::make()->title('Submitted for editorial review')->success()->send();
            });
    }

    public static function approve(): Action
    {
        return Action::make('approveContent')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('primary')
            ->visible(fn (?Model $record): bool => $record?->rawStatus() === 'in_review')
            ->schema(self::checklistSchema('Approving records a completed review. Publishing is still a separate step.'))
            ->modalDescription('Confirm every item on the editorial checklist.')
            ->action(function (Model $record, array $data, $livewire): void {
                /** @var User $actor */
                $actor = Auth::user();
                $record->markReviewed($actor, $data['checklist'], $data['note'] ?? null);
                self::transition($record, 'approved', $data['note'] ?? null, $livewire);
                Notification::make()->title('Approved — ready to publish')->success()->send();
            });
    }

    public static function returnToDraft(): Action
    {
        return Action::make('returnToDraft')
            ->label('Return to draft')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (?Model $record): bool => $record !== null && in_array($record->rawStatus(), ['in_review', 'approved'], true))
            ->schema([
                Textarea::make('note')->label('What needs to change?')->required()->rows(3)->maxLength(2000),
            ])
            ->action(function (Model $record, array $data, $livewire): void {
                self::transition($record, 'draft', $data['note'], $livewire);
                Notification::make()->title('Returned to draft')->success()->send();
            });
    }

    public static function markReviewed(): Action
    {
        return Action::make('markReviewed')
            ->label('Mark as reviewed')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('gray')
            ->visible(fn (?Model $record): bool => $record !== null && ! in_array($record->rawStatus(), ['draft', 'in_review'], true))
            ->schema(self::checklistSchema('Sets "Last reviewed" to today. The publication and last-modified dates are not changed.'))
            ->modalDescription('Record that you checked this content against the editorial checklist.')
            ->action(function (Model $record, array $data, $livewire): void {
                /** @var User $actor */
                $actor = Auth::user();
                $record->markReviewed($actor, $data['checklist'], $data['note'] ?? null);
                self::refresh($livewire);
                Notification::make()->title('Review recorded')->success()->send();
            });
    }

    /**
     * Read-only history for the edit form's sidebar.
     */
    public static function historyPlaceholder(): Placeholder
    {
        return Placeholder::make('editorial_history')
            ->label('Editorial history')
            ->visible(fn (?Model $record): bool => $record?->exists ?? false)
            ->content(function (?Model $record): HtmlString {
                $entries = $record?->editorialHistory()->with('user')->limit(8)->get() ?? collect();
                $reviewed = $record?->last_reviewed_at
                    ? 'Last reviewed '.e($record->last_reviewed_at->format('j M Y')).($record->lastReviewer ? ' by '.e($record->lastReviewer->name) : '')
                    : 'Not reviewed yet';

                $items = $entries->map(function (ContentReview $entry): string {
                    $what = $entry->action === ContentReview::ACTION_REVIEWED
                        ? 'Reviewed (checklist confirmed)'
                        : e(self::label($entry->from_status) ? self::label($entry->from_status).' → ' : '').e(self::label($entry->to_status) ?? '—');
                    $who = $entry->user ? ' · '.e($entry->user->name) : '';
                    $note = $entry->note ? '<br><span style="opacity:.75">'.e($entry->note).'</span>' : '';

                    return '<li style="margin-top:.35rem">'.e($entry->created_at?->format('j M Y H:i')).' — '.$what.$who.$note.'</li>';
                })->implode('');

                return new HtmlString('<p><strong>'.$reviewed.'</strong></p>'.($items ? '<ul style="font-size:.85em">'.$items.'</ul>' : ''));
            });
    }

    /**
     * Tooltip/description text for a publish control the workflow blocks.
     */
    public static function blocks(?Model $record, string $target = 'published'): bool
    {
        return ! app(EditorialWorkflow::class)->allows($record, $target);
    }

    private static function label(?string $status): ?string
    {
        return match ($status) {
            null => null,
            'draft' => 'Draft',
            'in_review' => 'Editorial review',
            'approved' => 'Approved',
            'published' => 'Published',
            'scheduled' => 'Scheduled',
            'unpublished' => 'Unpublished',
            'archived' => 'Archived',
            default => $status,
        };
    }

    /**
     * @return list<Field>
     */
    private static function checklistSchema(string $help): array
    {
        return [
            CheckboxList::make('checklist')
                ->label('Editorial checklist')
                ->options(EditorialChecklist::options())
                ->required()
                ->rule('size:'.count(EditorialChecklist::ITEMS))
                ->validationMessages(['size' => 'Every item must be confirmed. If one fails, return the content to draft instead.'])
                ->helperText($help),
            Textarea::make('note')->label('Review note (optional)')->rows(3)->maxLength(2000),
        ];
    }

    private static function transition(Model $record, string $status, ?string $note, mixed $livewire): void
    {
        $record->withEditorialNote($note)->forceFill(['status' => $status])->save();
        self::refresh($livewire);
    }

    private static function refresh(mixed $livewire): void
    {
        if (is_object($livewire) && method_exists($livewire, 'refreshFormData')) {
            $livewire->refreshFormData(['status']);
        }
    }
}
