<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\HiringApproval;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CandidateLoiAndDocumentRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public HiringApproval $approval,
        public string $companyName,
        public ?string $uploadUrl = null,
        public array $requiredDocuments = [],
        public ?string $departmentInstructions = null,
        public int $submissionDeadlineHours = HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS,
        public ?string $hrContactEmail = null,
        public ?string $companyLogoUrl = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Employment Offer — {$this->application->designation?->name} at {$this->companyName}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} Talent Acquisition",
                'subject' => $this->envelope()->subject,
                'bodyHtml' => view('emails.hiring.candidate-loi-document', [
                    'application' => $this->application,
                    'approval' => $this->approval,
                    'companyName' => $this->companyName,
                    'uploadUrl' => $this->uploadUrl,
                    'requiredDocuments' => $this->requiredDocuments,
                    'departmentInstructions' => $this->departmentInstructions,
                    'submissionDeadlineHours' => $this->submissionDeadlineHours,
                    'hrContactEmail' => $this->hrContactEmail,
                ])->render(),
            ]
        );
    }
}
