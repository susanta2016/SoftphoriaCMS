<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Enums\MediaCategory;
use App\Enums\ModuleKey;
use App\Enums\PageSectionType;
use App\Enums\PageStatus;
use App\Enums\PageTemplate;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Support\EditorialActions;
use App\Filament\Support\Media\MediaPicker;
use App\Filament\Support\Media\RichEditorMediaAttachments;
use App\Filament\Support\Seo\SeoFields;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Service;
use App\Models\Tool;
use App\Models\User;
use App\Shared\Support\Editorial\EditorialWorkflow;
use App\Shared\Support\Pages\GalleryItemIcons;
use App\Shared\Support\Pages\PageSectionSummary;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Sections are a plain array field (not a Filament relationship-repeater)
 * so CreatePageAction/UpdatePageAction — not Filament's automatic
 * relationship save — own reconciling page_sections, writing the revision
 * snapshot, and detecting a slug change. Same reasoning as MenuForm's
 * items Repeater. CMS-001: that Repeater is a compact list whose section
 * fields open in a modal — see sectionManager().
 */
class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Grid::make(['default' => 1, 'lg' => 12])
                    ->schema([
                        Group::make([
                            Section::make('Page')
                                ->columns(2)
                                ->schema([
                                    TextInput::make('title')
                                        ->required()
                                        ->maxLength(255)
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(function (string $operation, ?string $state, Set $set, Get $get): void {
                                            if ($operation === 'create') {
                                                $slug = Str::slug($state ?? '');
                                                $set('slug', $slug);
                                                SeoFields::syncCanonicalUrlIfAuto($set, $get, 'seo.canonical_url', 'seo.canonical_url_is_auto', self::publicPath($get, $slug));
                                            }
                                        })
                                        ->columnSpanFull(),
                                    TextInput::make('slug')
                                        ->required()
                                        ->maxLength(255)
                                        ->unique(table: Page::class, column: 'slug', ignoreRecord: true)
                                        ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                            if ($get('is_tool_guide') && Tool::query()->where('slug', $value)->exists()) {
                                                $fail('A tool already uses this slug, and a tool always takes priority at /tools/{slug}.');
                                            }
                                        })
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn (?string $state, Set $set, Get $get) => SeoFields::syncCanonicalUrlIfAuto($set, $get, 'seo.canonical_url', 'seo.canonical_url_is_auto', self::publicPath($get, $state)))
                                        ->helperText('Auto-filled from the title — override it if needed. Changing it on an existing page creates a redirect from the old slug.'),
                                    Select::make('template')
                                        ->options(PageTemplate::options())
                                        ->default(PageTemplate::Standard->value)
                                        ->required(),
                                    Toggle::make('is_tool_guide')
                                        ->label('Tool guide')
                                        ->helperText('Serve this page at /tools/{slug} instead of /{slug}, for guides that support a tool. A tool with the same slug always takes priority.')
                                        ->live()
                                        ->afterStateUpdated(fn (Set $set, Get $get) => SeoFields::syncCanonicalUrlIfAuto($set, $get, 'seo.canonical_url', 'seo.canonical_url_is_auto', self::publicPath($get)))
                                        ->columnSpanFull(),
                                ]),

                            Section::make('Content')
                                ->description('Structured content blocks, in page order — drag to reorder, Edit to change one. Changes are kept when you save the page.')
                                ->schema([
                                    self::sectionManager(),
                                ]),

                            Section::make('SEO & Social')
                                ->description('Independent per-page metadata (title, description, canonical, Open Graph, Twitter card, structured data).')
                                ->collapsed()
                                ->schema([
                                    SeoFields::metaTitle(),
                                    ...SeoFields::canonicalUrlFields(
                                        'seo.canonical_url',
                                        'seo.canonical_url_is_auto',
                                        fn (Get $get): string => self::publicPath($get),
                                    ),
                                    SeoFields::metaDescription()->columnSpanFull(),
                                    SeoFields::metaKeywords(),
                                    TextInput::make('seo.robots')->label('Robots')->maxLength(255)->placeholder('index, follow'),
                                    TextInput::make('seo.og_title')->label('Open Graph title')->maxLength(255),
                                    MediaPicker::make('seo.og_image_media_id', 'Open Graph image'),
                                    Textarea::make('seo.og_description')->label('Open Graph description')->rows(2)->maxLength(500)->columnSpanFull(),
                                    TextInput::make('seo.twitter_title')->label('Twitter title')->maxLength(255),
                                    MediaPicker::make('seo.twitter_image_media_id', 'Twitter image'),
                                    Textarea::make('seo.twitter_description')->label('Twitter description')->rows(2)->maxLength(500)->columnSpanFull(),
                                ])
                                ->columns(2),

                            Section::make('Page Settings')
                                ->collapsed()
                                ->columns(2)
                                ->schema([
                                    Textarea::make('summary')
                                        ->rows(2)
                                        ->maxLength(65535)
                                        ->columnSpanFull(),
                                    MediaPicker::make('featured_image_id', 'Featured Image')
                                        ->columnSpanFull(),
                                    Select::make('author_id')
                                        ->label('Author')
                                        ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                                        ->searchable()
                                        ->preload(),
                                ]),
                        ])->columnSpan(['default' => 12, 'lg' => 7]),

                        Group::make([
                            Section::make('Status')
                                ->schema([
                                    Placeholder::make('status_display')
                                        ->label('Current status')
                                        ->content(fn (?Page $record): string => $record ? $record->status->getLabel() : PageStatus::Draft->getLabel()),
                                    Select::make('status')
                                        ->options(PageStatus::options())
                                        ->disableOptionWhen(fn (string $value): bool => in_array($value, EditorialWorkflow::PUBLIC_STATES, true) && app(EditorialWorkflow::class)->requiresApproval())
                                        ->default(PageStatus::Draft->value)
                                        ->required()
                                        ->live()
                                        ->hidden(fn (?string $operation): bool => $operation === 'edit')
                                        ->helperText('After creation, status is changed from the actions below.'),
                                    DateTimePicker::make('publish_at')
                                        ->label('Publish at')
                                        ->native(false)
                                        ->helperText('Required to schedule a page — a scheduled command publishes it automatically once this passes.')
                                        ->visible(fn (?string $operation, Get $get): bool => $operation !== 'edit' && $get('status') === PageStatus::Scheduled->value),

                                    Actions::make([PageResource::publishAction()->outlined()])->key('publishActions')->fullWidth()
                                        ->visible(fn (?string $operation): bool => $operation === 'edit'),
                                    Actions::make([PageResource::unpublishAction()->outlined()])->key('unpublishActions')->fullWidth()
                                        ->visible(fn (?string $operation): bool => $operation === 'edit'),
                                    Actions::make([PageResource::archiveAction()->outlined()])->key('archiveActions')->fullWidth()
                                        ->visible(fn (?string $operation): bool => $operation === 'edit'),
                                    Actions::make([PageResource::scheduleAction()->outlined()])->key('scheduleActions')->fullWidth()
                                        ->visible(fn (?string $operation): bool => $operation === 'edit'),
                                    Actions::make(array_map(fn ($action) => $action->outlined(), EditorialActions::all()))->key('editorialActions')->fullWidth()
                                        ->visible(fn (?string $operation): bool => $operation === 'edit'),
                                    EditorialActions::historyPlaceholder(),
                                ]),

                            Section::make('Navigation')
                                ->schema([
                                    Actions::make([PageResource::addToNavigationAction()->outlined()])->key('addToNavigationActions')->fullWidth(),
                                ])
                                ->visible(fn (?string $operation): bool => $operation === 'edit'),

                            Section::make('Preview')
                                ->description('Opens the structured content in a new browser tab — this page stays open.')
                                ->schema([
                                    Actions::make([PageResource::previewAction()])->key('previewActions')->fullWidth(),
                                ])
                                ->visible(fn (?string $operation): bool => $operation === 'edit'),

                            Section::make('Revisions')
                                ->collapsed()
                                ->schema([
                                    Placeholder::make('revisions_display')
                                        ->hiddenLabel()
                                        ->content(fn (?Page $record): HtmlString => self::renderRevisions($record)),
                                    Actions::make([PageResource::restoreRevisionAction()->outlined()])->key('restoreRevisionActions')->fullWidth(),
                                ])
                                ->visible(fn (?string $operation): bool => $operation === 'edit'),
                        ])->columnSpan(['default' => 12, 'lg' => 5]),
                    ]),
            ]);
    }

    /**
     * CMS-001 — the compact section list. Still the same plain `sections`
     * array Repeater (so drag-to-reorder, the item `id` round-trip and
     * SyncsPageSections' sort_order-follows-submission-order are unchanged),
     * but each item now renders only a label + one-line summary
     * (PageSectionSummary). The full, type-specific fields live in
     * sectionSchema() and open in a modal via the Edit / Add section
     * actions, which write straight back into that item's raw state.
     *
     * Because the item schema holds no fields, saving the page passes every
     * section's stored keys through untouched (including legacy ones like a
     * pre-WEB-101 Gallery's content_json.media_ids) — only the section
     * actually edited in the modal changes.
     */
    private static function sectionManager(): Repeater
    {
        return Repeater::make('sections')
            ->hiddenLabel()
            ->reorderable()
            ->defaultItems(0)
            ->itemLabel(fn (Repeater $component, string $key, ?int $index): string => PageSectionSummary::label(self::rawSection($component, $key), $index))
            ->schema([
                Placeholder::make('summary')
                    ->hiddenLabel()
                    ->content(fn (Get $get): string => PageSectionSummary::summary([
                        'section_type' => $get('section_type'),
                        'title' => $get('title'),
                        'content_json' => $get('content_json'),
                    ])),
            ])
            ->extraItemActions([
                Action::make('editSection')
                    ->label('Edit')
                    ->icon(Heroicon::PencilSquare)
                    ->button()
                    ->modalHeading(fn (array $arguments, Repeater $component): string => 'Edit section: '.PageSectionSummary::label(self::rawSection($component, $arguments['item'] ?? '')))
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalSubmitActionLabel('Apply')
                    ->fillForm(fn (array $arguments, Repeater $component): array => self::withGalleryItemsHydrated(self::rawSection($component, $arguments['item'] ?? '')))
                    ->schema([Grid::make(2)->schema(self::sectionSchema())])
                    ->action(function (array $data, array $arguments, Repeater $component): void {
                        $items = $component->getRawState() ?? [];
                        $key = $arguments['item'] ?? null;

                        if ($key === null || ! array_key_exists($key, $items)) {
                            return;
                        }

                        $items[$key] = self::applySectionEdit($items[$key], $data);
                        $component->rawState($items);
                        $component->callAfterStateUpdated();
                    }),
            ])
            ->addActionLabel('Add section')
            ->addActionAlignment(Alignment::Center)
            ->addAction(fn (Action $action): Action => $action
                ->icon(Heroicon::Plus)
                ->modalHeading('Add section')
                ->modalDescription('Choose the section type — its fields appear below.')
                ->modalWidth(Width::FourExtraLarge)
                ->modalSubmitActionLabel('Add section')
                ->schema([Grid::make(2)->schema(self::sectionSchema())])
                ->action(function (array $data, Repeater $component): void {
                    $items = $component->getRawState() ?? [];
                    $items[$component->generateUuid() ?? count($items)] = self::applySectionEdit([], $data);
                    $component->rawState($items);
                    $component->callAfterStateUpdated();
                }))
            ->deleteAction(fn (Action $action): Action => $action
                ->requiresConfirmation()
                ->modalHeading('Delete this section?')
                ->modalDescription('The section is removed from the page when you save it. Leaving without saving keeps it.'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function rawSection(Repeater $component, string $key): array
    {
        $section = ($component->getRawState() ?? [])[$key] ?? [];

        return is_array($section) ? $section : [];
    }

    /**
     * WEB-101 item E — a Gallery section saved before the Gallery repeater
     * existed only has the old flat content_json.media_ids array. Hydrate
     * it into the content_json.gallery_items shape when that section's Edit
     * modal opens, so its existing images show in the repeater instead of
     * an empty list. Only a section actually edited and applied is
     * converted; the public page still renders the old shape unchanged
     * (CMS-001 moved this from page load, where every page save used to
     * rewrite untouched legacy galleries).
     *
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private static function withGalleryItemsHydrated(array $section): array
    {
        $content = $section['content_json'] ?? null;

        if (($section['section_type'] ?? null) !== PageSectionType::Gallery->value
            || ! is_array($content)
            || ! empty($content['gallery_items'] ?? null)
            || empty($content['media_ids'] ?? null)) {
            return $section;
        }

        $section['content_json']['gallery_items'] = collect($content['media_ids'])
            ->map(fn ($id) => ['media_id' => $id, 'title' => null, 'description' => null, 'url' => null])
            ->all();

        return $section;
    }

    /**
     * Merges the Edit/Add modal's submitted fields into one section's raw
     * state. The modal only returns the fields visible for the chosen type,
     * so content_json is merged over the stored one — keys the form doesn't
     * know about (legacy data) survive an edit. Switching the section's
     * type starts content_json fresh instead, so a former type's leftovers
     * aren't carried along.
     *
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function applySectionEdit(array $section, array $data): array
    {
        $storedContent = is_array($section['content_json'] ?? null) ? $section['content_json'] : [];
        $submittedContent = is_array($data['content_json'] ?? null) ? $data['content_json'] : [];
        $typeChanged = isset($section['section_type']) && $section['section_type'] !== $data['section_type'];

        return [
            ...$section,
            'section_type' => $data['section_type'],
            'title' => $data['title'] ?? null,
            'is_enabled' => (bool) ($data['is_enabled'] ?? true),
            'content_json' => $typeChanged ? $submittedContent : array_replace($storedContent, $submittedContent),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private static function sectionSchema(): array
    {
        return [
            Select::make('section_type')
                ->label('Type')
                ->options(PageSectionType::options())
                ->required()
                ->live()
                // Style's options differ per type (Services has no 'simple'),
                // so keep its value valid for the newly chosen type.
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    $styles = self::styleOptions($state);

                    if (! array_key_exists((string) $get('content_json.style'), $styles)) {
                        $set('content_json.style', array_key_first($styles));
                    }
                }),
            TextInput::make('title')
                ->label('Admin label')
                ->maxLength(255)
                ->helperText('For your own reference in this list — not necessarily rendered.'),
            Toggle::make('is_enabled')
                ->default(true)
                ->columnSpanFull(),

            // WEB-102 browser-verification pass: a small eyebrow/kicker label
            // shown above the Heading (e.g. "TECHNOLOGY & IT SOLUTION" above
            // "Excellent IT Services for your success") — the live reference
            // site uses this on both its Hero and its "Explore Our Expert"
            // CTA-style section. Optional; omitted when blank.
            //
            // WEB-103: Gallery and Testimonials sections share the same
            // eyebrow/heading header as Hero/Cta — the redesigned homepage
            // gives every block a small label + heading (e.g. "OUR SERVICES"
            // / "Technology solutions built around your business.").
            TextInput::make('content_json.eyebrow')->label('Eyebrow (small label above the heading)')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::Gallery, PageSectionType::Testimonials, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::ImageText, PageSectionType::Tools, PageSectionType::ToolGuides])),
            Textarea::make('content_json.heading')->label('Heading')->rows(2)
                ->helperText('Line breaks are kept.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::Gallery, PageSectionType::Testimonials, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::ImageText, PageSectionType::Tools, PageSectionType::ToolGuides])),
            TextInput::make('content_json.heading_highlight')->label('Highlighted heading ending')
                ->helperText('Optional — shown on its own line after the heading, in the accent color (e.g. "business forward.").')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero])),
            Textarea::make('content_json.subheading')->label('Subheading')->rows(2)
                ->helperText(fn (Get $get): ?string => $get('section_type') === PageSectionType::ImageText->value ? 'Optional. For the Profile style, the person\'s role (e.g. "Founder & Lead Developer").' : null)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::ImageText])),
            // WEB-102: a body paragraph under the CTA heading, e.g. the
            // reference site's "Fully dedicated to the best solutions."
            // section. Cta previously had no body text field, only a
            // heading + button. WEB-103: also a Gallery's intro line.
            Textarea::make('content_json.description')->label('Description')->rows(3)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Cta, PageSectionType::Gallery, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::Tools, PageSectionType::ToolGuides])),
            MediaPicker::make('content_json.media_id', 'Image')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::ImageText])),
            TextInput::make('content_json.cta_label')->label('Button label')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::ImageText])),
            TextInput::make('content_json.cta_url')->label('Button URL')->maxLength(255)
                ->helperText('An absolute URL, a relative path (e.g. /music), or # while the destination isn\'t built yet.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::ImageText])),

            TextInput::make('content_json.secondary_cta_label')->label('Secondary button label')
                ->helperText('Optional — a second, outlined button shown next to the primary one.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::ImageText])),
            TextInput::make('content_json.secondary_cta_url')->label('Secondary button URL')->maxLength(255)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero, PageSectionType::Cta, PageSectionType::ImageText])),

            // WEB-103: the Hero's row of headline figures ("20+ Years
            // Experience", ...). Optional; nothing renders when empty.
            Repeater::make('content_json.stats')
                ->label('Stats')
                ->schema([
                    TextInput::make('value')->required()->maxLength(40)->placeholder('20+'),
                    TextInput::make('label')->required()->maxLength(80)->placeholder('Years of Experience'),
                ])
                ->columns(2)
                ->defaultItems(0)
                ->maxItems(4)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Hero])),

            // WEB-103: Cta's two looks — the original centered block, or the
            // redesigned homepage's full-width dark closing banner.
            Select::make('content_json.style')
                ->label('Style')
                ->options(fn (Get $get): array => self::styleOptions($get('section_type')))
                ->default('simple')
                ->live()
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Cta, PageSectionType::Hero, PageSectionType::ImageText, PageSectionType::Services])),
            MediaPicker::make('content_json.background_media_id', 'Background image')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Cta])),
            TextInput::make('content_json.autoplay_seconds')
                ->label('Autoplay interval (seconds)')
                ->numeric()
                ->minValue(0)
                ->maxValue(60)
                ->default(6)
                ->helperText('How long each testimonial shows before the next one fades in. 0 turns autoplay off. It pauses while a visitor hovers over the carousel or tabs into it with the keyboard.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Testimonials])),
            Placeholder::make('testimonials_notice')
                ->hiddenLabel()
                ->content('Shows every enabled testimonial from Testimonials in the admin sidebar, in their sort order.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Testimonials])),

            // WEB-103: an optional in-page anchor, so a menu item can link
            // straight to a homepage block (e.g. /#services).
            TextInput::make('content_json.anchor')->label('Anchor ID')
                ->helperText('Optional — lowercase letters, numbers and dashes. Link to it as /#anchor (e.g. /#services).')
                ->regex('/^[a-z0-9-]+$/')
                ->maxLength(60)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery, PageSectionType::Cta, PageSectionType::Testimonials, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::Tools, PageSectionType::ToolGuides])),
            TextInput::make('content_json.tertiary_label')->label('Additional link label')
                ->helperText('Optional — a plain link shown below the buttons (e.g. "Watch Introduction").')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Hero->value),
            TextInput::make('content_json.tertiary_url')->label('Additional link URL')->maxLength(255)
                ->helperText('Used if no video is uploaded/selected below. A YouTube/Vimeo link opens in the same on-page popup as an uploaded video; any other URL opens as a normal link. Ignored when a video is set.')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Hero->value),
            MediaPicker::make('content_json.tertiary_video_media_id', 'Introduction Video', MediaCategory::Video)
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Hero->value),

            RichEditorMediaAttachments::configure(RichEditor::make('content_json.body')->label('Content')->columnSpanFull())
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::RichText->value),

            // A distinct key from RichText's content_json.body above, even
            // though both are only ever visible one-at-a-time — Filament
            // renders every conditionally-visible field into the DOM
            // (toggling CSS visibility client-side), so sharing a key here
            // means two DOM nodes both claim schema-component key
            // "content_json.body". That's invisible to a plain form save,
            // but RichEditor's own file-attachment JS looks up its schema
            // component by that same key and throws "Multiple schema
            // components found" the moment two DOM nodes match — which is
            // why "Attach File" never worked at all (ADMIN-006 review fix).
            Textarea::make('content_json.text')->label('Text')->rows(4)->columnSpanFull()
                ->helperText('Leave a blank line between paragraphs.')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::ImageText->value),

            Repeater::make('content_json.items')
                ->label('FAQ items')
                ->schema([
                    TextInput::make('question')->required(),
                    Textarea::make('answer')->required()->rows(2),
                ])
                ->defaultItems(0)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Faq->value),

            Textarea::make('content_json.quote')->label('Quote')->rows(3)->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Quote->value),
            TextInput::make('content_json.attribution')->label('Attribution')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Quote->value),

            // WEB-102 — reuses the same structured gallery_items shape below
            // for non-photo "titled item grid" content (service cards,
            // process steps, testimonials) instead of a new section type:
            // this only changes which of the existing title/description
            // fields per item are filled in and how they're presented,
            // never the data shape itself. Defaults to 'grid' (today's
            // photo/portfolio behavior, unchanged) so every section saved
            // before this field existed keeps rendering exactly as before.
            Select::make('content_json.display')
                ->label('Display as')
                ->options([
                    'grid' => 'Card grid (photos or titled cards)',
                    'steps' => 'Numbered steps (e.g. a process)',
                    'quotes' => 'Quotes (e.g. testimonials — title is used as the attribution)',
                    // WEB-103 — the redesigned homepage's blocks, all the
                    // same gallery_items shape presented differently.
                    'logos' => 'Logo strip (icon/image + title)',
                    'services' => 'Icon cards (icon, title, description, link)',
                    'features' => 'Intro + features (heading/description/link on the left, icon items on the right)',
                    'projects' => 'Project cards (image, title as category label, description, link)',
                    'tech_groups' => 'Grouped logos (items grouped by their Group field)',
                    'articles' => 'Article cards (image, title, description as the date line, link)',
                ])
                ->default('grid')
                ->live()
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Gallery->value),
            Select::make('content_json.background')
                ->label('Background')
                ->options([
                    'white' => 'White',
                    'tint' => 'Light tint',
                ])
                ->default('white')
                ->helperText('Used by the full-width layouts (everything except Card grid and Quotes).')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::ImageText, PageSectionType::Tools, PageSectionType::ToolGuides])),
            TextInput::make('content_json.link_label')->label('Header link label')
                ->helperText('Optional — e.g. "View All Services". Shown beside the heading; for Intro + features it is the button under the intro.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::Tools, PageSectionType::ToolGuides])),
            TextInput::make('content_json.link_url')->label('Header link URL')->maxLength(255)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services, PageSectionType::Tools, PageSectionType::ToolGuides])),
            TextInput::make('content_json.item_link_label')->label('Item link label')
                ->helperText('Text for each item\'s link, e.g. "Learn More", "View Case Study", "Read More".')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery, PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services])),

            // Featured Portfolio / Latest Blog Posts: the cards come from
            // their admin modules, never from this section.
            TextInput::make('content_json.limit')
                ->label('Maximum items to show')
                ->numeric()
                ->minValue(1)
                ->maxValue(12)
                ->default(fn (Get $get): int => $get('section_type') === PageSectionType::BlogPosts->value ? 3 : 6)
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Portfolio, PageSectionType::BlogPosts, PageSectionType::Services])),
            Placeholder::make('portfolio_notice')
                ->hiddenLabel()
                ->content('Shows published portfolio items marked "Featured on homepage" in Portfolio (admin sidebar), in their sort order. The section is hidden while none are featured.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Portfolio])),
            Select::make('content_json.service_slugs')
                ->label('Show these services')
                ->helperText('Optional — pick specific services, in this order. Leave empty to show every service marked "Show on homepage".')
                ->options(fn (): array => Service::query()->ordered()->pluck('title', 'slug')->all())
                ->multiple()
                ->searchable()
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Services])),
            Placeholder::make('services_notice')
                ->hiddenLabel()
                ->content('Shows published services marked "Show on homepage" in Services (admin sidebar), in their sort order, each linking to its own page. The section is hidden while Services Pages is switched off in Features Activation.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Services])),
            Toggle::make('content_json.hide_on_home')
                ->label('Hide on the homepage')
                ->helperText('For blocks on the Home page that the Services page reuses ("Why Softphoria", "Our Process", "Technologies"): hidden here but still shown on /services. Has no effect on other pages.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Gallery])),
            Textarea::make('content_json.note')
                ->label('Note under the tools')
                ->rows(3)
                ->maxLength(600)
                ->helperText('Optional, e.g. how the tools handle visitors\' files. Keep it accurate: say which tools run in the browser and which use the server.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Tools])),
            Toggle::make('content_json.show_search')
                ->label('Show a search box')
                ->default(true)
                ->helperText('Filters the tools instantly, the same way as the search on /tools.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Tools])),
            Placeholder::make('tools_notice')
                ->hiddenLabel()
                ->content('Shows every live tool from Tools (admin sidebar), featured tools first, then in their sort order. Hidden while Tools Pages is switched off in Features Activation.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::Tools])),
            Placeholder::make('tool_guides_notice')
                ->hiddenLabel()
                ->content('Shows the published tool guides (Pages marked "Tool guide"), grouped by topic exactly as on /guides. Hidden while Tools Pages is switched off or no guide is published.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::ToolGuides])),
            Placeholder::make('blog_posts_notice')
                ->hiddenLabel()
                ->content('Shows the newest published posts from Blog → Posts. The section is hidden while Blog Posts is switched off in Features Activation or nothing is published yet.')
                ->visible(fn (Get $get): bool => self::typeIn($get, [PageSectionType::BlogPosts])),

            // WEB-101 item E: a structured repeater (same pattern as the FAQ
            // repeater above) replaces the old bare content_json.media_ids
            // ID list, so a gallery item can carry a title/description/link
            // — enough to double as the future References/portfolio card
            // layout. Existing sections saved under the old shape (a flat
            // content_json.media_ids array, no content_json.gallery_items
            // yet) are hydrated into this shape by EditPage::mutateFormDataBeforeFill()
            // the first time the section is opened for editing, so nothing
            // is lost; the public page (pages/show.blade.php) still renders
            // the old shape unchanged for any section never re-saved
            // through here.
            Repeater::make('content_json.gallery_items')
                ->label('Gallery items')
                ->schema([
                    MediaPicker::make('media_id', 'Image'),
                    TextInput::make('title')->maxLength(255),
                    Textarea::make('description')->rows(2),
                    TextInput::make('url')->label('Link URL')->maxLength(255)
                        ->helperText('Optional — makes the item clickable.'),
                    // WEB-102: a small decorative icon in place of/alongside
                    // an uploaded Image — for a 'steps' or plain 'grid' item
                    // with no photo (e.g. a service or process step), a
                    // generic icon reads better than a blank card. Closed
                    // set (x-site.icon), never arbitrary markup.
                    Select::make('icon')
                        ->label('Icon (used when there\'s no Image)')
                        ->options(GalleryItemIcons::groupedOptions())
                        ->searchable()
                        ->native(false),
                    TextInput::make('group')->maxLength(60)
                        ->helperText('Only used by the Grouped logos layout, e.g. "Backend".'),
                ])
                ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                ->defaultItems(0)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::Gallery->value),

            Select::make('content_json.module_key')
                ->label('Module')
                ->options(ModuleKey::options())
                ->helperText('Shows placeholder content until this module is implemented.')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::FeaturedContent->value),

            Placeholder::make('inert_notice')
                ->hiddenLabel()
                ->content('No configuration needed — this block has no functionality yet until the corresponding system exists.')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::NewsletterSignup->value),

            // WEB-101 item D: contact_form now renders the real, shared
            // contact form (resources/views/components/site/contact-form.blade.php)
            // — the "Admin label" field above doubles as its optional
            // on-page heading, so no further configuration is needed here.
            Placeholder::make('contact_form_notice')
                ->hiddenLabel()
                ->content('No configuration needed — renders the same Contact form as the dedicated Contact Us page. The "Admin label" field above is shown as an optional heading above the form.')
                ->visible(fn (Get $get): bool => $get('section_type') === PageSectionType::ContactForm->value),
        ];
    }

    /**
     * Look options per section type — see resources/views/components/site/sections.blade.php.
     *
     * @return array<string, string>
     */
    private static function styleOptions(?string $sectionType): array
    {
        return match ($sectionType) {
            PageSectionType::Hero->value => [
                'simple' => 'Simple (centered, light)',
                'band' => 'Page header band (full-width, dark — for inner pages like About)',
            ],
            PageSectionType::Services->value => [
                'grid' => 'Card grid',
                'spotlight' => 'Spotlight (dark band, large highlight cards)',
            ],
            PageSectionType::ImageText->value => [
                'simple' => 'Simple',
                'split' => 'Split — image left, text right (full-width band)',
                'split-reverse' => 'Split — text left, image right (full-width band)',
                'profile' => 'Profile card (e.g. founder or team member)',
            ],
            default => [
                'simple' => 'Simple (centered, light)',
                'banner' => 'Banner (full-width, dark)',
            ],
        };
    }

    /**
     * The page's public path (see Page::publicPath()) from the form state,
     * for the automatic canonical URL.
     */
    private static function publicPath(Get $get, ?string $slug = null): string
    {
        return ($get('is_tool_guide') ? 'tools/' : '').($slug ?? (string) ($get('slug') ?? ''));
    }

    /**
     * @param  array<int, PageSectionType>  $types
     */
    private static function typeIn(Get $get, array $types): bool
    {
        return in_array($get('section_type'), array_map(fn (PageSectionType $type): string => $type->value, $types), true);
    }

    private static function renderRevisions(?Page $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('<p style="color:#6b7280;margin:0">Save the page to see revision history.</p>');
        }

        $revisions = $record->revisions()->latest('version')->limit(10)->get();

        if ($revisions->isEmpty()) {
            return new HtmlString('<p style="color:#6b7280;margin:0">No revisions yet.</p>');
        }

        $html = '<div style="display:flex;flex-direction:column;gap:0.5rem">';

        foreach ($revisions as $revision) {
            /** @var PageRevision $revision */
            $html .= sprintf(
                '<div style="display:flex;justify-content:space-between;align-items:center"><span>v%d — %s</span></div>',
                $revision->version,
                e($revision->created_at?->toDayDateTimeString() ?? ''),
            );
        }

        $html .= '</div>';

        return new HtmlString($html);
    }
}
