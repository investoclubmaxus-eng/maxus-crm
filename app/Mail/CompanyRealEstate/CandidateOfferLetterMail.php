<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\HiringApproval;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class CandidateOfferLetterMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public HiringApproval $approval,
        public string $companyName,
        public string $offerLetterReference,
        public ?string $hrContactEmail = null,
        public ?string $companyLogoUrl = null,
        public string $offerType = 'experienced',
        public ?string $pdfPath = null,
        public ?string $acceptUrl = null,
        public ?string $declineUrl = null,
        public ?string $responseExpiresAt = null,
        public ?float $stipendAmount = null,
        public ?string $stipendPeriod = null,
        public ?string $internshipDuration = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $designation = $this->application->designation?->name ?? 'Your New Role';
        $offerLabel = $this->offerType === 'intern' ? 'Internship Offer' : 'Employment Offer';

        return new Envelope(
            subject: "{$offerLabel} — {$designation} at {$this->companyName}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} Talent Acquisition",
                'subject' => $this->envelope()->subject,
                'bodyHtml' => view('emails.hiring.candidate-offer-letter', [
                    'application' => $this->application,
                    'approval' => $this->approval,
                    'companyName' => $this->companyName,
                    'offerLetterReference' => $this->offerLetterReference,
                    'hrContactEmail' => $this->hrContactEmail,
                    'offerType' => $this->offerType,
                    'acceptUrl' => $this->acceptUrl,
                    'declineUrl' => $this->declineUrl,
                    'responseExpiresAt' => $this->responseExpiresAt,
                    'stipendAmount' => $this->stipendAmount,
                    'stipendPeriod' => $this->stipendPeriod,
                    'internshipDuration' => $this->internshipDuration,
                ])->render(),
            ]
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->pdfPath === null) {
            return [];
        }

        if (blank($this->pdfPath)) {
            throw new RuntimeException('The private offer letter PDF is not available for email attachment.');
        }

        return [
            Attachment::fromStorageDisk('local', $this->pdfPath)
                ->as($this->offerLetterReference.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
