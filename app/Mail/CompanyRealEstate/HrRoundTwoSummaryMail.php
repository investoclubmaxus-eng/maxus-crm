<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class HrRoundTwoSummaryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public array $roundHistorySummary,
        public string $companyName,
        public array $technicalAnswers = [],
        public ?string $technicalEvaluatorName = null,
        public array $hrAnswers = [],
        public ?string $hrEvaluatorName = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[HR Alert] Technical Round Evaluated: {$this->application->full_name} ({$this->application->application_code})"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.hiring.hr-round-summary'
        );
    }
}
