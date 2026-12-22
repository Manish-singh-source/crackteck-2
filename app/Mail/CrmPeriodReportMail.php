<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CrmPeriodReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $report,
        public string $pdfPath,
        public ?string $url = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->report['title']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.crm-period-report');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromPath($this->pdfPath)
                ->as('crm-'.$this->report['period'].'-report-'.$this->report['date'].'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
