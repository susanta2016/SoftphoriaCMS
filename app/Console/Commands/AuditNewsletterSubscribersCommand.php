<?php

namespace App\Console\Commands;

use App\Actions\Newsletter\Webhook\SesFeedbackLedger;
use App\Models\NewsletterSubscriber;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only audit of newsletter_subscribers (and the suppression list) for
 * deliverability / consent review, e.g. an AWS SES support case. Runs only
 * SELECTs — it never changes, verifies, deletes or emails anyone, and never
 * prints an email address: counts and time buckets only.
 *
 * "Suspicious patterns" are timing-based (signup bursts, never-confirmed
 * rates) — never a verdict from an address's domain alone.
 *
 *   php artisan newsletter:audit-subscribers
 *   php artisan newsletter:audit-subscribers --json
 */
class AuditNewsletterSubscribersCommand extends Command
{
    protected $signature = 'newsletter:audit-subscribers
        {--json : Print the report as JSON}
        {--burst=5 : Signups within one minute at or above which that minute is flagged as a burst}
        {--lookup= : Report the record for ONE address (e.g. an address named in a provider abuse report) without printing it}';

    protected $description = 'Read-only consent/deliverability audit of newsletter subscribers (no data is changed, no addresses printed)';

    public function handle(): int
    {
        if (filled($this->option('lookup'))) {
            return $this->lookup((string) $this->option('lookup'));
        }

        $subscribers = fn () => DB::table('newsletter_subscribers');

        $byStatus = $subscribers()->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')
            ->map(fn ($n): int => (int) $n)->sortKeys()->all();

        $report = [
            'generated_at' => now()->toIso8601String(),
            'total_subscribers' => $subscribers()->count(),
            'by_status' => $byStatus,
            'active_subscribed' => $byStatus['subscribed'] ?? 0,
            'pending_confirmation' => $byStatus['pending'] ?? 0,
            'unsubscribed' => $byStatus['unsubscribed'] ?? 0,
            'bounced' => $byStatus['bounced'] ?? 0,
            'complained' => $byStatus['complained'] ?? 0,
            'by_source' => $subscribers()->select(DB::raw("COALESCE(source, '(none)') as src"), DB::raw('COUNT(*) as total'))
                ->groupBy('src')->pluck('total', 'src')->map(fn ($n): int => (int) $n)->all(),
            'consent' => [
                'missing_consented_at_total' => $subscribers()->whereNull('consented_at')->count(),
                'missing_consented_at_by_status' => $subscribers()->whereNull('consented_at')
                    ->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')
                    ->map(fn ($n): int => (int) $n)->all(),
                'active_missing_confirmed_at' => $subscribers()->where('status', 'subscribed')->whereNull('confirmed_at')->count(),
                'active_with_confirmed_at' => $subscribers()->where('status', 'subscribed')->whereNotNull('confirmed_at')->count(),
            ],
            'pending' => [
                'with_live_token' => $subscribers()->where('status', 'pending')->whereNotNull('confirmation_token_hash')
                    ->where(fn ($q) => $q->whereNull('confirmation_expires_at')->orWhere('confirmation_expires_at', '>', now()))->count(),
                'with_expired_token' => $subscribers()->where('status', 'pending')->whereNotNull('confirmation_token_hash')
                    ->where('confirmation_expires_at', '<=', now())->count(),
                'without_token' => $subscribers()->where('status', 'pending')->whereNull('confirmation_token_hash')->count(),
                'older_than_7_days' => $subscribers()->where('status', 'pending')->where('created_at', '<', now()->subDays(7))->count(),
            ],
            'suppression_list' => $this->suppressionSummary(),
            'signup_patterns' => $this->signupPatterns(max(2, (int) $this->option('burst'))),
            'ses_feedback_ledger' => $this->ledgerSummary(),
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->render($report);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function suppressionSummary(): array
    {
        if (! Schema::hasTable('newsletter_suppressions')) {
            return ['available' => false];
        }

        return [
            'available' => true,
            'total' => DB::table('newsletter_suppressions')->count(),
            'by_reason' => DB::table('newsletter_suppressions')->select('reason', DB::raw('COUNT(*) as total'))
                ->groupBy('reason')->pluck('total', 'reason')->map(fn ($n): int => (int) $n)->all(),
            'without_subscriber_row' => DB::table('newsletter_suppressions')->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('newsletter_subscribers')->whereColumn('newsletter_subscribers.email', 'newsletter_suppressions.email'))->count(),
            // Should be 0: scopeSendable() excludes these anyway.
            'subscribed_rows_on_suppression_list' => DB::table('newsletter_subscribers')->where('status', 'subscribed')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('newsletter_suppressions')
                    ->whereColumn('newsletter_suppressions.email', 'newsletter_subscribers.email'))->count(),
        ];
    }

    /**
     * Timing patterns only. Bursts = minutes with >= $burst new rows.
     *
     * @return array<string, mixed>
     */
    private function signupPatterns(int $burst): array
    {
        $perMinute = [];
        $perDay = [];
        $confirmedPerDay = [];

        DB::table('newsletter_subscribers')->select(['id', 'created_at', 'status'])->orderBy('id')
            ->chunk(1000, function ($rows) use (&$perMinute, &$perDay, &$confirmedPerDay): void {
                foreach ($rows as $row) {
                    if ($row->created_at === null) {
                        continue;
                    }

                    $at = Carbon::parse($row->created_at);
                    $minute = $at->format('Y-m-d H:i');
                    $day = $at->format('Y-m-d');
                    $perMinute[$minute] = ($perMinute[$minute] ?? 0) + 1;
                    $perDay[$day] = ($perDay[$day] ?? 0) + 1;

                    if ($row->status === 'subscribed') {
                        $confirmedPerDay[$day] = ($confirmedPerDay[$day] ?? 0) + 1;
                    }
                }
            });

        $burstMinutes = array_filter($perMinute, fn (int $n): bool => $n >= $burst);
        arsort($burstMinutes);
        arsort($perDay);

        $busiestDays = [];

        foreach (array_slice($perDay, 0, 10, true) as $day => $count) {
            $busiestDays[$day] = [
                'signups' => $count,
                'now_active' => $confirmedPerDay[$day] ?? 0,
                'active_rate' => $count > 0 ? round(($confirmedPerDay[$day] ?? 0) / $count, 3) : 0,
            ];
        }

        return [
            'busiest_minute_signups' => $perMinute === [] ? 0 : max($perMinute),
            'burst_threshold_per_minute' => $burst,
            'burst_minutes' => count($burstMinutes),
            'rows_in_burst_minutes' => array_sum($burstMinutes),
            'top_burst_minutes' => array_slice($burstMinutes, 0, 10, true),
            'busiest_days' => $busiestDays,
            'note' => 'Timing-based indicators only; no address is classified as a bot from its domain.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerSummary(): array
    {
        if (! Schema::hasTable('ses_feedback_events')) {
            return ['available' => false];
        }

        return [
            'available' => true,
            'events_by_type' => DB::table('ses_feedback_events')->select('event_type', DB::raw('COUNT(*) as total'))
                ->groupBy('event_type')->pluck('total', 'event_type')->map(fn ($n): int => (int) $n)->all(),
            'last_30_days' => DB::table('ses_feedback_events')->where('occurred_at', '>=', now()->subDays(30))->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function render(array $report): void
    {
        $this->info('Newsletter subscriber audit (read-only) — '.$report['generated_at']);
        $this->newLine();

        $this->table(['Metric', 'Count'], [
            ['Total subscribers', $report['total_subscribers']],
            ['Active (subscribed)', $report['active_subscribed']],
            ['Pending confirmation', $report['pending_confirmation']],
            ['Unsubscribed', $report['unsubscribed']],
            ['Bounced', $report['bounced']],
            ['Complained', $report['complained']],
            ['Missing consented_at (all statuses)', $report['consent']['missing_consented_at_total']],
            ['Active missing confirmed_at', $report['consent']['active_missing_confirmed_at']],
            ['Pending — live token', $report['pending']['with_live_token']],
            ['Pending — expired token', $report['pending']['with_expired_token']],
            ['Pending — no token', $report['pending']['without_token']],
            ['Pending — older than 7 days', $report['pending']['older_than_7_days']],
        ]);

        $this->line('By status: '.json_encode($report['by_status']));
        $this->line('By source: '.json_encode($report['by_source']));
        $this->line('Missing consented_at by status: '.json_encode($report['consent']['missing_consented_at_by_status']));
        $this->line('Suppression list: '.json_encode($report['suppression_list']));
        $this->line('Signup patterns: '.json_encode($report['signup_patterns'], JSON_PRETTY_PRINT));
        $this->line('SES feedback ledger: '.json_encode($report['ses_feedback_ledger']));
        $this->newLine();
        $this->comment('No data was changed. No email addresses were printed.');
    }

    /**
     * Read-only facts about one address: its subscriber row (timestamps,
     * status, source — never the token), whether it is on the suppression
     * list, and SES feedback ledger events for it. The address itself is
     * never echoed back, only a short hash prefix to correlate with logs.
     */
    private function lookup(string $email): int
    {
        $email = NewsletterSubscriber::normalizeEmail($email);
        $row = DB::table('newsletter_subscribers')->where('email', $email)->first();

        $report = [
            'generated_at' => now()->toIso8601String(),
            'address_hash_prefix' => substr(SesFeedbackLedger::hashEmail($email), 0, 16),
            'subscriber_row' => $row === null ? null : [
                'id' => $row->id,
                'status' => $row->status,
                'source' => $row->source,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'consented_at' => $row->consented_at,
                'confirmed_at' => $row->confirmed_at,
                'unsubscribed_at' => $row->unsubscribed_at,
                'has_live_confirmation_token' => $row->confirmation_token_hash !== null
                    && ($row->confirmation_expires_at === null || Carbon::parse($row->confirmation_expires_at)->isFuture()),
                'confirmation_expires_at' => $row->confirmation_expires_at,
                'ses_event_type' => $row->ses_event_type ?? null,
                'ses_event_at' => $row->ses_event_at ?? null,
            ],
            'suppression' => Schema::hasTable('newsletter_suppressions')
                ? DB::table('newsletter_suppressions')->where('email', $email)->first(['reason', 'created_at'])
                : 'table not present',
            'ses_feedback_events' => Schema::hasTable('ses_feedback_events')
                ? DB::table('ses_feedback_events')->where('recipient_hash', SesFeedbackLedger::hashEmail($email))
                    ->orderBy('occurred_at')->get(['event_type', 'bounce_type', 'sub_type', 'occurred_at'])->all()
                : 'table not present',
            'note' => 'updated_at changes on every resend (token rotation), so updated_at > created_at on a pending row means the form was submitted for this address more than once.',
        ];

        $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->comment('No data was changed. The address was not printed.');

        return self::SUCCESS;
    }
}
