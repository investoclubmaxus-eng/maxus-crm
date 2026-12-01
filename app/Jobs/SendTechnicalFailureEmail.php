<?php

namespace App\Jobs;

use App\Mail\CompanyRealEstate\CandidateRejectionMail;
use App\Models\Company;
use App\Models\InterviewEvaluation;
use App\Models\InterviewEvaluationRound;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendTechnicalFailureEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(
        public int $companyId,
        public int $scheduleId,
        public int $evaluationId,
        public int $roundId
    ) {
        $this->onQueue('emails');
    }

    public function handle(): void
    {
        $company = Company::query()->findOrFail($this->companyId);
        $company->makeCurrent();

        DB::connection('tenant')->transaction(function () use ($company): void {
            $round = InterviewEvaluationRound::on('tenant')
                ->whereKey($this->roundId)
                ->where('round_type', 'technical')
                ->lockForUpdate()
                ->firstOrFail();

            if ($round->candidate_failure_notified_at !== null || $round->status !== 'fail') {
                return;
            }

            $evaluation = InterviewEvaluation::on('tenant')
                ->whereKey($this->evaluationId)
                ->where('company_id', $company->id)
                ->firstOrFail();

            if ((int) $round->interview_evaluation_id !== (int) $evaluation->id || $evaluation->result !== 'fail') {
                return;
            }

            $schedule = InterviewSchedule::on('tenant')
                ->whereKey($this->scheduleId)
                ->where('company_id', $company->id)
                ->where('round_type', 'technical')
                ->firstOrFail();

            if ((int) $schedule->id !== (int) $evaluation->interview_schedule_id) {
                return;
            }

            $application = JobApplication::on('tenant')
                ->whereKey($evaluation->application_id)
                ->where('company_id', $company->id)
                ->firstOrFail();

            if (! $application->email) {
                throw new RuntimeException('Cannot send the Technical failure email because the candidate has no email address.');
            }

            $round->update(['candidate_failure_notified_at' => now()]);

            Mail::to($application->email)->queue(
                (new CandidateRejectionMail(
                    $application,
                    'Technical Round 2',
                    null,
                    $company->name
                ))->afterCommit()
            );
        });
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Technical Round 2 failure email job exhausted its retries.', [
            'company_id' => $this->companyId,
            'schedule_id' => $this->scheduleId,
            'evaluation_id' => $this->evaluationId,
            'round_id' => $this->roundId,
            'exception' => $exception,
        ]);
    }
}
