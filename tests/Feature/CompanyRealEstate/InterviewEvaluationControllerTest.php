<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Jobs\SendHiringWorkflowEmail;
use App\Jobs\SendTechnicalFailureEmail;
use App\Mail\CompanyRealEstate\AdminHiringApprovalRequestMail;
use App\Mail\CompanyRealEstate\CandidateInterviewScheduleInvitationMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Mail\CompanyRealEstate\CandidateRejectionMail;
use App\Mail\CompanyRealEstate\CandidateRoundResultMail;
use App\Mail\CompanyRealEstate\HrHiringFinalDecisionMail;
use App\Mail\CompanyRealEstate\HrRoundTwoSummaryMail;
use App\Mail\CompanyRealEstate\InterviewerScheduleNotificationMail;
use App\Models\Company;
use App\Models\EvaluationQuestion;
use App\Models\HiringApproval;
use App\Models\InterviewEvaluation;
use App\Models\InterviewEvaluationAnswer;
use App\Models\InterviewEvaluationRound;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\JobApplicationDocument;
use App\Models\User;
use App\Services\CompanyRealEstate\InterviewScheduleService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InterviewEvaluationControllerTest extends TestCase
{
    protected function tearDown(): void
    {
        Company::forgetCurrent();

        parent::tearDown();
    }

    public function test_interview_details_include_question_answers_for_each_evaluated_round(): void
    {
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-DETAILS',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ]);
        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-MANAGEMENT-DETAILS',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ]);

        foreach ([
            ['schedule' => $context['schedule'], 'round_type' => 'hr', 'label' => 'HR'],
            ['schedule' => $technicalSchedule, 'round_type' => 'technical', 'label' => 'Technical'],
            ['schedule' => $managementSchedule, 'round_type' => 'management', 'label' => 'Management'],
        ] as $index => $roundData) {
            $evaluation = InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $roundData['schedule']->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8.0,
                'result' => 'pass',
                'feedback' => "{$roundData['label']} overall feedback",
                'evaluated_at' => now(),
            ]);
            $evaluationRound = InterviewEvaluationRound::on('tenant')->create([
                'interview_evaluation_id' => $evaluation->id,
                'round_type' => $roundData['round_type'],
                'evaluator_id' => $context['user']->id,
                'evaluator_name' => "{$roundData['label']} Evaluator",
                'score' => 8.0,
                'status' => 'pass',
                'remarks' => "{$roundData['label']} round remarks",
                'submitted_at' => now(),
            ]);

            if ($roundData['round_type'] !== 'management') {
                InterviewEvaluationAnswer::on('tenant')->create([
                    'evaluation_round_id' => $evaluationRound->id,
                    'question_id' => $index + 1,
                    'question_text' => "{$roundData['label']} round question",
                    'rating' => 2,
                    'answer' => "{$roundData['label']} answer",
                ]);
            }
        }

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}",
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath(
                'data.round_evaluation_details.written.evaluation.answers.0.question_text',
                'HR round question'
            )
            ->assertJsonPath(
                'data.round_evaluation_details.written.evaluation.answers.0.answer',
                'HR answer'
            )
            ->assertJsonPath(
                'data.round_evaluation_details.technical.evaluation.answers.0.answer',
                'Technical answer'
            )
            ->assertJsonPath(
                'data.round_evaluation_details.final.evaluation.feedback',
                'Management round remarks'
            )
            ->assertJsonPath(
                'data.round_evaluation_details.final.evaluation.evaluator_name',
                'Management Evaluator'
            );
    }

    public function test_hr_evaluation_lists_only_five_active_hr_questions(): void
    {
        $context = $this->createEvaluationContext();
        EvaluationQuestion::on('tenant')->create([
            'round_type' => 'hr',
            'question_code' => 'HR-INACTIVE',
            'question_text' => 'Inactive question',
            'display_order' => 6,
            'is_active' => false,
        ]);
        EvaluationQuestion::on('tenant')->create([
            'round_type' => 'technical',
            'question_code' => 'TECH-01',
            'question_text' => 'Technical question',
            'display_order' => 1,
            'is_active' => true,
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation", $context['headers']);

        $response->assertOk()
            ->assertJsonCount(5, 'data.questions')
            ->assertJsonPath('data.questions.0.question_text', 'HR question 1')
            ->assertJsonMissing(['question_text' => 'Inactive question'])
            ->assertJsonMissing(['question_text' => 'Technical question']);
    }

    public function test_hr_evaluation_requires_authentication(): void
    {
        $response = $this->getJson('/api/company/hiring-process/interviews/1/hr-evaluation');

        $response->assertUnauthorized();
    }

    public function test_hr_evaluation_is_unavailable_before_the_scheduled_interview_time(): void
    {
        $this->freezeTime();
        $context = $this->createEvaluationContext();
        $scheduledAt = now()->addHours(2);
        $context['schedule']->update(['scheduled_at' => $scheduledAt]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.interview_schedule_id.0',
                "The HR evaluation form opens at the scheduled interview time.\n\nInterview time: ".$scheduledAt->format('d M Y, h:i A')."\n\nPlease try again after this time."
            );
    }

    public function test_hr_submission_is_rejected_before_the_scheduled_interview_time(): void
    {
        $this->freezeTime();
        $context = $this->createEvaluationContext();
        $scheduledAt = now()->addHours(2);
        $context['schedule']->update(['scheduled_at' => $scheduledAt]);
        $answers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get()
            ->map(fn (EvaluationQuestion $question): array => [
                'question_id' => $question->id,
                'rating' => 2,
                'remarks' => 'Recorded observation',
            ])
            ->all();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.interview_schedule_id.0',
                "The HR evaluation form opens at the scheduled interview time.\n\nInterview time: ".$scheduledAt->format('d M Y, h:i A')."\n\nPlease try again after this time."
            );
        $this->assertDatabaseCount('interview_evaluations', 0, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    public function test_management_summary_includes_three_star_ratings_and_weighted_question_scores(): void
    {
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-REPORT',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ]);
        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-MANAGEMENT-REPORT',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        foreach ([
            ['schedule' => $context['schedule'], 'round_type' => 'hr', 'rating' => 2],
            ['schedule' => $technicalSchedule, 'round_type' => 'technical', 'rating' => 1],
        ] as $index => $evaluationData) {
            $evaluation = InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $evaluationData['schedule']->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8.0,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
            $round = InterviewEvaluationRound::on('tenant')->create([
                'interview_evaluation_id' => $evaluation->id,
                'round_type' => $evaluationData['round_type'],
                'evaluator_id' => $context['user']->id,
                'evaluator_name' => $evaluationData['round_type'].' Evaluator',
                'score' => 8.0,
                'status' => 'pass',
                'submitted_at' => now(),
            ]);
            InterviewEvaluationAnswer::on('tenant')->create([
                'evaluation_round_id' => $round->id,
                'question_id' => $index + 1,
                'question_text' => ucfirst($evaluationData['round_type']).' question',
                'rating' => $evaluationData['rating'],
                'answer' => 'Recorded remarks',
            ]);
        }

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/{$managementSchedule->id}/management-evaluation",
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.hr_evaluation.answers.0.rating', 2)
            ->assertJsonPath('data.hr_evaluation.answers.0.max_rating', 3)
            ->assertJsonPath('data.hr_evaluation.answers.0.question_score', 1.7)
            ->assertJsonPath('data.technical_evaluation.answers.0.rating', 1)
            ->assertJsonPath('data.technical_evaluation.answers.0.max_rating', 3)
            ->assertJsonPath('data.technical_evaluation.answers.0.question_score', 1.3);
    }

    public function test_management_evaluation_error_includes_the_scheduled_interview_date_and_time(): void
    {
        $this->freezeTime();
        $context = $this->createEvaluationContext();
        $scheduledAt = now()->addHours(2);
        $schedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-MANAGEMENT-START-TIME',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => $scheduledAt,
            'expires_at' => $scheduledAt->copy()->addHours(24),
            'interviewer_id' => $context['user']->id,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/{$schedule->id}/management-evaluation",
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'errors.interview_schedule_id.0',
                "The Management evaluation form opens at the scheduled interview time.\n\nInterview time: ".$scheduledAt->format('d M Y, h:i A')."\n\nPlease try again after this time."
            );
    }

    public function test_admin_approval_email_renders_the_evaluation_report_and_action_links(): void
    {
        $application = new JobApplication([
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'candidate@example.test',
            'phone' => '1234567890',
        ]);
        $approval = new HiringApproval([
            'proposed_ctc' => 500000,
            'currency' => 'INR',
            'proposed_joining_date' => now()->addMonth()->toDateString(),
            'requester_name' => 'HR Manager',
            'requested_at' => now(),
            'management_remarks' => 'Strong fit',
        ]);
        $report = [
            'candidate' => ['resume_url' => null],
            'hr' => [
                'result' => 'pass',
                'score' => 8,
                'evaluator_name' => 'HR Manager',
                'remarks' => 'Clear communication',
                'answers' => [[
                    'question_text' => 'Communication',
                    'rating' => 3,
                    'max_rating' => 3,
                    'points' => 2,
                    'remarks' => 'Excellent response',
                ]],
            ],
            'technical' => [
                'result' => 'pass',
                'score' => 9,
                'evaluator_name' => 'Technical Interviewer',
                'remarks' => 'Strong technical skills',
                'answers' => [],
            ],
            'management' => [
                'decision' => 'pass',
                'evaluator_name' => 'Management',
                'remarks' => 'Strong fit',
                'answers' => [],
            ],
        ];

        $html = (new AdminHiringApprovalRequestMail(
            $application,
            $approval,
            $report,
            'https://example.test/approve',
            'https://example.test/reject',
            'Test Company'
        ))->render();

        $this->assertStringContainsString('HR Round 1', $html);
        $this->assertStringContainsString('Excellent response', $html);
        $this->assertStringContainsString('Accept LOI Permission', $html);
        $this->assertStringContainsString('Reject LOI Permission', $html);
        $this->assertStringContainsString('Powering Performance. Managing Growth.', $html);
        $this->assertStringContainsString('LOI Permission Review Required: Test Candidate', $html);
    }

    public function test_admin_decision_email_uses_the_shared_email_template(): void
    {
        $application = new JobApplication([
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'application_code' => 'APP-001',
        ]);
        $approval = new HiringApproval([
            'approved_ctc' => 500000,
            'proposed_ctc' => 500000,
            'currency' => 'INR',
        ]);

        $html = (new HrHiringFinalDecisionMail(
            $application,
            $approval,
            'approved',
            'Approved by Company Admin',
            'Test Company'
        ))->render();

        $this->assertStringContainsString('Powering Performance. Managing Growth.', $html);
        $this->assertStringContainsString('[Admin Decision] LOI PERMISSION APPROVED: Test Candidate', $html);
        $this->assertStringContainsString('LOI Permission Approved', $html);
        $this->assertStringContainsString('Approved by Company Admin', $html);
    }

    public function test_candidate_loi_email_uses_the_shared_email_template(): void
    {
        $application = new JobApplication([
            'first_name' => 'Test',
            'last_name' => 'Candidate',
        ]);
        $approval = new HiringApproval([
            'approved_ctc' => 500000,
            'proposed_ctc' => 500000,
            'currency' => 'INR',
            'work_location' => 'Mumbai',
            'compensation_details' => 'Annual bonus included',
            'document_upload_token_expires_at' => '2026-12-10 15:06:00',
        ]);

        $html = (new CandidateLoiAndDocumentRequestMail(
            $application,
            $approval,
            'Test Company',
            'https://example.test/secure-upload',
            ['Aadhaar Card', 'PAN Card'],
            'Bring original documents on your first day.',
            HiringApproval::CANDIDATE_LOI_UPLOAD_EXPIRY_HOURS,
            'hr@example.test'
        ))->render();

        $this->assertStringContainsString('Powering Performance. Managing Growth.', $html);
        $this->assertStringContainsString('Employment Offer — Your New Role', $html);
        $this->assertStringContainsString('Approved Offer Terms', $html);
        $this->assertStringContainsString('Annual bonus included', $html);
        $this->assertStringContainsString('Securely Upload Documents', $html);
        $this->assertStringContainsString('within 48 hours', $html);
        $this->assertStringContainsString('10 Dec 2026, 03:06 PM', $html);
        $this->assertStringContainsString('href="https://example.test/secure-upload"', $html);
        $this->assertStringContainsString('Aadhaar Card', $html);
    }

    #[DataProvider('loiEmailDecisionCases')]
    public function test_company_admin_email_token_can_open_and_submit_a_review_without_login(
        string $action,
        string $expectedStatus
    ): void {
        $context = $this->createEvaluationContext();
        $this->addLoiEmailApprovalColumns();
        $rawToken = Str::random(64);
        $approval = HiringApproval::on('tenant')->create([
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'proposed_ctc' => 500000,
            'currency' => 'INR',
            'proposed_joining_date' => now()->addMonth()->toDateString(),
            'status' => 'pending',
            'approval_token' => hash('sha256', $rawToken),
            'approval_token_expires_at' => now()->addDays(2),
            'requester_name' => 'HR Manager',
            'management_remarks' => 'Strong fit',
        ]);

        $reviewResponse = $this->getJson(
            "/api/hiring-process/loi-approvals/{$rawToken}",
            $context['headers']
        );

        $reviewResponse->assertOk()
            ->assertJsonPath('data.candidate.name', 'Test Candidate')
            ->assertJsonPath('data.approval.id', $approval->id);

        $response = $this->postJson(
            '/api/hiring-process/loi-approvals/respond',
            [
                'token' => $rawToken,
                'action' => $action,
                'remarks' => 'Reviewed via the secure email link.',
            ],
            $context['headers']
        );

        $response->assertOk()->assertJsonPath('status', $expectedStatus);
        $approval->refresh();
        $this->assertSame($expectedStatus, $approval->status);
        $this->assertNull($approval->approval_token);
        $this->assertSame('Reviewed via the secure email link.', $approval->remarks);
        $this->assertSame(
            'Email link reviewer',
            $action === 'approve' ? $approval->approved_by_name : $approval->rejected_by_name
        );
        $this->assertNull($action === 'approve' ? $approval->approved_by : $approval->rejected_by);

        $this->postJson(
            '/api/hiring-process/loi-approvals/respond',
            [
                'token' => $rawToken,
                'action' => $action,
                'remarks' => 'A repeated decision must not be accepted.',
            ],
            $context['headers']
        )->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_invalid_company_admin_email_token_returns_422_when_opening_review_without_login(): void
    {
        $context = $this->createEvaluationContext();
        $this->addLoiEmailApprovalColumns();

        $response = $this->getJson(
            '/api/hiring-process/loi-approvals/'.Str::random(64),
            $context['headers']
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public static function loiEmailDecisionCases(): array
    {
        return [
            'approve' => ['approve', 'approved'],
            'reject' => ['reject', 'rejected'],
        ];
    }

    public function test_loi_offer_preview_uses_shared_email_template_and_resolves_company_logo_url(): void
    {
        $context = $this->createEvaluationContext();
        $this->addLoiEmailApprovalColumns();
        Schema::connection(config('multitenancy.landlord_database_connection_name'))
            ->table('companies', function (Blueprint $table): void {
                $table->string('logo_path')->nullable();
            });
        $context['company']->update(['logo_path' => 'logos/company-logo.png']);

        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-PREVIEW',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ]);
        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-PREVIEW',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ]);

        foreach ([$context['schedule'], $technicalSchedule, $managementSchedule] as $schedule) {
            $evaluation = InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);

            if ($schedule->round_type === 'final') {
                InterviewEvaluationRound::on('tenant')->create([
                    'interview_evaluation_id' => $evaluation->id,
                    'round_type' => 'management',
                    'evaluator_id' => $context['user']->id,
                    'evaluator_name' => $context['user']->name,
                    'status' => 'pass',
                    'submitted_at' => now(),
                ]);
            }
        }

        $approval = HiringApproval::on('tenant')->create([
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'proposed_ctc' => 500000,
            'currency' => 'INR',
            'proposed_joining_date' => now()->addMonth()->toDateString(),
            'approved_ctc' => 500000,
            'approved_joining_date' => now()->addMonth()->toDateString(),
            'status' => 'approved',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')->getJson(
            "/api/company/hiring-process/applications/{$context['application']->id}/loi-approvals/{$approval->id}/preview",
            $context['headers']
        );

        $response->assertOk()
            ->assertJsonPath('data.company.logo_url', asset('storage/logos/company-logo.png'));
        $previewHtml = $response->json('data.offer.rendered_html');
        $this->assertStringContainsString('Powering Performance. Managing Growth.', $previewHtml);
        $this->assertStringContainsString('Approved Offer Terms', $previewHtml);
        $this->assertStringContainsString('Masked Aadhaar document (showing the last four digits only)', $previewHtml);
        $this->assertStringNotContainsString('PAN Card', $previewHtml);
        $this->assertStringContainsString(
            'Bank statements for the previous three months (three monthly files or one combined PDF)',
            $previewHtml
        );
    }

    #[DataProvider('managementLoiEligibilityCases')]
    public function test_loi_action_is_available_only_after_management_pass_on_hold_or_awaited(
        ?string $managementDecision,
        bool $expectedEligibility,
        bool $hasPriorManagementPass = false,
        string $technicalResult = 'pass'
    ): void {
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-LOI',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now()->addDay(),
            'expires_at' => now()->addDays(2),
            'interviewer_id' => $context['user']->id,
            'status' => 'completed',
            'round_status' => $technicalResult === 'pass' ? 'pass' : 'pending',
        ]);
        if ($hasPriorManagementPass) {
            $previousManagementSchedule = InterviewSchedule::on('tenant')->create([
                'interview_code' => 'INT-FINAL-LOI-OLD',
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'round_type' => 'final',
                'scheduled_at' => now()->addHours(12),
                'expires_at' => now()->addDays(2),
                'interviewer_id' => $context['user']->id,
                'status' => 'completed',
                'round_status' => 'pass',
            ]);
            $previousManagementEvaluation = InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $previousManagementSchedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
            InterviewEvaluationRound::on('tenant')->create([
                'interview_evaluation_id' => $previousManagementEvaluation->id,
                'round_type' => 'management',
                'evaluator_id' => $context['user']->id,
                'evaluator_name' => $context['user']->name,
                'status' => 'pass',
                'submitted_at' => now(),
            ]);
        }

        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-LOI',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now()->addDays(2),
            'expires_at' => now()->addDays(3),
            'interviewer_id' => $context['user']->id,
            'status' => $managementDecision === null ? 'scheduled' : 'completed',
            'round_status' => $managementDecision === 'pass'
                ? 'pass'
                : ($managementDecision === 'awaited' ? 'awaited' : 'pending'),
        ]);

        foreach ([
            [$context['schedule'], 'pass'],
            [$technicalSchedule, $technicalResult],
        ] as [$schedule, $result]) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8.0,
                'result' => $result,
                'evaluated_at' => now(),
            ]);
        }

        if ($managementDecision !== null) {
            $managementEvaluation = InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $managementSchedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => null,
                'result' => $managementDecision,
                'evaluated_at' => now(),
            ]);
            InterviewEvaluationRound::on('tenant')->create([
                'interview_evaluation_id' => $managementEvaluation->id,
                'round_type' => 'management',
                'evaluator_id' => $context['user']->id,
                'evaluator_name' => $context['user']->name,
                'status' => $managementDecision === 'fail' ? 'reject' : $managementDecision,
                'submitted_at' => now(),
            ]);
        }

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews?round_type=final', $context['headers']);

        $response->assertOk()
            ->assertJsonPath('data.0.rounds.final.management_loi_eligible', $expectedEligibility)
            ->assertJsonPath('data.0.rounds.final.can_initiate_loi', $expectedEligibility);

        $permissionResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-permission",
                [
                    'proposed_ctc' => 450000,
                    'proposed_joining_date' => now()->addMonth()->toDateString(),
                ],
                $context['headers']
            );

        $permissionResponse->assertUnprocessable()->assertJsonPath(
            'errors.application_id.0',
            match (true) {
                $expectedEligibility => 'No active Company Admin is configured to approve LOI permission requests.',
                $technicalResult === 'fail' => 'HR Round 1 must be passed and Technical Round 2 must be passed or On Hold before requesting LOI permission.',
                default => 'LOI permission is available only after Management Round 3 is passed, on hold, or awaited.',
            }
        );
    }

    public function test_interview_list_groups_rounds_and_total_counts_unique_candidates(): void
    {
        $context = $this->createEvaluationContext();
        InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-GROUP-01',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'attempt_number' => 1,
            'scheduled_at' => now()->addHours(2),
            'expires_at' => now()->addHours(26),
            'status' => 'rescheduled',
            'round_status' => 'pending',
        ]);
        $technicalLatestAttempt = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-GROUP-02',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'attempt_number' => 2,
            'scheduled_at' => now()->addHours(3),
            'expires_at' => now()->addHours(27),
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);
        $finalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-GROUP',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => now()->addDays(2),
            'expires_at' => now()->addDays(3),
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        foreach ([2, 2, 2, 1] as $candidateOffset => $roundCount) {
            $candidateNumber = $candidateOffset + 2;
            $application = JobApplication::on('tenant')->create([
                'application_code' => "APP-HR-00{$candidateNumber}",
                'first_name' => "Candidate {$candidateNumber}",
                'last_name' => 'Test',
                'email' => "candidate{$candidateNumber}@example.test",
                'phone' => '0987654321',
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'designation_id' => 1,
                'application_status' => 'interview',
                'current_stage' => 'interview',
            ]);

            foreach (array_slice(['written', 'final'], 0, $roundCount) as $roundOffset => $roundType) {
                InterviewSchedule::on('tenant')->create([
                    'interview_code' => "INT-COUNT-{$candidateNumber}-{$roundType}",
                    'application_id' => $application->id,
                    'company_id' => $context['company']->id,
                    'branch_id' => 10,
                    'round_type' => $roundType,
                    'attempt_number' => 1,
                    'scheduled_at' => now()->addDays($candidateNumber + $roundOffset),
                    'expires_at' => now()->addDays($candidateNumber + $roundOffset + 1),
                    'status' => 'scheduled',
                    'round_status' => 'pending',
                ]);
            }
        }

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews?round_type=technical', $context['headers']);

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.application_id', $context['application']->id)
            ->assertJsonPath('data.0.rounds.written.id', $context['schedule']->id)
            ->assertJsonPath('data.0.rounds.technical.id', $technicalLatestAttempt->id)
            ->assertJsonPath('data.0.rounds.technical.attempt_number', 2)
            ->assertJsonPath('data.0.rounds.final.id', $finalSchedule->id)
            ->assertJsonPath('stats.total', 5)
            ->assertJsonPath('stats.written_rounds', 5)
            ->assertJsonPath('stats.technical_rounds', 2)
            ->assertJsonPath('stats.final_rounds', 4);

        $allCandidatesResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);

        $allCandidatesResponse->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('pagination.total', 5)
            ->assertJsonPath('stats.total', 5);
    }

    public function test_interview_list_filters_to_final_rounds_with_pending_admin_approval(): void
    {
        $context = $this->createEvaluationContext();
        $pendingApprovalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-APPROVAL-PENDING',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => now()->addDay(),
            'expires_at' => now()->addDays(2),
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);
        $otherApplication = JobApplication::on('tenant')->create([
            'application_code' => 'APP-HR-002',
            'first_name' => 'Other',
            'last_name' => 'Candidate',
            'email' => 'other-candidate@example.test',
            'phone' => '0987654321',
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'designation_id' => 1,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ]);
        InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-APPROVAL-NOT-PENDING',
            'application_id' => $otherApplication->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => now()->addDay(),
            'expires_at' => now()->addDays(2),
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);
        HiringApproval::on('tenant')->create([
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews?pending_approval=1', $context['headers']);

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.application_id', $context['application']->id)
            ->assertJsonPath('data.0.rounds.final.id', $pendingApprovalSchedule->id);

        $this->assertTrue(Schema::connection('tenant')->hasColumn('hiring_approvals', 'approval_token'));
    }

    public function test_existing_technical_schedule_expires_after_24_hours_despite_a_longer_stored_deadline(): void
    {
        $context = $this->createEvaluationContext();
        $scheduledAt = now()->subHours(25);
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-LEGACY-DEADLINE',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'attempt_number' => 1,
            'scheduled_at' => $scheduledAt,
            'expires_at' => $scheduledAt->copy()->addHours(48),
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews?round_type=technical', $context['headers']);

        $response->assertOk()
            ->assertJsonPath('data.0.rounds.technical.id', $technicalSchedule->id)
            ->assertJsonPath('data.0.rounds.technical.expires_at', $scheduledAt->copy()->startOfSecond()->addHours(24)->toJSON())
            ->assertJsonPath('data.0.rounds.technical.is_expired', true)
            ->assertJsonPath('data.0.rounds.technical.status', 'expired')
            ->assertJsonPath('data.0.rounds.technical.round_status', 'expired');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $technicalSchedule->id,
            'status' => 'expired',
            'round_status' => 'expired',
        ], 'tenant');
    }

    public static function managementLoiEligibilityCases(): array
    {
        return [
            'pending' => [null, false],
            'pass' => ['pass', true],
            'on hold' => ['on_hold', true],
            'awaited' => ['awaited', true],
            'rejected' => ['fail', false],
            'previous pass does not unlock a pending latest round' => [null, false, true],
            'technical on hold with management pass' => ['pass', true, false, 'on_hold'],
            'technical on hold with management on hold' => ['on_hold', true, false, 'on_hold'],
            'technical fail remains blocked' => ['pass', false, false, 'fail'],
        ];
    }

    public function test_candidate_document_verification_accepts_the_status_sent_by_the_interviews_page(): void
    {
        $context = $this->createEvaluationContext();
        $document = JobApplicationDocument::on('tenant')->create([
            'job_application_id' => $context['application']->id,
            'document_type' => 'pan-card',
            'original_name' => 'pan-card.pdf',
            'file_path' => 'candidate-onboarding/pan-card.pdf',
            'source_system' => 'candidate-onboarding',
            'verification_status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/documents/{$document->id}/verification",
                ['status' => 'verified'],
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.verification_status', 'verified');
        $this->assertDatabaseHas('job_application_documents', [
            'id' => $document->id,
            'verification_status' => 'verified',
            'verified_by' => $context['user']->id,
        ], 'tenant');
    }

    public function test_hr_submission_calculates_score_and_updates_evaluation_statuses(): void
    {
        Mail::fake();
        $context = $this->createEvaluationContext();
        $questions = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get();
        $ratings = [3, 2, 3, 2, 1];
        $answers = $questions->values()->map(fn (EvaluationQuestion $question, int $index): array => [
            'question_id' => $question->id,
            'rating' => $ratings[$index],
            'remarks' => "Observation {$index}",
        ])->all();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.score', 8.8)
            ->assertJsonPath('data.status', 'pass')
            ->assertJsonPath('data.round.total_rating', 11)
            ->assertJsonPath('data.round.evaluator_name', $context['user']->name);

        $this->assertDatabaseHas('interview_evaluations', [
            'interview_schedule_id' => $context['schedule']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.8,
            'result' => 'pass',
        ], 'tenant');
        $this->assertDatabaseHas('interview_evaluation_rounds', [
            'round_type' => 'hr',
            'evaluator_id' => $context['user']->id,
            'evaluator_name' => $context['user']->name,
            'score' => 8.8,
            'status' => 'pass',
        ], 'tenant');
        $this->assertDatabaseHas('interview_evaluation_answers', [
            'evaluation_round_id' => $response->json('data.round.id'),
            'question_id' => $questions[0]->id,
            'question_text' => 'HR question 1',
            'rating' => 3,
            'answer' => 'Observation 0',
        ], 'tenant');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ], 'tenant');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ], 'tenant');
        $this->assertSame(5, DB::connection('tenant')->table('interview_evaluation_answers')->count());
        Mail::assertNotQueued(CandidateRoundResultMail::class);
    }

    public function test_five_one_star_ratings_pass_at_the_seven_point_threshold(): void
    {
        Mail::fake();
        $context = $this->createEvaluationContext();
        $answers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get()
            ->map(fn (EvaluationQuestion $question): array => [
                'question_id' => $question->id,
                'rating' => 1,
                'remarks' => 'Recorded observation',
            ])
            ->all();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.score', 7)
            ->assertJsonPath('data.round.score', '7.00')
            ->assertJsonPath('data.status', 'pass');
    }

    public function test_hr_submission_requires_a_rating_for_each_question(): void
    {
        $context = $this->createEvaluationContext();
        $questions = EvaluationQuestion::on('tenant')->where('round_type', 'hr')->orderBy('id')->get();
        $answers = $questions->map(fn (EvaluationQuestion $question): array => [
            'question_id' => $question->id,
            'rating' => 2,
            'remarks' => 'Recorded observation',
        ])->all();
        unset($answers[2]['rating']);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.2.rating']);
        $this->assertDatabaseCount('interview_evaluations', 0, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    public function test_hr_submission_returns_422_when_remarks_are_blank(): void
    {
        $context = $this->createEvaluationContext();
        $answers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get()
            ->map(fn (EvaluationQuestion $question): array => [
                'question_id' => $question->id,
                'rating' => 2,
                'remarks' => 'Recorded observation',
            ])
            ->all();
        $answers[2]['remarks'] = '   ';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.2.remarks']);
        $errors = $response->json('errors');
        $this->assertSame('The answers.2.remarks field is required.', $errors['answers.2.remarks'][0]);
        $this->assertDatabaseCount('interview_evaluations', 0, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    public function test_expired_hr_submission_returns_422_and_cannot_be_restarted(): void
    {
        $context = $this->createEvaluationContext();
        $context['schedule']->update([
            'scheduled_at' => now()->subHours(49),
            'expires_at' => now()->subHour(),
        ]);
        $answers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get()
            ->map(fn (EvaluationQuestion $question): array => [
                'question_id' => $question->id,
                'rating' => 2,
                'remarks' => 'Recorded observation',
            ])
            ->all();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id'])
            ->assertJsonPath(
                'errors.interview_schedule_id.0',
                'This candidate round is auto-disabled after the 48-hour deadline. No further actions are allowed.'
            );
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'status' => 'expired',
            'round_status' => 'expired',
        ], 'tenant');
        $this->assertDatabaseCount('interview_evaluations', 0, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');

        $retryResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/auto-schedule/{$context['application']->id}",
                [],
                $context['headers']
            );

        $retryResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['round']);
        $this->assertDatabaseCount('interview_schedules', 1, 'tenant');
    }

    public function test_hr_submission_cannot_be_submitted_twice(): void
    {
        $context = $this->createEvaluationContext();
        $evaluation = InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.8,
            'result' => 'pass',
            'evaluated_at' => now(),
        ]);
        $round = InterviewEvaluationRound::on('tenant')->create([
            'interview_evaluation_id' => $evaluation->id,
            'round_type' => 'hr',
            'evaluator_id' => $context['user']->id,
            'evaluator_name' => $context['user']->name,
            'total_rating' => 11,
            'score' => 8.8,
            'status' => 'pass',
            'submitted_at' => now(),
        ]);
        $question = EvaluationQuestion::on('tenant')->where('round_type', 'hr')->firstOrFail();
        InterviewEvaluationAnswer::on('tenant')->create([
            'evaluation_round_id' => $round->id,
            'question_id' => $question->id,
            'question_text' => $question->question_text,
            'rating' => 3,
            'answer' => 'Already submitted',
        ]);
        $answers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('id')
            ->get()
            ->map(fn (EvaluationQuestion $item): array => [
                'question_id' => $item->id,
                'rating' => 2,
                'remarks' => 'Recorded observation',
            ])
            ->all();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                ['answers' => $answers],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['evaluation']);
        $this->assertDatabaseCount('interview_evaluation_answers', 1, 'tenant');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'round_status' => 'pending',
        ], 'tenant');
    }

    public function test_sub_admin_cannot_read_hr_evaluations_for_an_unassigned_branch(): void
    {
        $context = $this->createEvaluationContext();
        $subAdmin = User::create([
            'name' => 'Branch Evaluator',
            'email' => 'branch-evaluator@example.test',
            'password' => 'password',
            'user_type' => 'Sub Admin',
            'status' => 'active',
        ]);
        DB::connection(config('multitenancy.landlord_database_connection_name'))->table('company_user_access')->insert([
            'company_id' => $context['company']->id,
            'user_id' => $subAdmin->id,
            'role' => 'sub_admin',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($subAdmin, 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/{$context['schedule']->id}/hr-evaluation",
                $context['headers']
            );

        $response->assertNotFound();
    }

    public function test_sub_admin_only_sees_schedules_from_assigned_branches(): void
    {
        $context = $this->createEvaluationContext();
        $subAdmin = User::create([
            'name' => 'Branch Evaluator',
            'email' => 'branch-list-evaluator@example.test',
            'password' => 'password',
            'user_type' => 'Sub Admin',
            'status' => 'active',
        ]);
        DB::connection(config('multitenancy.landlord_database_connection_name'))->table('company_user_access')->insert([
            'company_id' => $context['company']->id,
            'user_id' => $subAdmin->id,
            'role' => 'sub_admin',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection('tenant')->table('branch_user_access')->insert([
            'company_id' => $context['company']->id,
            'user_id' => $subAdmin->id,
            'branch_id' => 11,
            'status' => 'active',
        ]);

        $response = $this->actingAs($subAdmin, 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);

        $response->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('stats.total', 0);
    }

    public function test_round_one_hr_interviews_cannot_be_rescheduled(): void
    {
        $context = $this->createEvaluationContext();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDay()->toDateTimeString(),
                    'reschedule_reason' => 'Evaluator unavailable',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'status' => 'scheduled',
        ], 'tenant');
    }

    public function test_expired_round_returns_422_for_evaluation_reschedule_and_new_attempt(): void
    {
        $context = $this->createEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.8,
            'result' => 'pass',
            'evaluated_at' => now(),
        ]);
        $expiredSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-HR-002',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'attempt_number' => 1,
            'scheduled_at' => now()->subHours(49),
            'expires_at' => now()->subHour(),
            'duration_minutes' => 45,
            'interviewer_id' => $context['user']->id,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        $evaluationResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-evaluate', [
                'interview_schedule_id' => $expiredSchedule->id,
                'score' => 80,
                'result' => 'pass',
                'round_status' => 'pass',
                'feedback' => 'Evaluation after deadline',
            ], $context['headers']);

        $evaluationResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id'])
            ->assertJsonPath(
                'errors.interview_schedule_id.0',
                'This candidate round is auto-disabled after the 24-hour deadline. No further actions are allowed.'
            );

        $rescheduleResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$expiredSchedule->id}",
                array_merge($this->technicalRoundPayload($context), [
                    'reschedule_reason' => 'Attempt after deadline',
                ]),
                $context['headers']
            );

        $rescheduleResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);

        $scheduleAgainResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                '/api/company/hiring-process/interviews-store',
                $this->technicalRoundPayload($context),
                $context['headers']
            );

        $scheduleAgainResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['round_type']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $expiredSchedule->id,
            'status' => 'expired',
            'round_status' => 'expired',
        ], 'tenant');
        $this->assertDatabaseMissing('interview_evaluations', [
            'interview_schedule_id' => $expiredSchedule->id,
        ], 'tenant');
        $this->assertDatabaseCount('interview_schedules', 2, 'tenant');
    }

    public function test_online_interview_schedule_requires_a_meeting_link(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $payload = $this->technicalRoundPayload($context);
        $payload['meeting_link'] = '';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', $payload, $context['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['meeting_link']);
        $this->assertDatabaseCount('interview_schedules', 2, 'tenant');
    }

    public function test_interview_schedule_rejects_times_before_ten_am(): void
    {
        $this->freezeTime();
        $context = $this->createEvaluationContext();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', [
                'scheduled_at' => now()->addDay()->setTime(9, 55)->toDateTimeString(),
            ], $context['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['scheduled_at']);
        $this->assertDatabaseCount('interview_schedules', 1, 'tenant');
    }

    public function test_interview_reschedule_rejects_times_after_eight_pm(): void
    {
        $this->freezeTime();
        $context = $this->createEvaluationContext();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDay()->setTime(20, 5)->toDateTimeString(),
                    'reschedule_reason' => 'Move the interview to another time.',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['scheduled_at']);
        $this->assertDatabaseCount('interview_schedules', 1, 'tenant');
    }

    public function test_interview_reschedule_rejects_a_past_time_during_business_hours(): void
    {
        $this->travelTo(now()->setTime(11, 0));
        $context = $this->createEvaluationContext();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->subMinutes(5)->toDateTimeString(),
                    'reschedule_reason' => 'Move the interview to another time.',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['scheduled_at']);
        $this->assertDatabaseCount('interview_schedules', 1, 'tenant');
    }

    public function test_technical_round_is_rejected_when_hr_round_failed(): void
    {
        $context = $this->createEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 6.9,
            'result' => 'fail',
            'evaluated_at' => now(),
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                '/api/company/hiring-process/interviews-store',
                $this->technicalRoundPayload($context),
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['round_type']);
        $this->assertDatabaseCount('interview_schedules', 1, 'tenant');
    }

    public function test_technical_round_can_be_scheduled_after_hr_passes(): void
    {
        $this->freezeTime();
        Mail::fake();
        $context = $this->createEvaluationContext();
        $scheduledAt = now()->addDay()->setTime(20, 0);
        $schedulePayload = $this->technicalRoundPayload($context);
        $schedulePayload['scheduled_at'] = $scheduledAt->toDateTimeString();
        $schedulePayload['meeting_type'] = 'in_person';
        $schedulePayload['location'] = 'gurugram';

        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.8,
            'result' => 'pass',
            'evaluated_at' => now(),
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                '/api/company/hiring-process/interviews-store',
                $schedulePayload,
                $context['headers']
            );

        $response->assertCreated()
            ->assertJsonPath('data.round_type', 'technical');
        $this->assertDatabaseHas('interview_schedules', [
            'application_id' => $context['application']->id,
            'round_type' => 'technical',
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'expires_at' => $scheduledAt->copy()->addHours(24)->format('Y-m-d H:i:s'),
        ], 'tenant');
        Mail::assertQueued(CandidateInterviewScheduleInvitationMail::class, function (CandidateInterviewScheduleInvitationMail $mail): bool {
            $rendered = $mail->render();

            return $mail->queue === 'emails'
                && str_contains($rendered, 'MAXUS')
                && str_contains($rendered, 'Interview Appointment Details')
                && ! str_contains($rendered, 'Interview Code:')
                && ! str_contains($rendered, $mail->schedule->interview_code)
                && str_contains($rendered, 'In person')
                && str_contains($rendered, 'Venue:')
                && str_contains($rendered, 'gurugram')
                && ! str_contains($rendered, 'Candidate Profile Summary')
                && ! str_contains($rendered, 'Contact Email:')
                && ! str_contains($rendered, 'Meeting Link:')
                && ! str_contains($rendered, 'Join Interview')
                && ! str_contains($mail->envelope()->subject, $mail->schedule->interview_code)
                && ! str_contains($mail->envelope()->subject, '[New Assignment]');
        });
        Mail::assertQueued(InterviewerScheduleNotificationMail::class, function (InterviewerScheduleNotificationMail $mail) use ($context): bool {
            $rendered = $mail->render();

            return $mail->hasTo($context['user']->email)
                && $mail->queue === 'emails'
                && str_contains($rendered, 'MAXUS')
                && str_contains($rendered, 'Interview Appointment Details')
                && str_contains($rendered, 'Interview Code:')
                && str_contains($rendered, 'Venue:')
                && str_contains($rendered, 'gurugram')
                && str_contains($rendered, 'Candidate Profile Summary')
                && ! str_contains($rendered, 'Meeting Link:')
                && ! str_contains($rendered, 'Join Interview')
                && ! str_contains($mail->envelope()->subject, '[New Assignment]')
                && $mail->evaluationUrl !== null
                && str_contains($mail->evaluationUrl, '/api/technical-evaluations/')
                && preg_match(
                    '#^/api/technical-evaluations/[A-Za-z0-9_-]+$#',
                    (string) parse_url($mail->evaluationUrl, PHP_URL_PATH)
                ) === 1
                && str_contains($rendered, 'Open Technical Evaluation')
                && str_contains($rendered, 'within 24 hours');
        });
    }

    public function test_expired_technical_evaluation_link_returns_410_with_branded_closed_page(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $context['schedule']->update([
            'expires_at' => now()->subMinute(),
        ]);
        $url = $this->signedTechnicalEvaluationUrl($context);

        $response = $this->get($url);

        $response->assertGone()
            ->assertSeeText('Evaluation window closed')
            ->assertSeeText('24-hour evaluation window has ended')
            ->assertDontSee('technical-question-card');
        $this->getJson($url)
            ->assertGone()
            ->assertJsonPath('code', 'evaluation_expired');
        $this->assertStringNotContainsString(
            "/{$context['company']->id}/{$context['schedule']->id}",
            (string) parse_url($url, PHP_URL_PATH)
        );
    }

    public function test_expired_schedule_returns_branded_page_even_with_a_valid_signature(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $context['schedule']->update([
            'expires_at' => now()->subMinute(),
        ]);
        $reference = app(InterviewScheduleService::class)->createTechnicalEvaluationReference(
            (int) $context['company']->id,
            (int) $context['schedule']->id,
            (int) $context['schedule']->attempt_number
        );
        $url = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.show',
            now()->addHour(),
            ['reference' => $reference]
        );

        $this->get($url)
            ->assertGone()
            ->assertSeeText('24-hour evaluation window has ended');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'status' => 'expired',
            'round_status' => 'expired',
        ], 'tenant');
    }

    public function test_invalid_technical_evaluation_signature_shows_unavailable_page(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $url = $this->signedTechnicalEvaluationUrl($context);
        $tamperedUrl = str_replace('signature=', 'signature=invalid', $url);

        $this->get($tamperedUrl)
            ->assertForbidden()
            ->assertSeeText('Link unavailable')
            ->assertSeeText('This Technical evaluation link is invalid or has expired.');
    }

    public function test_signed_technical_evaluation_link_for_missing_schedule_shows_unavailable_response(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $reference = app(InterviewScheduleService::class)->createTechnicalEvaluationReference(
            (int) $context['company']->id,
            9999,
            1
        );
        $url = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.show',
            now()->addHour(),
            ['reference' => $reference]
        );

        $this->getJson($url)
            ->assertForbidden()
            ->assertJsonPath('code', 'evaluation_link_invalid')
            ->assertJsonPath('message', 'This evaluation link is no longer available. Ask the hiring team for an updated link.');

        $this->postJson($url, [
            'answers' => $this->technicalAnswers($context, [3, 3, 3, 3, 3]),
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'evaluation_link_invalid')
            ->assertJsonPath('message', 'This evaluation link is no longer available. Ask the hiring team for an updated link.');
    }

    public function test_expired_legacy_technical_link_redirects_to_opaque_closed_page(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $legacyUrl = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.legacy',
            now()->subMinute(),
            [
                'company' => $context['company']->id,
                'schedule' => $context['schedule']->id,
                'revision' => $context['schedule']->attempt_number,
                'token' => str_repeat('a', 48),
            ]
        );

        $redirect = $this->get($legacyUrl);

        $redirect->assertRedirect();
        $opaqueUrl = (string) $redirect->headers->get('Location');
        $opaquePath = (string) parse_url($opaqueUrl, PHP_URL_PATH);
        $this->assertStringNotContainsString(
            "/{$context['company']->id}/{$context['schedule']->id}",
            $opaquePath
        );
        $this->get($opaqueUrl)
            ->assertGone()
            ->assertSeeText('24-hour evaluation window has ended');
    }

    public function test_legacy_technical_evaluation_link_for_missing_schedule_shows_unavailable_page(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $legacyUrl = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.legacy',
            now()->addHour(),
            [
                'company' => $context['company']->id,
                'schedule' => 9999,
                'revision' => 1,
                'token' => str_repeat('a', 48),
            ]
        );

        $this->get($legacyUrl)
            ->assertForbidden()
            ->assertSeeText('Link unavailable')
            ->assertSeeText('This evaluation link is no longer available. Ask the hiring team for an updated link.');
    }

    public function test_valid_legacy_technical_link_redirects_to_opaque_evaluation_page(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $legacyUrl = URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.legacy',
            now()->addHour(),
            [
                'company' => $context['company']->id,
                'schedule' => $context['schedule']->id,
                'revision' => $context['schedule']->attempt_number,
                'token' => str_repeat('b', 48),
            ]
        );

        $redirect = $this->get($legacyUrl);

        $redirect->assertRedirect();
        $opaqueUrl = (string) $redirect->headers->get('Location');
        $opaquePath = (string) parse_url($opaqueUrl, PHP_URL_PATH);
        $this->assertSame(1, preg_match('#^/api/technical-evaluations/[A-Za-z0-9_-]+$#', $opaquePath));
        $this->assertStringNotContainsString(
            "/{$context['company']->id}/{$context['schedule']->id}",
            $opaquePath
        );
        $this->getJson($opaqueUrl)
            ->assertOk()
            ->assertJsonCount(5, 'data.questions');
    }

    public function test_both_interview_emails_show_available_meeting_links(): void
    {
        $context = $this->createEvaluationContext();
        $schedule = $context['schedule'];
        $schedule->forceFill([
            'round_type' => 'technical',
            'meeting_type' => 'online',
            'meeting_link' => 'https://meet.google.com/test-link',
            'location' => 'Gurugram',
            'interviewer_name' => 'Sneha',
        ]);

        $candidateEmail = (new CandidateInterviewScheduleInvitationMail(
            $context['application'],
            $schedule,
            false,
            $context['company']->name
        ))->render();
        $interviewerEmail = (new InterviewerScheduleNotificationMail(
            $context['application'],
            $schedule,
            false,
            $context['company']->name
        ))->render();

        $this->assertStringContainsString('https://meet.google.com/test-link', $candidateEmail);
        $this->assertStringContainsString('https://meet.google.com/test-link', $interviewerEmail);
        $this->assertStringContainsString('Gurugram', $candidateEmail);
        $this->assertStringContainsString('Gurugram', $interviewerEmail);
    }

    public function test_reschedule_email_templates_render_when_reason_is_unavailable(): void
    {
        $context = $this->createEvaluationContext();
        $viewData = [
            'application' => $context['application'],
            'schedule' => $context['schedule'],
            'companyName' => $context['company']->name,
            'isRescheduled' => true,
        ];

        $candidateEmail = view('emails.hiring.candidate-interview-invitation', $viewData)->render();
        $interviewerEmail = view('emails.hiring.interviewer-interview-notification', $viewData + [
            'evaluationUrl' => null,
        ])->render();

        $this->assertStringContainsString('has been rescheduled', $candidateEmail);
        $this->assertStringContainsString('has been rescheduled', $interviewerEmail);
        $this->assertStringNotContainsString('Reschedule Reason:', $candidateEmail);
        $this->assertStringNotContainsString('Reschedule Reason:', $interviewerEmail);
    }

    public function test_final_round_can_be_scheduled_when_technical_round_is_on_hold(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.5,
            'result' => 'on_hold',
            'evaluated_at' => now(),
        ]);

        $dossierResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/dossier/{$context['application']->id}",
                $context['headers']
            );
        $dossierResponse->assertOk()
            ->assertJsonPath('data.rounds.technical.is_cleared', false)
            ->assertJsonPath('data.rounds.final.can_schedule', true)
            ->assertJsonPath('data.next_suggested_round', 'final');

        $payload = $this->technicalRoundPayload($context);
        $payload['round_type'] = 'final';
        $payload['meeting_type'] = 'in_person';
        $payload['meeting_link'] = '';
        $payload['location'] = 'Gurugram Office';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', $payload, $context['headers']);

        $response->assertCreated()
            ->assertJsonPath('data.round_type', 'final');
        $this->assertDatabaseHas('interview_schedules', [
            'application_id' => $context['application']->id,
            'round_type' => 'final',
            'location' => 'Gurugram Office',
        ], 'tenant');
    }

    public function test_in_person_final_round_requires_a_location_even_when_round_two_is_on_hold(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.5,
            'result' => 'on_hold',
            'evaluated_at' => now(),
        ]);
        $payload = $this->technicalRoundPayload($context);
        $payload['round_type'] = 'final';
        $payload['meeting_type'] = 'in_person';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', $payload, $context['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['location']);
        $this->assertDatabaseCount('interview_schedules', 2, 'tenant');
    }

    public function test_final_round_remains_rejected_when_technical_round_is_failed(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 4.5,
            'result' => 'fail',
            'evaluated_at' => now(),
        ]);
        $payload = $this->technicalRoundPayload($context);
        $payload['round_type'] = 'final';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', $payload, $context['headers']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['round_type']);
        $this->assertDatabaseCount('interview_schedules', 2, 'tenant');
    }

    public function test_signed_technical_evaluation_submits_answers_and_passes_at_eight_point_six(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $this->travel(2)->hours();
        $writtenSchedule = InterviewSchedule::on('tenant')
            ->where('application_id', $context['application']->id)
            ->where('round_type', 'written')
            ->firstOrFail();
        $hrRatings = [3, 3, 3, 3, 2];
        $hrAnswers = EvaluationQuestion::on('tenant')
            ->where('round_type', 'hr')
            ->orderBy('display_order')
            ->get()
            ->values()
            ->map(fn (EvaluationQuestion $question, int $index): array => [
                'question_id' => $question->id,
                'rating' => $hrRatings[$index],
                'remarks' => "HR observation {$index}",
            ])
            ->all();

        $hrResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$writtenSchedule->id}/hr-evaluation",
                ['answers' => $hrAnswers],
                $context['headers']
            );
        $hrResponse->assertOk();

        $url = $this->signedTechnicalEvaluationUrl($context);

        $response = $this->postJson($url, [
            'answers' => $this->technicalAnswers($context, [3, 3, 3, 1, 1]),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.score', 8.6)
            ->assertJsonPath('data.status', 'pass')
            ->assertJsonPath('data.round.evaluator_name', 'Technical Evaluator')
            ->assertJsonPath('data.round.answers.0.question_text', 'Technical question 1');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'status' => 'completed',
            'round_status' => 'pass',
        ], 'tenant');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ], 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 10, 'tenant');
        Mail::assertQueued(HrRoundTwoSummaryMail::class, function (HrRoundTwoSummaryMail $mail) use ($context): bool {
            $rendered = $mail->render();

            return $mail->queue === 'emails'
                && $mail->hasTo('hr-evaluator@example.test')
                && count($mail->technicalAnswers) === 5
                && $mail->technicalAnswers[0]['question_text'] === 'Technical question 1'
                && $mail->technicalEvaluatorName === 'Technical Evaluator'
                && count($mail->hrAnswers) === 5
                && $mail->hrAnswers[0]['question_text'] === 'HR question 1'
                && $mail->hrEvaluatorName === $context['user']->name
                && str_contains($rendered, 'Technical Evaluation Details')
                && str_contains($rendered, 'HR Evaluation Details')
                && str_contains($rendered, 'HR question 1')
                && str_contains($rendered, 'HR observation 0')
                && str_contains($rendered, '&#9733;')
                && str_contains($rendered, '&#9734;');
        });
        Mail::assertNotQueued(CandidateRoundResultMail::class);
    }

    public function test_signed_technical_evaluation_marks_scores_between_seven_point_one_and_eight_point_five_on_hold(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $this->travel(2)->hours();

        $response = $this->postJson($this->signedTechnicalEvaluationUrl($context), [
            'answers' => $this->technicalAnswers($context, [1, 1, 2, 2, 2]),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.score', 7.1)
            ->assertJsonPath('data.status', 'on_hold');
        $this->assertDatabaseHas('interview_evaluations', [
            'interview_schedule_id' => $context['schedule']->id,
            'score' => 7.1,
            'result' => 'on_hold',
        ], 'tenant');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ], 'tenant');
        Mail::assertQueued(HrRoundTwoSummaryMail::class, function (HrRoundTwoSummaryMail $mail): bool {
            return collect($mail->roundHistorySummary)
                ->contains(fn (array $round): bool => $round['round_type'] === 'technical' && $round['result'] === 'on_hold')
                && str_contains($mail->render(), 'On Hold');
        });
        Mail::assertNotQueued(CandidateRoundResultMail::class);
    }

    public function test_signed_technical_evaluation_fails_below_seven_and_queues_candidate_email_immediately(): void
    {
        $this->freezeTime();
        Mail::fake();
        Queue::fake([SendTechnicalFailureEmail::class]);
        $context = $this->createTechnicalEvaluationContext();
        $this->travel(2)->hours();

        $response = $this->postJson($this->signedTechnicalEvaluationUrl($context), [
            'answers' => $this->technicalAnswers($context, [1, 1, 1, 2, 2]),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.score', 6.9)
            ->assertJsonPath('data.status', 'fail');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'rejected',
            'current_stage' => 'rejected',
        ], 'tenant');
        Queue::assertPushed(SendTechnicalFailureEmail::class, function (SendTechnicalFailureEmail $job) use ($context): bool {
            return $job->companyId === $context['company']->id
                && $job->scheduleId === $context['schedule']->id
                && $job->queue === 'emails'
                && $job->delay === null;
        });
        Mail::assertNotQueued(CandidateRoundResultMail::class);
        Mail::assertNotQueued(HrRoundTwoSummaryMail::class);

        $evaluation = InterviewEvaluation::on('tenant')
            ->where('interview_schedule_id', $context['schedule']->id)
            ->firstOrFail();
        $round = InterviewEvaluationRound::on('tenant')
            ->where('interview_evaluation_id', $evaluation->id)
            ->where('round_type', 'technical')
            ->firstOrFail();

        (new SendTechnicalFailureEmail(
            (int) $context['company']->id,
            (int) $context['schedule']->id,
            (int) $evaluation->id,
            (int) $round->id
        ))->handle();

        Mail::assertQueued(CandidateRejectionMail::class, function (CandidateRejectionMail $mail) use ($context): bool {
            $rendered = $mail->render();

            return $mail->hasTo($context['application']->email)
                && $mail->roundName === 'Technical Round 2'
                && $mail->roleTitle === 'Test Designation'
                && $mail->envelope()->subject === 'Update on your application for Test Designation at HR Test Company'
                && str_contains($rendered, 'Thank you very much for taking the time to interview with our team')
                && str_contains($rendered, 'Warm regards,');
        });
    }

    public function test_management_rejection_updates_candidate_and_queues_candidate_email(): void
    {
        $this->freezeTime();
        Queue::fake();
        Mail::fake();
        $context = $this->createEvaluationContext();

        foreach ([
            $context['schedule'],
            InterviewSchedule::on('tenant')->create([
                'interview_code' => 'INT-TECH-MANAGEMENT-REJECT',
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'round_type' => 'technical',
                'scheduled_at' => now(),
                'expires_at' => now()->addDay(),
                'status' => 'completed',
                'round_status' => 'pass',
            ]),
        ] as $schedule) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'score' => 8,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
        }

        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-MANAGEMENT-REJECT',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now(),
            'expires_at' => now()->addHours(48),
            'interviewer_id' => $context['user']->id,
            'interviewer_email' => $context['user']->email,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$managementSchedule->id}/management-evaluation",
                [
                    'decision' => 'reject',
                    'remarks' => 'The candidate did not meet the role requirements.',
                ],
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.decision', 'reject');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'rejected',
            'current_stage' => 'rejected',
        ], 'tenant');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $managementSchedule->id,
            'status' => 'completed',
            'round_status' => 'reject',
        ], 'tenant');
        $this->assertDatabaseHas('interview_evaluation_rounds', [
            'interview_evaluation_id' => InterviewEvaluation::on('tenant')
                ->where('interview_schedule_id', $managementSchedule->id)
                ->value('id'),
            'round_type' => 'management',
            'status' => 'fail',
            'remarks' => 'The candidate did not meet the role requirements.',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'management_rejection',
            'recipient' => $context['application']->email,
            'status' => 'queued',
        ], 'tenant');
        $reportEmail = DB::connection('tenant')->table('hiring_workflow_email_logs')
            ->where('application_id', $context['application']->id)
            ->where('event_type', 'management_evaluation_summary')
            ->first();
        $rejectionEmail = DB::connection('tenant')->table('hiring_workflow_email_logs')
            ->where('application_id', $context['application']->id)
            ->where('event_type', 'management_rejection')
            ->first();

        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'management_evaluation_summary',
            'recipient' => $context['user']->email,
            'status' => 'queued',
        ], 'tenant');
        Queue::assertPushed(SendHiringWorkflowEmail::class, function (SendHiringWorkflowEmail $job) use ($reportEmail): bool {
            return $job->emailLogId === (int) $reportEmail->id
                && $job->delay === null;
        });
        Queue::assertPushed(SendHiringWorkflowEmail::class, function (SendHiringWorkflowEmail $job) use ($rejectionEmail): bool {
            return $job->emailLogId === (int) $rejectionEmail->id
                && $job->delay === null;
        });

        (new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $rejectionEmail->id,
            (int) $context['application']->id,
            null
        ))->handle();

        Mail::assertSent(CandidateRejectionMail::class, function (CandidateRejectionMail $mail): bool {
            $rendered = $mail->render();

            return $mail->roundName === 'Management Round 3'
                && $mail->roleTitle === 'Test Designation'
                && $mail->envelope()->subject === 'Update on your application for Test Designation at HR Test Company'
                && str_contains($rendered, 'After careful consideration, we have decided to move forward with other candidates');
        });
    }

    public function test_management_awaited_decision_is_saved_without_rejecting_candidate(): void
    {
        $this->freezeTime();
        Queue::fake([SendHiringWorkflowEmail::class]);
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-MANAGEMENT-AWAITED',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'status' => 'completed',
            'round_status' => 'pass',
        ]);
        foreach ([$context['schedule'], $technicalSchedule] as $schedule) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
        }

        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-MANAGEMENT-AWAITED',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'interviewer_email' => $context['user']->email,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews/{$managementSchedule->id}/management-evaluation",
                [
                    'decision' => 'awaited',
                    'remarks' => 'Management review is awaited.',
                ],
                $context['headers']
            );

        $response->assertOk()
            ->assertJsonPath('data.decision', 'awaited')
            ->assertJsonPath('data.management_evaluation.decision', 'awaited');
        $this->assertDatabaseHas('interview_evaluations', [
            'interview_schedule_id' => $managementSchedule->id,
            'result' => 'awaited',
        ], 'tenant');
        $this->assertDatabaseHas('interview_evaluation_rounds', [
            'round_type' => 'management',
            'status' => 'awaited',
            'remarks' => 'Management review is awaited.',
        ], 'tenant');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $managementSchedule->id,
            'status' => 'completed',
            'round_status' => 'awaited',
        ], 'tenant');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ], 'tenant');
        $this->assertDatabaseMissing('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'management_rejection',
        ], 'tenant');

        $listResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews?round_type=final', $context['headers']);
        $listResponse->assertOk()
            ->assertJsonPath('data.0.rounds.final.round_status', 'awaited')
            ->assertJsonPath('data.0.rounds.final.management_loi_eligible', true)
            ->assertJsonPath('data.0.rounds.final.can_initiate_loi', true);
    }

    public function test_final_round_schedule_expires_twenty_four_hours_after_its_scheduled_time(): void
    {
        $this->freezeTime();
        Mail::fake();
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-FINAL-SCHEDULE',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addHours(24),
            'status' => 'completed',
            'round_status' => 'pass',
        ]);

        foreach ([$context['schedule'], $technicalSchedule] as $schedule) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
        }

        $scheduledAt = now()->addDays(3);
        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', [
                'application_id' => $context['application']->id,
                'branch_id' => 10,
                'round_type' => 'final',
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'duration_minutes' => 45,
                'interviewer_id' => $context['user']->id,
                'meeting_type' => 'online',
                'meeting_link' => 'https://meet.google.com/test-link',
            ], $context['headers']);

        $response->assertCreated();
        $this->assertDatabaseHas('interview_schedules', [
            'application_id' => $context['application']->id,
            'round_type' => 'final',
            'scheduled_at' => $scheduledAt->toDateTimeString(),
            'expires_at' => $scheduledAt->copy()->addHours(24)->toDateTimeString(),
        ], 'tenant');
    }

    public function test_final_round_invitation_sends_a_secure_management_evaluation_link(): void
    {
        $this->freezeTime();
        Mail::fake();
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-FINAL-LINK',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'status' => 'completed',
            'round_status' => 'pass',
        ]);

        foreach ([$context['schedule'], $technicalSchedule] as $schedule) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8,
                'result' => 'pass',
                'evaluated_at' => now(),
            ]);
        }

        $scheduledAt = now()->addMinute();
        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson('/api/company/hiring-process/interviews-store', [
                'application_id' => $context['application']->id,
                'branch_id' => 10,
                'round_type' => 'final',
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'duration_minutes' => 45,
                'interviewer_id' => $context['user']->id,
                'interviewer_name' => $context['user']->name,
                'meeting_type' => 'online',
                'meeting_link' => 'https://meet.google.com/test-link',
            ], $context['headers']);

        $response->assertCreated();
        $interviewerMail = null;
        Mail::assertQueued(InterviewerScheduleNotificationMail::class, function (InterviewerScheduleNotificationMail $mail) use (&$interviewerMail, $context): bool {
            $interviewerMail = $mail;
            $rendered = $mail->render();

            return $mail->hasTo($context['user']->email)
                && $mail->schedule->round_type === 'final'
                && $mail->evaluationUrl !== null
                && str_contains($rendered, 'Open Management Evaluation')
                && str_contains($rendered, 'Review the HR and Technical evaluations');
        });

        $this->assertNotNull($interviewerMail);
        for ($attempt = 0; $attempt < 11; $attempt++) {
            $this->get($interviewerMail->evaluationUrl)->assertOk();
        }

        $this->getJson((string) parse_url($interviewerMail->evaluationUrl, PHP_URL_PATH))
            ->assertForbidden();
        $this->getJson($interviewerMail->evaluationUrl)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);

        $this->travelTo($scheduledAt);
        $this->getJson($interviewerMail->evaluationUrl)
            ->assertOk()
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.hr_evaluation.result', 'pass')
            ->assertJsonPath('data.technical_evaluation.result', 'pass');

        $this->postJson($interviewerMail->evaluationUrl, [
            'decision' => 'pass',
            'remarks' => 'The candidate meets the management requirements.',
        ])->assertOk()
            ->assertJsonPath('data.decision', 'pass');

        $this->assertDatabaseHas('interview_schedules', [
            'application_id' => $context['application']->id,
            'round_type' => 'final',
            'status' => 'completed',
            'round_status' => 'pass',
        ], 'tenant');
        $this->assertDatabaseHas('interview_evaluation_rounds', [
            'round_type' => 'management',
            'status' => 'pass',
            'remarks' => 'The candidate meets the management requirements.',
            'evaluator_id' => $context['user']->id,
        ], 'tenant');
    }

    public function test_signed_management_evaluation_can_be_submitted_as_awaited_when_technical_round_is_on_hold(): void
    {
        $this->freezeTime();
        Mail::fake();
        $context = $this->createEvaluationContext();
        $technicalSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-MANAGEMENT-HOLD',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'status' => 'completed',
            'round_status' => 'pending',
        ]);
        $managementSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-MANAGEMENT-HOLD',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'attempt_number' => 1,
            'scheduled_at' => now(),
            'expires_at' => now()->addDay(),
            'interviewer_id' => $context['user']->id,
            'interviewer_name' => $context['user']->name,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        foreach ([
            [$context['schedule'], 'pass'],
            [$technicalSchedule, 'on_hold'],
        ] as [$schedule, $result]) {
            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 10,
                'interviewer_id' => $context['user']->id,
                'score' => 8.0,
                'result' => $result,
                'evaluated_at' => now(),
            ]);
        }

        $reference = app(InterviewScheduleService::class)->createManagementEvaluationReference(
            (int) $context['company']->id,
            (int) $managementSchedule->id,
            (int) $managementSchedule->attempt_number
        );
        $evaluationUrl = URL::temporarySignedRoute(
            'api.interviews.management-evaluations',
            now()->addDay(),
            ['reference' => $reference]
        );

        $response = $this->getJson($evaluationUrl);
        $response->assertOk()
            ->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.eligibility_message', null)
            ->assertJsonPath('data.technical_evaluation.result', 'on_hold');

        $submissionResponse = $this->postJson($evaluationUrl, [
            'decision' => 'awaited',
            'remarks' => 'Management review is awaited after the technical round was placed on hold.',
        ]);
        $submissionResponse->assertOk()
            ->assertJsonPath('data.decision', 'awaited')
            ->assertJsonPath('data.management_evaluation.decision', 'awaited');
        $this->assertDatabaseHas('interview_evaluation_rounds', [
            'round_type' => 'management',
            'status' => 'awaited',
            'remarks' => 'Management review is awaited after the technical round was placed on hold.',
        ], 'tenant');
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $managementSchedule->id,
            'status' => 'completed',
            'round_status' => 'awaited',
        ], 'tenant');
        $this->assertDatabaseHas('job_applications', [
            'id' => $context['application']->id,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ], 'tenant');
    }

    public function test_admin_approval_email_renders_separate_accept_and_reject_links(): void
    {
        $reviewUrl = 'https://crm.example.test/hiring-approval/action?token=secure';
        $html = view('emails.hiring.admin-approval-request', [
            'companyName' => 'Maxus',
            'companyLogoUrl' => null,
            'application' => (object) [
                'full_name' => 'Test Candidate',
                'email' => 'candidate@example.test',
                'phone' => '1234567890',
                'designation' => null,
                'department' => null,
                'branch' => null,
                'total_experience_years' => 2,
                'expected_ctc' => 600000,
            ],
            'approval' => (object) [
                'proposed_ctc' => 600000,
                'currency' => 'INR',
                'proposed_joining_date' => now(),
                'requester_name' => 'HR',
                'requested_at' => now(),
                'management_remarks' => 'Recommended.',
                'request_remarks' => null,
                'compensation_details' => null,
            ],
            'evaluationReport' => [
                'candidate' => ['resume_url' => null],
                'hr' => [],
                'technical' => [],
                'management' => [],
            ],
            'approveUrl' => $reviewUrl.'&decision=approve',
            'rejectUrl' => $reviewUrl.'&decision=reject',
        ])->render();

        $decodedHtml = html_entity_decode($html);
        $this->assertStringContainsString('href="'.$reviewUrl.'&decision=approve"', $decodedHtml);
        $this->assertStringContainsString('href="'.$reviewUrl.'&decision=reject"', $decodedHtml);
    }

    public function test_authenticated_users_cannot_bypass_the_signed_technical_evaluation_link(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $url = $this->signedTechnicalEvaluationUrl($context);
        $path = (string) parse_url($url, PHP_URL_PATH);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                $path,
                ['answers' => $this->technicalAnswers($context, [3, 3, 3, 3, 3])]
            );

        $response->assertForbidden();
        $this->assertDatabaseCount('interview_evaluations', 1, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    public function test_technical_evaluation_cannot_be_submitted_twice(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $url = $this->signedTechnicalEvaluationUrl($context);
        $answers = $this->technicalAnswers($context, [3, 3, 3, 3, 3]);

        $this->postJson($url, ['answers' => $answers])->assertOk();
        $retryResponse = $this->postJson($url, ['answers' => $answers]);

        $retryResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['evaluation']);
        $this->assertDatabaseCount('interview_evaluation_answers', 5, 'tenant');
    }

    public function test_signed_technical_evaluation_link_returns_404_for_a_schedule_in_a_different_branch(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $context['schedule']->update(['branch_id' => 11]);

        $response = $this->getJson($this->signedTechnicalEvaluationUrl($context));

        $response->assertNotFound();
    }

    public function test_signed_technical_evaluation_link_is_blocked_if_hr_round_is_no_longer_passed(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $writtenScheduleId = InterviewSchedule::on('tenant')
            ->where('application_id', $context['application']->id)
            ->where('round_type', 'written')
            ->value('id');
        InterviewEvaluation::on('tenant')
            ->where('interview_schedule_id', $writtenScheduleId)
            ->update(['result' => 'fail']);

        $response = $this->getJson($this->signedTechnicalEvaluationUrl($context));

        $response->assertNotFound();
    }

    public function test_technical_round_allows_two_reschedules_and_invalidates_the_old_link(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $staleUrl = $this->signedTechnicalEvaluationUrl($context);
        $rescheduleUrl = "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}";

        foreach ([2, 3] as $attempt) {
            $scheduledAt = now()->addDays($attempt);
            $response = $this->actingAs($context['user'], 'sanctum')
                ->postJson($rescheduleUrl, [
                    'scheduled_at' => $scheduledAt->toDateTimeString(),
                    'reschedule_reason' => "Reschedule attempt {$attempt}",
                ], $context['headers']);

            $response->assertOk()
                ->assertJsonPath('data.attempt_number', $attempt);
            $this->assertDatabaseHas('interview_schedules', [
                'id' => $context['schedule']->id,
                'expires_at' => $scheduledAt->copy()->addHours(24)->format('Y-m-d H:i:s'),
            ], 'tenant');
        }

        $staleLinkMessage = 'This evaluation link was replaced when the interview was rescheduled. Use the latest interviewer email or refresh the Interviews list to open the current evaluation.';
        $this->getJson($staleUrl)
            ->assertForbidden()
            ->assertJsonPath('message', $staleLinkMessage);
        $this->get($staleUrl)
            ->assertForbidden()
            ->assertSeeText($staleLinkMessage);

        $thirdRescheduleResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson($rescheduleUrl, [
                'scheduled_at' => now()->addDays(4)->toDateTimeString(),
                'reschedule_reason' => 'Third reschedule attempt',
            ], $context['headers']);

        $thirdRescheduleResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'attempt_number' => 3,
        ], 'tenant');
        $listResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);
        $listResponse->assertOk()
            ->assertJsonFragment([
                'id' => $context['schedule']->id,
                'can_reschedule' => false,
                'reschedule_count' => 2,
            ]);
    }

    public function test_rescheduled_technical_evaluation_links_open_the_current_attempt(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $rescheduleUrl = "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}";

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson($rescheduleUrl, [
                'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                'reschedule_reason' => 'Interviewer unavailable',
            ], $context['headers']);

        $response->assertOk()
            ->assertJsonPath('data.attempt_number', 2);

        $listResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);
        $listResponse->assertOk();
        $candidate = collect($listResponse->json('data'))
            ->firstWhere('application_id', $context['application']->id);
        $rescheduledSchedule = $candidate['rounds']['technical'];
        $this->assertIsArray($rescheduledSchedule);
        $this->assertSame($context['schedule']->id, $rescheduledSchedule['id']);
        $this->assertSame(2, $rescheduledSchedule['attempt_number']);
        $this->getJson($rescheduledSchedule['technical_evaluation_url'])->assertOk();

        $emailEvaluationUrl = null;
        Mail::assertQueued(InterviewerScheduleNotificationMail::class, function (InterviewerScheduleNotificationMail $mail) use ($context, &$emailEvaluationUrl): bool {
            if ($mail->isRescheduled && $mail->hasTo($context['user']->email)) {
                $emailEvaluationUrl = $mail->evaluationUrl;

                return true;
            }

            return false;
        });
        $this->assertNotNull($emailEvaluationUrl);
        $this->getJson($emailEvaluationUrl)->assertOk();
    }

    public function test_in_person_interview_reschedule_requires_a_location(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                    'meeting_type' => 'in_person',
                    'reschedule_reason' => 'Interviewer unavailable',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['location']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'attempt_number' => 1,
        ], 'tenant');
    }

    public function test_online_interview_reschedule_requires_a_meeting_link(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                    'meeting_type' => 'online',
                    'reschedule_reason' => 'Interviewer unavailable',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['meeting_link']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'attempt_number' => 1,
        ], 'tenant');
    }

    public function test_submitted_technical_evaluation_cannot_be_rescheduled(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.6,
            'result' => 'pass',
            'evaluated_at' => now(),
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                    'reschedule_reason' => 'Candidate requested a later interview.',
                ],
                $context['headers']
            );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'attempt_number' => 1,
            'status' => 'scheduled',
        ], 'tenant');
        $listResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);
        $listResponse->assertOk()
            ->assertJsonFragment([
                'id' => $context['schedule']->id,
                'can_reschedule' => false,
            ]);
        $dossierResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/dossier/{$context['application']->id}",
                $context['headers']
            );
        $dossierResponse->assertOk()
            ->assertJsonPath('data.rounds.technical.can_reschedule', false);
    }

    public function test_rescheduling_emails_both_parties_with_reason_and_preserves_schedule_instructions(): void
    {
        Mail::fake();
        $context = $this->createTechnicalEvaluationContext();
        $context['schedule']->update(['remarks' => 'Please bring portfolio samples.']);
        $reason = 'The interviewer is unavailable at the original time.';

        $response = $this->actingAs($context['user'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/interviews-reschedule/{$context['schedule']->id}",
                [
                    'scheduled_at' => now()->addDays(2)->toDateTimeString(),
                    'reschedule_reason' => $reason,
                ],
                $context['headers']
            );

        $response->assertOk();
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $context['schedule']->id,
            'remarks' => 'Please bring portfolio samples.',
        ], 'tenant');
        Mail::assertQueued(CandidateInterviewScheduleInvitationMail::class, function (CandidateInterviewScheduleInvitationMail $mail) use ($reason): bool {
            return $mail->hasTo('candidate@example.test')
                && $mail->rescheduleReason === $reason
                && str_contains($mail->render(), 'Reschedule Reason:')
                && str_contains($mail->render(), $reason)
                && str_contains($mail->render(), 'Please bring portfolio samples.');
        });
        Mail::assertQueued(InterviewerScheduleNotificationMail::class, function (InterviewerScheduleNotificationMail $mail) use ($context, $reason): bool {
            return $mail->hasTo($context['user']->email)
                && $mail->rescheduleReason === $reason
                && str_contains($mail->render(), 'Reschedule Reason:')
                && str_contains($mail->render(), $reason)
                && str_contains($mail->render(), 'Please bring portfolio samples.');
        });
    }

    public function test_final_round_can_be_rescheduled_only_twice_and_is_disabled_in_the_list(): void
    {
        Mail::fake();
        $context = $this->createEvaluationContext();
        $schedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-FINAL-001',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'final',
            'scheduled_at' => now()->addDay(),
            'expires_at' => now()->addDays(3),
            'duration_minutes' => 45,
            'interviewer_id' => $context['user']->id,
            'interviewer_name' => $context['user']->name,
            'interviewer_email' => $context['user']->email,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);
        $rescheduleUrl = "/api/company/hiring-process/interviews-reschedule/{$schedule->id}";

        foreach ([2, 3] as $attempt) {
            $scheduledAt = now()->addDays($attempt);
            $response = $this->actingAs($context['user'], 'sanctum')
                ->postJson($rescheduleUrl, [
                    'scheduled_at' => $scheduledAt->toDateTimeString(),
                    'reschedule_reason' => "Final reschedule attempt {$attempt}",
                ], $context['headers']);

            $response->assertOk()
                ->assertJsonPath('data.attempt_number', $attempt);
            $this->assertDatabaseHas('interview_schedules', [
                'id' => $schedule->id,
                'expires_at' => $scheduledAt->copy()->addHours(24)->format('Y-m-d H:i:s'),
            ], 'tenant');
        }

        $listResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/interviews', $context['headers']);
        $listResponse->assertOk()
            ->assertJsonFragment([
                'id' => $schedule->id,
                'can_reschedule' => false,
                'reschedule_count' => 2,
            ]);
        $dossierResponse = $this->actingAs($context['user'], 'sanctum')
            ->getJson(
                "/api/company/hiring-process/interviews/dossier/{$context['application']->id}",
                $context['headers']
            );
        $dossierResponse->assertOk()
            ->assertJsonPath('data.rounds.final.can_reschedule', false)
            ->assertJsonPath('data.rounds.final.reschedule_count', 2);

        $thirdRescheduleResponse = $this->actingAs($context['user'], 'sanctum')
            ->postJson($rescheduleUrl, [
                'scheduled_at' => now()->addDays(4)->toDateTimeString(),
                'reschedule_reason' => 'A third reschedule is not allowed.',
            ], $context['headers']);

        $thirdRescheduleResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['interview_schedule_id']);
        $this->assertDatabaseHas('interview_schedules', [
            'id' => $schedule->id,
            'attempt_number' => 3,
        ], 'tenant');
    }

    public function test_signed_technical_evaluation_requires_a_rating_for_each_question(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $answers = $this->technicalAnswers($context, [3, 3, 3, 3, 3]);
        unset($answers[2]['rating']);

        $response = $this->postJson($this->signedTechnicalEvaluationUrl($context), [
            'answers' => $answers,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.2.rating']);
        $this->assertDatabaseCount('interview_evaluations', 1, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    public function test_signed_technical_evaluation_requires_remarks_for_each_question(): void
    {
        $context = $this->createTechnicalEvaluationContext();
        $answers = $this->technicalAnswers($context, [3, 3, 3, 3, 3]);
        $answers[2]['remarks'] = '   ';

        $response = $this->postJson($this->signedTechnicalEvaluationUrl($context), [
            'answers' => $answers,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['answers.2.remarks'])
            ->assertSeeText('The answers.2.remarks field is required.');
        $this->assertDatabaseCount('interview_evaluations', 1, 'tenant');
        $this->assertDatabaseCount('interview_evaluation_answers', 0, 'tenant');
    }

    /**
     * @return array{company: Company, user: User, application: JobApplication, schedule: InterviewSchedule, headers: array<string, string>}
     */
    private function createEvaluationContext(): array
    {
        config([
            'database.connections.tenant.driver' => 'sqlite',
            'database.connections.tenant.database' => ':memory:',
        ]);
        DB::purge('tenant');

        $landlordConnection = config('multitenancy.landlord_database_connection_name');

        Schema::connection($landlordConnection)->dropIfExists('company_user_access');
        Schema::connection($landlordConnection)->dropIfExists('users');
        Schema::connection($landlordConnection)->dropIfExists('companies');
        Schema::connection('landlord')->dropIfExists('designations');
        Schema::connection($landlordConnection)->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('user_type');
            $table->string('status');
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection($landlordConnection)->create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('status');
            $table->string('database');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection($landlordConnection)->create('company_user_access', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->string('status');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('landlord')->create('designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('name');
        });

        $company = Company::create([
            'name' => 'HR Test Company',
            'code' => 'HR-TEST',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        DB::connection('landlord')->table('designations')->insert([
            'id' => 1,
            'company_id' => $company->id,
            'name' => 'Test Designation',
        ]);
        $company->makeCurrent();

        $this->createTenantSchema();

        $user = User::create([
            'name' => 'HR Evaluator',
            'email' => 'hr-evaluator@example.test',
            'password' => 'password',
            'user_type' => 'Super Admin',
            'status' => 'active',
        ]);
        $application = JobApplication::on('tenant')->create([
            'application_code' => 'APP-HR-001',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'candidate@example.test',
            'phone' => '1234567890',
            'company_id' => $company->id,
            'branch_id' => 10,
            'designation_id' => 1,
            'application_status' => 'interview',
            'current_stage' => 'interview',
        ]);
        $schedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-HR-001',
            'application_id' => $application->id,
            'company_id' => $company->id,
            'branch_id' => 10,
            'round_type' => 'written',
            'attempt_number' => 1,
            'scheduled_at' => now(),
            'expires_at' => now()->addHours(48),
            'duration_minutes' => null,
            'interviewer_id' => null,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        for ($index = 1; $index <= 5; $index++) {
            EvaluationQuestion::on('tenant')->create([
                'round_type' => 'hr',
                'question_code' => "HR-0{$index}",
                'question_text' => "HR question {$index}",
                'display_order' => $index,
                'is_active' => true,
            ]);
        }

        return [
            'company' => $company,
            'user' => $user,
            'application' => $application,
            'schedule' => $schedule,
            'headers' => [
                'X-Company-Id' => (string) $company->id,
                'Accept' => 'application/json',
            ],
        ];
    }

    private function addLoiEmailApprovalColumns(): void
    {
        Schema::connection('tenant')->table('hiring_approvals', function (Blueprint $table): void {
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('proposed_ctc', 12, 2)->nullable();
            $table->string('currency')->nullable();
            $table->date('proposed_joining_date')->nullable();
            $table->string('approval_token')->nullable();
            $table->dateTime('approval_token_expires_at')->nullable();
            $table->unsignedBigInteger('pending_application_key')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('requester_name')->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->text('management_remarks')->nullable();
            $table->text('request_remarks')->nullable();
            $table->text('compensation_details')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->text('approval_remarks')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('rejected_by_name')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_remarks')->nullable();
            $table->decimal('approved_ctc', 12, 2)->nullable();
            $table->date('approved_joining_date')->nullable();
            $table->text('remarks')->nullable();
        });
    }

    private function createTenantSchema(): void
    {
        Schema::connection('tenant')->create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('application_code')->unique();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email');
            $table->string('phone');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->string('application_status')->default('submitted');
            $table->string('current_stage')->default('screening');
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection('tenant')->create('job_application_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('job_application_id');
            $table->string('document_type');
            $table->string('original_name');
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedBigInteger('source_document_id')->nullable();
            $table->string('source_system')->nullable();
            $table->string('verification_status')->default('not_required');
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->text('verification_remarks')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('interview_code')->unique();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('round_type');
            $table->unsignedSmallInteger('attempt_number')->default(1);
            $table->dateTime('scheduled_at');
            $table->dateTime('expires_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedBigInteger('interviewer_id')->nullable();
            $table->string('interviewer_name')->nullable();
            $table->string('interviewer_email')->nullable();
            $table->string('meeting_type')->nullable();
            $table->string('meeting_link')->nullable();
            $table->string('location')->nullable();
            $table->string('status')->default('scheduled');
            $table->string('round_status')->default('pending');
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('assessment_file_name')->nullable();
            $table->string('assessment_file_path')->nullable();
            $table->string('assessment_file_mime_type')->nullable();
            $table->unsignedBigInteger('assessment_file_size')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('interview_schedule_id');
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('interviewer_id')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('result');
            $table->text('feedback')->nullable();
            $table->dateTime('evaluated_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('evaluation_questions', function (Blueprint $table): void {
            $table->id();
            $table->string('round_type');
            $table->string('question_code')->unique();
            $table->text('question_text');
            $table->unsignedTinyInteger('max_rating')->default(5);
            $table->unsignedTinyInteger('display_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluation_rounds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('interview_evaluation_id');
            $table->string('round_type');
            $table->unsignedBigInteger('evaluator_id')->nullable();
            $table->string('evaluator_name')->nullable();
            $table->unsignedTinyInteger('total_rating')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('status')->default('pending');
            $table->text('remarks')->nullable();
            $table->text('candidate_suitability')->nullable();
            $table->text('strengths')->nullable();
            $table->text('concerns')->nullable();
            $table->text('salary_recommendation')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('candidate_failure_notified_at')->nullable();
            $table->timestamps();
            $table->unique(['interview_evaluation_id', 'round_type']);
        });
        Schema::connection('tenant')->create('interview_evaluation_answers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('evaluation_round_id');
            $table->unsignedBigInteger('question_id');
            $table->text('question_text');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('answer')->nullable();
            $table->timestamps();
            $table->unique(['evaluation_round_id', 'question_id']);
        });
        Schema::connection('tenant')->create('interview_round_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('interview_schedule_id')->nullable();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('action');
            $table->string('old_stage')->nullable();
            $table->string('new_stage')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::connection('tenant')->create('hiring_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->string('status')->default('pending');
            $table->timestamps();
        });
        Schema::connection('tenant')->create('hiring_workflow_email_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('hiring_approval_id')->nullable();
            $table->string('event_type');
            $table->string('recipient');
            $table->string('notification_key')->unique();
            $table->string('status')->default('queued');
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('branch_user_access', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('status');
        });
        Schema::connection('tenant')->create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('city')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
    }

    /**
     * @param  array{user: User, application: JobApplication}  $context
     * @return array<string, mixed>
     */
    private function technicalRoundPayload(array $context): array
    {
        return [
            'application_id' => $context['application']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'duration_minutes' => 45,
            'interviewer_id' => $context['user']->id,
            'interviewer_name' => $context['user']->name,
            'interviewer_email' => $context['user']->email,
            'meeting_type' => 'online',
            'meeting_link' => 'https://meet.google.com/test-link',
        ];
    }

    /**
     * @return array{company: Company, user: User, application: JobApplication, schedule: InterviewSchedule, headers: array<string, string>}
     */
    private function createTechnicalEvaluationContext(): array
    {
        $context = $this->createEvaluationContext();
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $context['schedule']->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'interviewer_id' => $context['user']->id,
            'score' => 8.8,
            'result' => 'pass',
            'evaluated_at' => now(),
        ]);
        $schedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'INT-TECH-001',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 10,
            'round_type' => 'technical',
            'attempt_number' => 1,
            'scheduled_at' => now()->addHour(),
            'expires_at' => now()->addHours(24),
            'duration_minutes' => 45,
            'interviewer_id' => $context['user']->id,
            'interviewer_name' => 'Technical Evaluator',
            'interviewer_email' => $context['user']->email,
            'status' => 'scheduled',
            'round_status' => 'pending',
        ]);

        for ($index = 1; $index <= 5; $index++) {
            EvaluationQuestion::on('tenant')->create([
                'round_type' => 'technical',
                'question_code' => sprintf('TECH-%02d', $index),
                'question_text' => "Technical question {$index}",
                'display_order' => $index,
                'is_active' => true,
            ]);
        }

        return array_merge($context, ['schedule' => $schedule]);
    }

    /**
     * @param  array{company: Company, schedule: InterviewSchedule}  $context
     */
    private function signedTechnicalEvaluationUrl(array $context): string
    {
        $reference = app(InterviewScheduleService::class)->createTechnicalEvaluationReference(
            (int) $context['company']->id,
            (int) $context['schedule']->id,
            (int) $context['schedule']->attempt_number
        );

        return URL::temporarySignedRoute(
            'api.interviews.technical-evaluations.show',
            $context['schedule']->expires_at,
            [
                'reference' => $reference,
            ]
        );
    }

    /**
     * @param  array{schedule: InterviewSchedule}  $context
     * @param  list<int>  $ratings
     * @return list<array{question_id: int, rating: int, remarks: string}>
     */
    private function technicalAnswers(array $context, array $ratings): array
    {
        return EvaluationQuestion::on('tenant')
            ->where('round_type', 'technical')
            ->orderBy('display_order')
            ->get()
            ->values()
            ->map(fn (EvaluationQuestion $question, int $index): array => [
                'question_id' => $question->id,
                'rating' => $ratings[$index],
                'remarks' => "Technical observation {$index}",
            ])
            ->all();
    }
}
