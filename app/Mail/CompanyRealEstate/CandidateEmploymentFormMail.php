<?php

namespace App\Mail\CompanyRealEstate;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CandidateEmploymentFormMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $eventType,
        public string $candidateName,
        public string $companyName,
        public ?string $formUrl = null,
        public ?string $formExpiresAt = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->eventType === 'candidate_employment_form_invitation'
                ? "Complete your employment details - {$this->companyName}"
                : "Employment form received - {$this->companyName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.hiring.candidate-employment-form',
            with: [
                'subject' => $this->envelope()->subject,
            ],
        );
    }
}
