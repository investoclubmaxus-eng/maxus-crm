<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CandidateRejectionMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $roleTitle;

    public bool $isInterviewRejection;

    public string $subjectLine;

    public function __construct(
        public JobApplication $application,
        public string $roundName,
        public ?string $remarks,
        public string $companyName,
        public ?string $companyLogoUrl = null
    ) {
        $this->roleTitle = $application->designation?->name
            ?? $application->getAttribute('designation_name')
            ?? 'the role';
        $this->isInterviewRejection = in_array($roundName, ['Technical Round 2', 'Management Round 3'], true);
        $this->subjectLine = $this->isInterviewRejection
            ? "Update on your application for {$this->roleTitle} at {$companyName}"
            : 'Update Regarding Your Application';
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.hiring.candidate-rejection'
        );
    }
}
