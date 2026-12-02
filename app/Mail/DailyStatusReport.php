<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * The daily consignment status email for one BL. A report document rather
 * than a short message, so it has its own view instead of a Notifier text;
 * the same view renders previews and past reports in the app.
 */
class DailyStatusReport extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  array<string, mixed>  $report  DailyReports::snapshot() */
    public function __construct(public array $report) {}

    public function envelope(): Envelope
    {
        $date = Carbon::parse($this->report['report_date'])->format('j M Y');

        return new Envelope(subject: "Status update: BL {$this->report['bl']['number']} ({$this->report['bl']['client']}) · {$date}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.daily-report', with: ['r' => $this->report]);
    }
}
