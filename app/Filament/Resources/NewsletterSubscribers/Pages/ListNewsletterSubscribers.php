<?php

namespace App\Filament\Resources\NewsletterSubscribers\Pages;

use App\Actions\Newsletter\ExportNewsletterSubscribersAction;
use App\Filament\Resources\NewsletterSubscribers\NewsletterSubscriberResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Export" downloads every subscriber matching the table's current search
 * and filters (e.g. Status = Subscribed) as CSV or Excel.
 */
class ListNewsletterSubscribers extends ListRecords
{
    protected static string $resource = NewsletterSubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('exportCsv')
                    ->label('Export as CSV')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->action(fn (): StreamedResponse|BinaryFileResponse => app(ExportNewsletterSubscribersAction::class)
                        ->handle($this->getFilteredSortedTableQuery(), ExportNewsletterSubscribersAction::FORMAT_CSV)),
                Action::make('exportXlsx')
                    ->label('Export as Excel')
                    ->icon(Heroicon::OutlinedTableCells)
                    ->action(fn (): StreamedResponse|BinaryFileResponse => app(ExportNewsletterSubscribersAction::class)
                        ->handle($this->getFilteredSortedTableQuery(), ExportNewsletterSubscribersAction::FORMAT_XLSX)),
            ])
                ->label('Export')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
            CreateAction::make()
                ->label('Add Subscriber')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }
}
