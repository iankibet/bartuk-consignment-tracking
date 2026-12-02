<?php

namespace App\Streams\Ops;

use App\Mail\DailyStatusReport;
use App\Models\Bl;
use App\Models\DailyReport;
use App\Services\DailyReports;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;

/**
 * Daily status reports on a BL: past reports (clients see their own),
 * a live preview, and "send now" for staff.
 */
#[Permission('daily_reports')]
class DailyReportsStream extends Stream
{
    #[Permission('daily_reports.view')]
    public function list(?int $blId = null): Response
    {
        $bl = $this->bl($blId ?? request()->integer('bl_id'));
        $query = DailyReport::query()->where('daily_reports.bl_id', $bl->id)
            ->leftJoin('users', 'users.id', '=', 'daily_reports.sent_by')
            ->select(['daily_reports.id', 'daily_reports.report_date', 'daily_reports.status', 'daily_reports.sent_to', 'daily_reports.sent_at', 'daily_reports.error', 'daily_reports.created_at', 'users.name as sent_by_name']);
        if (auth()->user()->isClient()) {
            $query->where('daily_reports.status', 'sent');
        }

        return $query->tableResponse(['daily_reports.report_date']);
    }

    /** @return array{status: string, html: string, report: DailyReport} */
    #[Permission('daily_reports.view')]
    public function show(?int $id = null): array
    {
        $report = DailyReport::query()->findOrFail($id ?? request()->integer('id'));
        $this->bl($report->bl_id);
        abort_if(auth()->user()->isClient() && $report->status !== 'sent', 404);

        return ['status' => 'success', 'html' => (new DailyStatusReport($report->snapshot))->render(), 'report' => $report->makeHidden('snapshot')];
    }

    /** @return array{status: string, html: string, recipients: array<int, string>} */
    #[Permission('daily_reports.send')]
    public function preview(?int $blId = null): array
    {
        $bl = $this->bl($blId);

        return [
            'status' => 'success',
            'html' => (new DailyStatusReport(DailyReports::snapshot($bl)))->render(),
            'recipients' => DailyReports::recipients($bl),
        ];
    }

    /** @return array{status: string, message: string} */
    #[Permission('daily_reports.send')]
    public function sendNow(?int $blId = null): array
    {
        $bl = $this->bl($blId);
        $report = DailyReports::send($bl, auth()->user());
        ShRepository::storeLog('daily_report_sent', "Sent the status report for BL {$bl->bl_number} ({$report->status})", $bl);

        return match ($report->status) {
            'sent' => ['status' => 'success', 'message' => 'Report sent to '.implode(', ', $report->sent_to)],
            'skipped' => abort(422, 'This client has no report email addresses. Add them on the Clients screen.'),
            default => abort(500, 'The report could not be sent: '.$report->error),
        };
    }

    private function bl(?int $id): Bl
    {
        return Bl::query()->visibleTo(auth()->user())->findOrFail($id ?? request()->integer('bl_id'));
    }
}
