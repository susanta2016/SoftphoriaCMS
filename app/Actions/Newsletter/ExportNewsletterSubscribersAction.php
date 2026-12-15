<?php

namespace App\Actions\Newsletter;

use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads newsletter subscribers as CSV or Excel (.xlsx) — used by the
 * Newsletter Subscribers table's "Export selected" bulk actions and its
 * "Export" header actions (which export whatever the current search and
 * filters match). Same pattern as ExportAuditLogsAction: synchronous (no
 * queue — the shared host has no worker), rows read with lazyById() so
 * memory stays flat.
 *
 * XLSX is written by OpenSpout (already installed as a Filament
 * dependency) to a temp file that is deleted after it is sent.
 */
class ExportNewsletterSubscribersAction
{
    public const FORMAT_CSV = 'csv';

    public const FORMAT_XLSX = 'xlsx';

    private const HEADERS = ['ID', 'Email', 'Name', 'Status', 'Signed up at (UTC)', 'Confirmed at (UTC)', 'Unsubscribed at (UTC)', 'Created at (UTC)'];

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    public function handle(Builder $query, string $format = self::FORMAT_CSV): StreamedResponse|BinaryFileResponse
    {
        $query = (clone $query)->reorder();
        $filename = 'newsletter-subscribers-'.now()->format('Y-m-d-His').'.'.$format;

        return match ($format) {
            self::FORMAT_CSV => $this->csv($query, $filename),
            self::FORMAT_XLSX => $this->xlsx($query, $filename),
            default => throw new InvalidArgumentException("Unsupported export format [{$format}]."),
        };
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    private function csv(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens accented names correctly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::HEADERS);

            foreach ($query->lazyById(500) as $subscriber) {
                fputcsv($out, $this->row($subscriber));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    private function xlsx(Builder $query, string $filename): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'nl-export-').'.xlsx';

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::HEADERS));

        foreach ($query->lazyById(500) as $subscriber) {
            $writer->addRow(Row::fromValues($this->row($subscriber)));
        }

        $writer->close();

        return response()
            ->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->deleteFileAfterSend();
    }

    /**
     * @return list<string>
     */
    private function row(NewsletterSubscriber $subscriber): array
    {
        return array_map($this->safeCell(...), [
            $subscriber->id,
            $subscriber->email,
            $subscriber->name,
            $subscriber->status,
            $subscriber->consented_at?->utc()->toDateTimeString(),
            $subscriber->confirmed_at?->utc()->toDateTimeString(),
            $subscriber->unsubscribed_at?->utc()->toDateTimeString(),
            $subscriber->created_at?->utc()->toDateTimeString(),
        ]);
    }

    /**
     * Neutralises spreadsheet formula injection: the name is visitor-typed,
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
