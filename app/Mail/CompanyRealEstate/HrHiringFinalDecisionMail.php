<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\HiringApproval;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class HrHiringFinalDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public HiringApproval $approval,
        public string $decision, // 'approved' or 'rejected'
        public ?string $adminRemarks,
        public string $companyName,
        public ?string $companyLogoUrl = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $statusWord = $this->decision === 'approved' ? 'PERMISSION APPROVED' : 'PERMISSION REJECTED';

        return new Envelope(
            subject: "[Admin Decision] LOI {$statusWord}: {$this->application->full_name}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} HR Team",
                'subject' => $this->envelope()->subject,
                'bodyHtml' => view('emails.hiring.hr-final-decision', [
                    'application' => $this->application,
                    'approval' => $this->approval,
                    'decision' => $this->decision,
                    'adminRemarks' => $this->adminRemarks,
                    'companyName' => $this->companyName,
                ])->render(),
            ]
        );
    }
}
