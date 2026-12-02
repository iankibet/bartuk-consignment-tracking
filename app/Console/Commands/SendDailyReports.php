<?php

namespace App\Console\Commands;

use App\Models\Bl;
use App\Models\Setting;
use App\Services\DailyReports;
use Illuminate\Console\Command;

/**
 * Send today's status report for every open BL that has it switched on
 * (scheduled daily; see routes/console.php). A BL already sent today is skipped.
 */
class SendDailyReports extends Command
{
    protected $signature = 'cts:daily-reports {--bl= : Only this BL number} {--force : Send even if switched off in settings}';

    protected $description = 'Email the daily status report for each open BL that has it switched on';

    public function handle(): int
    {
        if (! $this->option('force') && ! Setting::get('daily_report.enabled', true)) {
            $this->info('Daily reports are switched off (Settings › Core › Daily report).');

            return self::SUCCESS;
        }

        $query = DailyReports::openBls()->with('client');
        if ($number = $this->option('bl')) {
            $query->where('bl_number', $number);
        }

        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'already sent' => 0];
        $query->chunkById(50, function ($bls) use (&$counts): void {
            /** @var Bl $bl */
            foreach ($bls as $bl) {
                $report = DailyReports::send($bl, scheduled: true);
                $counts[$report?->status ?? 'already sent']++;
                if ($report && $report->status !== 'sent') {
                    $this->warn("BL {$bl->bl_number}: {$report->status}. {$report->error}");
                }
            }
        });

        $this->info(collect($counts)->map(fn ($n, $k) => "{$n} {$k}")->implode(', '));

        return self::SUCCESS;
    }
}
