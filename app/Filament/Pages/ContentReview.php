<?php

namespace App\Filament\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\BlogPost;
use App\Models\Page as CmsPage;
use App\Models\Setting;
use App\Models\Tool;
use App\Shared\Services\AuditLogService;
use App\Shared\Support\Editorial\EditorialChecklist;
use App\Shared\Support\Editorial\EditorialSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Website Setup → Content Review: the editorial workflow's settings and
 * work queues for Pages (incl. tool guides), Blog posts and Tools —
 * what is waiting for review, what is approved but not live, and which
 * live content is due for its periodic review.
 */
class ContentReview extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Website Setup';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'website-setup/content-review';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $title = 'Content Review';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(app(EditorialSettings::class)->all());
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Workflow')
                ->description('Draft → Editorial review → Approved → Published. Use "Submit for review", "Approve", "Return to draft" and "Mark as reviewed" on each page, post or tool.')
                ->schema([
                    Toggle::make('require_approval')
                        ->label('Require approval before publishing')
                        ->helperText('Content that has never been public can only be published or scheduled once it is Approved. Content that is or was already public is not affected.'),
                    TextInput::make('review_interval_months')
                        ->label('Review live content every (months)')
                        ->integer()->minValue(1)->maxValue(36)->required(),
                ])->columns(2),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Section::make('Waiting for editorial review')
                ->schema([Placeholder::make('queue_review')->hiddenLabel()->content(fn (): HtmlString => $this->table($this->items(fn (Builder $q) => $q->where('status', 'in_review'))))]),
            Section::make('Approved, not yet published')
                ->schema([Placeholder::make('queue_approved')->hiddenLabel()->content(fn (): HtmlString => $this->table($this->items(fn (Builder $q) => $q->where('status', 'approved'))))]),
            Section::make('Live content due for review')
                ->description(fn (): string => 'Published and never reviewed, or last reviewed more than '.app(EditorialSettings::class)->get('review_interval_months').' months ago. Reviewing does not change the publication or last-modified date.')
                ->schema([Placeholder::make('queue_due')->hiddenLabel()->content(fn (): HtmlString => $this->table($this->items(function (Builder $q): void {
                    $q->where('status', 'published')->where(fn (Builder $q) => $q->whereNull('last_reviewed_at')
                        ->orWhere('last_reviewed_at', '<', now()->subMonths((int) app(EditorialSettings::class)->get('review_interval_months'))));
                })))]),
            Section::make('Editorial checklist')
                ->description('Confirmed in full whenever content is approved or marked as reviewed.')
                ->collapsed()
                ->schema([Placeholder::make('checklist')->hiddenLabel()->content(new HtmlString('<ul style="list-style:disc;padding-left:1.25rem">'.collect(EditorialChecklist::ITEMS)->map(fn (string $item): string => '<li>'.e($item).'</li>')->implode('').'</ul>'))]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('save')->label('Save changes')->action(fn () => $this->save())];
    }

    public function save(): void
    {
        $state = $this->form->getState();
        app(EditorialSettings::class)->save($state);
        if ($entity = Setting::query()->where('group', EditorialSettings::GROUP)->first()) {
            app(AuditLogService::class)->record(Auth::user(), 'settings.updated', $entity, ['group' => EditorialSettings::GROUP, 'keys' => array_keys($state)]);
        }
        Notification::make()->title('Content review settings saved')->success()->send();
    }

    /**
     * @param  callable(Builder): mixed  $scope
     * @return Collection<int, array{type: string, title: string, status: string, reviewed: string, url: string}>
     */
    private function items(callable $scope): Collection
    {
        $sources = [
            'Page' => [CmsPage::query(), fn (CmsPage $m): string => $m->is_tool_guide ? 'Guide' : 'Page', 'title', PageResource::class],
            'Blog post' => [BlogPost::query(), fn (): string => 'Blog post', 'title', BlogPostResource::class],
            'Tool' => [Tool::query(), fn (): string => 'Tool', 'name', ToolResource::class],
        ];

        return collect($sources)->flatMap(function (array $source) use ($scope): Collection {
            [$query, $type, $titleColumn, $resource] = $source;

            return $query->tap(fn (Builder $q) => $scope($q))->orderBy('last_reviewed_at')->limit(100)->get()
                ->map(fn (Model $m): array => [
                    'type' => $type($m),
                    'title' => (string) $m->getAttribute($titleColumn),
                    'status' => (string) $m->status->getLabel(),
                    'reviewed' => $m->last_reviewed_at?->format('j M Y') ?? 'Never',
                    'url' => $resource::getUrl('edit', ['record' => $m]),
                ]);
        })->values();
    }

    /**
     * @param  Collection<int, array{type: string, title: string, status: string, reviewed: string, url: string}>  $rows
     */
    private function table(Collection $rows): HtmlString
    {
        if ($rows->isEmpty()) {
            return new HtmlString('<p style="opacity:.7">Nothing here.</p>');
        }

        $body = $rows->map(fn (array $r): string => '<tr><td style="padding:.35rem .75rem .35rem 0">'.e($r['type']).'</td><td style="padding:.35rem .75rem .35rem 0"><a href="'.e($r['url']).'" style="text-decoration:underline">'.e($r['title']).'</a></td><td style="padding:.35rem .75rem .35rem 0">'.e($r['status']).'</td><td style="padding:.35rem 0">'.e($r['reviewed']).'</td></tr>')->implode('');

        return new HtmlString('<table style="width:100%;font-size:.9em;text-align:left"><thead><tr><th>Type</th><th>Title</th><th>Status</th><th>Last reviewed</th></tr></thead><tbody>'.$body.'</tbody></table><p style="margin-top:.5rem;opacity:.7">'.$rows->count().' item(s)</p>');
    }
}
