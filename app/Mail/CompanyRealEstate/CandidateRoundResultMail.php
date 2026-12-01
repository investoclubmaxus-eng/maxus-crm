<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\InterviewEvaluation;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CandidateRoundResultMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public InterviewSchedule $schedule,
        public InterviewEvaluation $evaluation,
        public string $companyName
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $roundName = ucfirst($this->schedule->round_type);
        $resultText = match ($this->evaluation->result) {
            default => 'Update',
        };

        return new Envelope(
            subject: "{$this->companyName} — {$roundName} Interview Round {$resultText}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.hiring.candidate-round-result'
        );
    }
}
