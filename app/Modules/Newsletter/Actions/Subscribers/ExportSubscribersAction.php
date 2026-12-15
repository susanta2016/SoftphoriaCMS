<?php

namespace App\Modules\Newsletter\Actions\Subscribers;

use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Enums\SubscriberStatus;
use App\Modules\Newsletter\Support\NewsletterFeature;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads newsletter subscribers as CSV or Excel (.xlsx) — used by the
 * Subscribers table's "Export selected" bulk actions and its "Export"
 * header actions (which export whatever the current search and filters
 * match). Synchronous, rows read with lazyById() so memory stays flat.
 * The CSV columns start with the ones ImportSubscribersAction reads
 * (email, first_name, last_name), so an export can be re-imported.
 *
 * The Groups column is only included while Newsletter Marketing is on
 * (groups belong to it, same as the table's Groups column). XLSX is
 * written by OpenSpout (installed with Filament) to a temp file deleted
 * after it is sent. SES diagnostics are deliberately not exported.
 */
class ExportSubscribersAction
{
    public const FORMAT_CSV = 'csv';

    public const FORMAT_XLSX = 'xlsx';

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    public function handle(Builder $query, string $format = self::FORMAT_CSV): StreamedResponse|BinaryFileResponse
    {
        $withGroups = NewsletterFeature::enabled();
        $query = (clone $query)->reorder();

        if ($withGroups) {
            $query->with('groups:id,name');
        }

        $filename = 'newsletter-subscribers-'.now()->format('Y-m-d-His').'.'.$format;

        return match ($format) {
            self::FORMAT_CSV => $this->csv($query, $filename, $withGroups),
            self::FORMAT_XLSX => $this->xlsx($query, $filename, $withGroups),
            default => throw new InvalidArgumentException("Unsupported export format [{$format}]."),
        };
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    private function csv(Builder $query, string $filename, bool $withGroups): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $withGroups): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens accented names correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $this->headers($withGroups));

            foreach ($query->lazyById(500) as $subscriber) {
                fputcsv($out, $this->row($subscriber, $withGroups));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    private function xlsx(Builder $query, string $filename, bool $withGroups): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'nl-export-').'.xlsx';

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($this->headers($withGroups)));

        foreach ($query->lazyById(500) as $subscriber) {
            $writer->addRow(Row::fromValues($this->row($subscriber, $withGroups)));
        }

        $writer->close();

        return response()
            ->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /**
     * @return list<string>
     */
    private function headers(bool $withGroups): array
    {
        return array_values(array_filter([
            'email', 'first_name', 'last_name', 'name', 'status',
            $withGroups ? 'groups' : null,
            'source', 'consented_at_utc', 'confirmed_at_utc', 'unsubscribed_at_utc', 'added_at_utc', 'id',
        ]));
    }

    /**
     * @return list<string>
     */
    private function row(NewsletterSubscriber $subscriber, bool $withGroups): array
    {
        $values = [
            $subscriber->email,
            $subscriber->first_name,
            $subscriber->last_name,
            $subscriber->name,
            SubscriberStatus::labelFor($subscriber->status),
        ];

        if ($withGroups) {
            $values[] = $subscriber->groups->pluck('name')->sort()->implode(', ');
        }

        array_push(
            $values,
            $subscriber->source,
            $subscriber->consented_at?->utc()->toDateTimeString(),
            $subscriber->confirmed_at?->utc()->toDateTimeString(),
            $subscriber->unsubscribed_at?->utc()->toDateTimeString(),
            $subscriber->created_at?->utc()->toDateTimeString(),
            $subscriber->id,
        );

        return array_map($this->safeCell(...), $values);
    }

    /**
     * Neutralises spreadsheet formula injection: names are visitor-typed,
     * so values a spreadsheet would evaluate (=, +, -, @, tab, CR) are
     * prefixed with an apostrophe — in both formats.
     */
    private function safeCell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            ? "'".$value
            : $value;
    }
}
