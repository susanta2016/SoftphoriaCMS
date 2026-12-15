<?php

namespace Tests\Feature\NewsletterMarketing;

use App\Models\NewsletterSubscriber;
use App\Modules\Newsletter\Actions\Subscribers\ExportSubscribersAction;
use App\Modules\Newsletter\Actions\Subscribers\ImportSubscribersAction;
use App\Modules\Newsletter\Filament\Resources\Subscribers\Pages\ListNewsletterSubscribers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class SubscriberExportTest extends TestCase
{
    use InteractsWithNewsletter;
    use RefreshDatabase;

    public function test_header_exports_respect_current_filters_in_both_formats(): void
    {
        $admin = $this->admin();
        $this->subscriber('real@example.com');

        foreach (['exportCsv', 'exportXlsx'] as $action) {
            Livewire::actingAs($admin)
                ->test(ListNewsletterSubscribers::class)
                ->filterTable('status', 'subscribed')
                ->callAction($action)
                ->assertFileDownloaded();
        }
    }

    public function test_bulk_export_selected_in_both_formats(): void
    {
        $admin = $this->admin();
        $one = $this->subscriber('one@example.com');

        foreach (['exportSelectedCsv', 'exportSelectedXlsx'] as $action) {
            Livewire::actingAs($admin)
                ->test(ListNewsletterSubscribers::class)
                ->callTableBulkAction($action, [$one])
                ->assertFileDownloaded();
        }
    }

    public function test_csv_has_only_the_queried_rows_and_neutralises_formulas(): void
    {
        $picked = $this->subscriber('picked@example.com', ['first_name' => '=HYPERLINK("x")']);
        $this->subscriber('skipped@example.com');

        $content = $this->csv(NewsletterSubscriber::query()->whereKey($picked->id));

        $this->assertStringStartsWith("\xEF\xBB\xBFemail,first_name,last_name,name,status,source", $content);
        $this->assertStringContainsString('picked@example.com', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString('skipped@example.com', $content);
    }

    public function test_groups_column_only_while_newsletter_marketing_is_on(): void
    {
        $group = $this->group('VIP');
        $this->subscriber('member@example.com', [], [$group]);

        config(['newsletter.enabled' => false]);
        $this->assertStringNotContainsString(',groups,', $this->csv(NewsletterSubscriber::query()));

        $this->enable();
        $content = $this->csv(NewsletterSubscriber::query());
        $this->assertStringContainsString(',groups,', $content);
        $this->assertStringContainsString('VIP', $content);
    }

    public function test_xlsx_is_a_real_spreadsheet_with_the_rows(): void
    {
        $this->subscriber('sheet@example.com', ['first_name' => 'Ana', 'last_name' => 'Lee']);

        $response = app(ExportSubscribersAction::class)
            ->handle(NewsletterSubscriber::query(), ExportSubscribersAction::FORMAT_XLSX);

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertStringEndsWith('.xlsx', $response->headers->get('content-disposition'));

        $reader = new XlsxReader;
        $reader->open($response->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['email', 'first_name', 'last_name'], array_slice($rows[0], 0, 3));
        $this->assertSame(['sheet@example.com', 'Ana', 'Lee'], array_slice($rows[1], 0, 3));
    }

    public function test_an_exported_csv_can_be_imported_again(): void
    {
        $this->subscriber('roundtrip@example.com', ['first_name' => 'Rae', 'last_name' => 'Trip']);
        $content = $this->csv(NewsletterSubscriber::query());

        NewsletterSubscriber::query()->delete();
        $path = tempnam(sys_get_temp_dir(), 'nl-roundtrip-');
        file_put_contents($path, $content);

        $result = app(ImportSubscribersAction::class)->handle($this->admin(), $path, [], true, 'import');
        @unlink($path);

        $this->assertSame(1, $result['created']);
        $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'roundtrip@example.com', 'first_name' => 'Rae', 'last_name' => 'Trip']);
    }

    private function csv($query): string
    {
        $response = app(ExportSubscribersAction::class)->handle($query);
        $this->assertInstanceOf(StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
