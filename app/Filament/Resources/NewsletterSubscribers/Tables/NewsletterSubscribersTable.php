<?php

namespace App\Filament\Resources\NewsletterSubscribers\Tables;

use App\Actions\Newsletter\ExportNewsletterSubscribersAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NewsletterSubscribersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'subscribed' => 'success',
                        'pending' => 'warning',
                        'unsubscribed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('consented_at')
                    ->label('Signed up at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('—'),
                // Double opt-in (2026-12-15): set only when the visitor
                // pressed "Confirm Subscription" on the emailed link.
                TextColumn::make('confirmed_at')
                    ->label('Confirmed at')
                    ->dateTime()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'subscribed' => 'Subscribed',
                        'unsubscribed' => 'Unsubscribed',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('exportSelectedCsv')
                        ->label('Export selected (CSV)')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->fetchSelectedRecords(false)
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Builder $selectedRecordsQuery): StreamedResponse|BinaryFileResponse => app(ExportNewsletterSubscribersAction::class)
                            ->handle($selectedRecordsQuery, ExportNewsletterSubscribersAction::FORMAT_CSV)),
                    BulkAction::make('exportSelectedXlsx')
                        ->label('Export selected (Excel)')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->fetchSelectedRecords(false)
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Builder $selectedRecordsQuery): StreamedResponse|BinaryFileResponse => app(ExportNewsletterSubscribersAction::class)
                            ->handle($selectedRecordsQuery, ExportNewsletterSubscribersAction::FORMAT_XLSX)),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginationPageOptions([10, 25, 50, 'all'])
            ->defaultPaginationPageOption(25);
    }
}
