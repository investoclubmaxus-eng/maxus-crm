<?php

namespace App\Mail\CompanyRealEstate;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ManagementEvaluationSummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $evaluationReport
     */
    public function __construct(
        public array $evaluationReport,
        public string $decision,
        public string $companyName,
        public ?string $companyLogoUrl = null
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Management Round 3 {$this->decision}: {$this->evaluationReport['candidate']['name']} — {$this->companyName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.hiring.management-evaluation-summary',
        );
    }
}
