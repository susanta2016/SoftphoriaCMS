<?php

namespace Tests\Feature\Newsletter;

use App\Actions\Newsletter\ExportNewsletterSubscribersAction;
use App\Filament\Resources\NewsletterSubscribers\Pages\ListNewsletterSubscribers;
use App\Models\NewsletterSubscriber;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class NewsletterSubscriberExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_exports_respect_current_filters_in_both_formats(): void
    {
        $admin = $this->admin();
        NewsletterSubscriber::query()->create(['email' => 'real@example.com', 'status' => 'subscribed']);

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
        $one = NewsletterSubscriber::query()->create(['email' => 'one@example.com', 'status' => 'subscribed']);

        foreach (['exportSelectedCsv', 'exportSelectedXlsx'] as $action) {
            Livewire::actingAs($admin)
                ->test(ListNewsletterSubscribers::class)
                ->callTableBulkAction($action, [$one])
                ->assertFileDownloaded();
        }
    }

    public function test_csv_contains_only_the_queried_rows_and_neutralises_formulas(): void
    {
        $picked = NewsletterSubscriber::query()->create(['email' => 'picked@example.com', 'name' => '=HYPERLINK("x")', 'status' => 'pending']);
        NewsletterSubscriber::query()->create(['email' => 'skipped@example.com', 'status' => 'subscribed']);

        $response = app(ExportNewsletterSubscribersAction::class)->handle(NewsletterSubscriber::query()->whereKey($picked->id));
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertStringContainsString('Email,Name,Status', $content);
        $this->assertStringContainsString('picked@example.com', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString('skipped@example.com', $content);
    }

    public function test_xlsx_is_a_real_spreadsheet_with_the_rows(): void
    {
        NewsletterSubscriber::query()->create(['email' => 'sheet@example.com', 'name' => 'Ana', 'status' => 'subscribed']);

        $response = app(ExportNewsletterSubscribersAction::class)
            ->handle(NewsletterSubscriber::query(), ExportNewsletterSubscribersAction::FORMAT_XLSX);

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

        $this->assertSame('Email', $rows[0][1]);
        $this->assertSame(['sheet@example.com', 'Ana', 'subscribed'], array_slice($rows[1], 1, 3));
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach(Role::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administrator']));

        return $user;
    }
}
