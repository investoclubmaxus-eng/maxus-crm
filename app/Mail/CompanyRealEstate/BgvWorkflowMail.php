<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BgvWorkflowMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $subjectLine;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $eventType,
        public JobApplication $application,
        public string $companyName,
        public array $workflowContext = [],
        public ?string $uploadUrl = null,
        public ?string $companyLogoUrl = null
    ) {
        $candidateName = $application->full_name;
        $this->subjectLine = match ($eventType) {
            'candidate_submission_confirmation' => "Documents received — {$companyName}",
            'bgv_submission_notification' => "BGV documents submitted — {$candidateName}",
            'additional_document_request' => "Additional documents requested — {$companyName}",
            'bgv_approved_notification' => "BGV approved — {$candidateName}",
            'bgv_rejected_notification' => "BGV rejected — {$candidateName}",
            'bgv_rejected_outcome' => "Background verification update — {$companyName}",
            'bgv_on_hold_notification' => "BGV case on hold — {$candidateName}",
            'bgv_senior_hr_permission' => "BGV review & status permission requested — {$candidateName}",
            default => throw new \InvalidArgumentException("Unsupported BGV email event [{$eventType}]."),
        };
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} HR Team",
                'subject' => $this->subjectLine,
                'bodyHtml' => view('emails.hiring.bgv-notification', [
                    'eventType' => $this->eventType,
                    'application' => $this->application,
                    'companyName' => $this->companyName,
                    'metadata' => $this->workflowContext,
                    'uploadUrl' => $this->uploadUrl,
                    'companyLogoUrl' => $this->companyLogoUrl,
                    'subjectLine' => $this->subjectLine,
                ])->render(),
            ]
        );
    }
}
