<?php

namespace App\Mail\CompanyRealEstate;

use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class CandidateInterviewScheduleInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public JobApplication $application,
        public InterviewSchedule $schedule,
        public bool $isRescheduled,
        public string $companyName,
        public ?string $rescheduleReason = null,
        public ?string $assessmentFilePath = null,
        public ?string $assessmentFileName = null
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        $round = ucfirst($this->schedule->round_type);
        $prefix = $this->isRescheduled ? 'Rescheduled' : 'Interview Scheduled';

        return new Envelope(
            subject: "{$prefix}: {$round} Round with {$this->companyName}"
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.superadmin.templates.base',
            with: [
                'fromName' => "{$this->companyName} Talent Acquisition",
                'subject' => $this->envelope()->subject,
                'bodyHtml' => view('emails.hiring.candidate-interview-invitation', [
                    'application' => $this->application,
                    'schedule' => $this->schedule,
                    'companyName' => $this->companyName,
                    'isRescheduled' => $this->isRescheduled,
                    'rescheduleReason' => $this->rescheduleReason,
                ])->render(),
            ]
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if (! $this->assessmentFilePath || ! Storage::disk('public')->exists($this->assessmentFilePath)) {
            return [];
        }

        $mimeType = Storage::disk('public')->mimeType($this->assessmentFilePath);
        $attachment = Attachment::fromStorageDisk(
            'public',
            $this->assessmentFilePath
        )->as($this->assessmentFileName ?: basename($this->assessmentFilePath));

        return $mimeType
            ? [$attachment->withMime($mimeType)]
            : [$attachment];
    }
}
