<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\HiringApproval;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminHiringApprovalRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public HiringApproval $approval,
        public array $evaluationReport,
        public string $approveUrl,
        public string $rejectUrl,
        public string $companyName,
        public ?string $companyLogoUrl = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "LOI Permission Review Required: {$this->application->full_name}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} Hiring Team",
                'subject' => $this->envelope()->subject,
                'bodyHtml' => view('emails.hiring.admin-approval-request', [
                    'application' => $this->application,
                    'approval' => $this->approval,
                    'evaluationReport' => $this->evaluationReport,
                    'approveUrl' => $this->approveUrl,
                    'rejectUrl' => $this->rejectUrl,
                    'companyName' => $this->companyName,
                ])->render(),
            ]
        );
    }
}
