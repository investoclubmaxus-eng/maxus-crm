<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Jobs\SendHiringWorkflowEmail;
use App\Mail\CompanyRealEstate\BgvWorkflowMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Models\BgvCase;
use App\Models\BgvCheck;
use App\Models\BgvStatusHistory;
use App\Models\CandidateLoiDocument;
use App\Models\CandidateLoiSubmission;
use App\Models\Company;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\InterviewEvaluation;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CompanyRealEstate\CandidateIdentityOcrProofService;
use App\Services\CompanyRealEstate\LocalIdentityOcrService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CandidateOnboardingSubmissionTest extends TestCase
{
    public function test_candidate_can_open_the_signed_form_and_the_visit_is_recorded(): void
    {
        $context = $this->createCandidateOffer();

        $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv?bgv_status=pending', [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.pending', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', null)
            ->assertJsonPath('data.0.loi_status', 'approved')
            ->assertJsonPath('data.0.document_submission_status', null)
            ->assertJsonPath('data.0.bgv_status', 'pending');

        $response = $this->get($context['url']);

        $response->assertOk()
            ->assertSee('MAXUS')
            ->assertSee('Powering Performance. Managing Growth.')
            ->assertSee('margin: 0; padding: 34px 25px 30px', false)
            ->assertSee('border-radius: 16px 16px 0 0', false)
            ->assertDontSee('Candidate and approved offer')
            ->assertDontSee('Test Candidate')
            ->assertDontSee('candidate@example.test')
            ->assertDontSee('Application code')
            ->assertDontSee('APP-LOI-001')
            ->assertDontSee('Test Branch')
            ->assertDontSee('Test Department')
            ->assertDontSee('Test Designation')
            ->assertDontSee('₹850,000.00')
            ->assertDontSee('Identity verification and consent')
            ->assertDontSee('Current identity status')
            ->assertDontSee('Last Aadhaar scan')
            ->assertDontSee('Last PAN scan')
            ->assertSee('Name as on Aadhaar')
            ->assertSee('Aadhaar number (masked)')
            ->assertSee('Name as on PAN')
            ->assertSee('PAN number')
            ->assertSee('grid-template-columns: repeat(3, minmax(0, 1fr))', false)
            ->assertSee('Bank statement document set')
            ->assertSee('Single combined bank statement PDF')
            ->assertSee('PDF password (if protected)')
            ->assertSee('bank-statement-grid', false)
            ->assertSee('candidate-validation-errors', false)
            ->assertSee('candidate-onboarding-', false)
            ->assertSee('name="bank_statement_pdf_password"', false)
            ->assertSee('toggle-bank-statement-password', false)
            ->assertSee('aria-label="Show PDF password"', false)
            ->assertSee('name="aadhaar_name"', false)
            ->assertSee('name="aadhaar_last_four"', false)
            ->assertSee('aadhaar-scan-badge', false)
            ->assertSee('pan-scan-badge', false)
            ->assertSee('Privacy notice and consent')
            ->assertSee('Scan results are not official identity verification')
            ->assertDontSee('bank_statement_coverage_confirmed', false)
            ->assertDontSee('I confirm that the uploaded statements cover the three months shown above.')
            ->assertSee('data-aadhaar-ocr-url', false)
            ->assertSee('data-pan-ocr-url', false)
            ->assertDontSee('Statement for ');

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();

        $this->assertNotNull($submission->opened_at);
        $this->assertNull($submission->submitted_at);
        $this->assertSame(0, BgvCase::on('tenant')->count());

        $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.pending', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.document_submission_status', null)
            ->assertJsonPath('data.0.bgv_status', 'pending');
    }

    public function test_bgv_pan_review_requires_careful_confirmation(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification",
                [
                    'status' => 'verified',
                    'remarks' => 'PAN details reviewed.',
                ],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.carefully_reviewed.0',
                'Confirm that you carefully reviewed the PAN document and its details.'
            );

        $this->assertSame('pending', $panDocument->fresh()->verification_status);
        $this->assertNull($panDocument->fresh()->carefully_reviewed);
        $this->assertNull($panDocument->fresh()->reviewed_by);
    }

    public function test_candidate_upload_link_expires_48_hours_after_loi_sent_at(): void
    {
        $this->travelTo('2026-12-08 15:06:00');
        $context = $this->createCandidateOffer();
        $expiresAt = $context['approval']->loi_sent_at->copy()->addHours(48);

        $this->get($context['url'])
            ->assertOk()
            ->assertSee($expiresAt->format('d M Y, h:i A'));

        $this->assertSame(
            $expiresAt->timestamp,
            $context['approval']->fresh()->document_upload_token_expires_at->timestamp
        );

        $this->travelTo($expiresAt);
        config(['app.debug' => true]);

        $this->get($context['url'])
            ->assertStatus(410)
            ->assertViewIs('candidate-onboarding-link-expired')
            ->assertSee('email-header', false)
            ->assertSee('email-container', false)
            ->assertSee('email-footer', false)
            ->assertSee('The candidate document upload link has expired.')
            ->assertSee($expiresAt->format('d M Y, h:i A'))
            ->assertDontSee('role="dialog"', false)
            ->assertDontSee('View Details')
            ->assertDontSee('Symfony\\Component\\HttpKernel\\Exception\\HttpException');

        $this->postJson($context['ocr_url'], [
            'identity_document' => UploadedFile::fake()->create('aadhaar.pdf', 100, 'application/pdf'),
        ])
            ->assertStatus(410)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'candidate_upload_link_expired')
            ->assertJsonPath('message', 'The candidate document upload link has expired.');
    }

    public function test_expired_signed_candidate_onboarding_url_renders_email_template_popup(): void
    {
        $this->travelTo('2026-12-08 15:06:00');
        $context = $this->createCandidateOffer();
        $signedExpiresAt = now()->addHours(48);
        $expiredSignedUrl = URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $signedExpiresAt,
            [
                'company' => $context['company']->id,
                'approval' => $context['approval']->id,
                'token' => str_repeat('a', 64),
            ]
        );

        $this->travelTo($signedExpiresAt->copy()->addMinute());
        config(['app.debug' => true]);

        $this->get($expiredSignedUrl)
            ->assertStatus(410)
            ->assertViewIs('candidate-onboarding-link-expired')
            ->assertSee('The candidate document upload link has expired.')
            ->assertSee($signedExpiresAt->format('d M Y, h:i A'))
            ->assertDontSee('role="dialog"', false)
            ->assertDontSee('InvalidSignatureException');

        $tamperedUrl = preg_replace('/signature=[^&]+/', 'signature=tampered', $expiredSignedUrl);
        $this->get((string) $tamperedUrl)->assertForbidden();
    }

    public function test_candidate_offer_email_link_expires_48_hours_after_send_time(): void
    {
        $this->travelTo('2026-12-08 15:06:00');
        $context = $this->createCandidateOffer();
        $token = str_repeat('b', 64);
        $context['approval']->update([
            'document_upload_token_hash' => hash('sha256', $token),
            'document_upload_token_expires_at' => now()->addDays(7),
            'loi_sent_at' => null,
        ]);
        $queuedUploadUrl = URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $context['approval']->document_upload_token_expires_at,
            [
                'company' => $context['company']->id,
                'approval' => $context['approval']->id,
                'token' => $token,
            ]
        );
        $emailLog = HiringWorkflowEmailLog::on('tenant')->create([
            'application_id' => $context['application']->id,
            'hiring_approval_id' => $context['approval']->id,
            'event_type' => 'candidate_offer',
            'recipient' => 'candidate@example.test',
            'notification_key' => 'candidate_offer:'.$context['approval']->id,
            'status' => 'queued',
            'queued_at' => now(),
            'metadata' => [
                'upload_url_encrypted' => Crypt::encryptString($queuedUploadUrl),
                'required_documents' => ['Aadhaar document', 'PAN document'],
                'submission_deadline_hours' => 48,
                'hr_contact_email' => 'hr@example.test',
            ],
        ]);
        Mail::fake();

        $this->travelTo('2026-12-09 15:06:00');
        $loiSentAt = now();
        $expiresAt = $loiSentAt->copy()->addHours(48);

        (new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $emailLog->id,
            (int) $context['application']->id,
            (int) $context['approval']->id
        ))->handle();

        $approval = $context['approval']->fresh();
        $this->assertSame($loiSentAt->timestamp, $approval->loi_sent_at->timestamp);
        $this->assertSame($expiresAt->timestamp, $approval->document_upload_token_expires_at->timestamp);
        Mail::assertSent(CandidateLoiAndDocumentRequestMail::class, function (
            CandidateLoiAndDocumentRequestMail $mail
        ) use ($expiresAt): bool {
            $queryString = parse_url((string) $mail->uploadUrl, PHP_URL_QUERY);
            parse_str(is_string($queryString) ? $queryString : '', $query);
            $rendered = $mail->render();

            return (int) ($query['expires'] ?? 0) === $expiresAt->timestamp
                && str_contains($rendered, 'within 48 hours')
                && str_contains($rendered, $expiresAt->format('d M Y, h:i A'));
        });
    }

    public function test_candidate_form_hides_branch_when_no_branch_is_available(): void
    {
        $context = $this->createCandidateOffer();
        DB::connection('tenant')->table('branches')->delete();

        $this->get($context['url'])
            ->assertOk()
            ->assertDontSee('Branch');
    }

    public function test_candidate_form_omits_previous_employer_offer_for_zero_experience(): void
    {
        $context = $this->createCandidateOffer();
        $context['application']->update(['total_experience_years' => 0]);

        $this->get($context['url'])
            ->assertOk()
            ->assertDontSee('Previous employer offer letter');
    }

    public function test_signed_aadhaar_scan_returns_only_masked_identity_details(): void
    {
        $context = $this->createCandidateOffer();
        $document = UploadedFile::fake()->create('aadhaar.pdf', 100, 'application/pdf');
        $this->mock(LocalIdentityOcrService::class)
            ->shouldReceive('extractAadhaar')
            ->once()
            ->andReturn([
                'name' => 'Test Candidate',
                'last_four' => '1234',
                'confidence' => 91.25,
            ]);

        $response = $this->post($context['ocr_url'], [
            'identity_document' => $document,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Test Candidate')
            ->assertJsonPath('data.last_four', '1234')
            ->assertJsonPath('data.masked_number', 'XXXX XXXX 1234')
            ->assertJsonPath('data.status', 'extracted');
        $this->assertStringNotContainsString('987654321012', $response->getContent());

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('extracted', $submission->aadhaar_ocr_status);
        $this->assertSame('91.25', $submission->aadhaar_ocr_confidence);
    }

    public function test_signed_pan_scan_returns_extracted_identity_details_and_ocr_status(): void
    {
        $context = $this->createCandidateOffer();
        $document = UploadedFile::fake()->create('pan.pdf', 100, 'application/pdf');
        $this->mock(LocalIdentityOcrService::class)
            ->shouldReceive('extractPan')
            ->once()
            ->andReturn([
                'name' => 'Test Candidate',
                'number' => 'ABCDE1234F',
                'confidence' => 93.75,
            ]);

        $response = $this->post($context['pan_ocr_url'], [
            'pan_document' => $document,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Test Candidate')
            ->assertJsonPath('data.number', 'ABCDE1234F')
            ->assertJsonPath('data.status', 'extracted');

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('extracted', $submission->pan_ocr_status);
        $this->assertSame('93.75', $submission->pan_ocr_confidence);
    }

    public function test_failed_aadhaar_scan_allows_candidate_requested_manual_review(): void
    {
        $context = $this->createCandidateOffer();
        Storage::fake('local');
        Queue::fake([SendHiringWorkflowEmail::class]);
        $document = UploadedFile::fake()->create('aadhaar.pdf', 100, 'application/pdf');
        $this->mock(LocalIdentityOcrService::class)
            ->shouldReceive('extractAadhaar')
            ->once()
            ->andReturn(null);

        $scanResponse = $this->post($context['ocr_url'], [
            'identity_document' => $document,
        ], ['Accept' => 'application/json']);

        $scanResponse->assertUnprocessable()
            ->assertJsonPath('data.status', 'manual_review_required');

        $payload = $this->validSubmissionPayload($context, true, $document);
        $payload['aadhaar_ocr_proof'] = $scanResponse->json('data.proof');
        unset($payload['aadhaar_manual_review_requested']);
        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('aadhaar_manual_review_requested');

        $payload['aadhaar_manual_review_requested'] = '1';
        $payload['aadhaar_name'] = 'Test Candidate';
        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('aadhaar_name');

        $payload['aadhaar_name'] = null;
        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('received', $submission->status);
        $this->assertSame('failed', $submission->aadhaar_ocr_status);
        $this->assertNull($submission->aadhaar_name);
        $this->assertNull($submission->aadhaar_last_four);
        $this->assertSame('pending', $submission->identity_verification_status);
    }

    public function test_submission_rejects_an_aadhaar_file_that_differs_from_the_scanned_file(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        $payload['identity_document'] = UploadedFile::fake()->createWithContent(
            'different-aadhaar.pdf',
            "%PDF-1.4\nDifferent uploaded document."
        );

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('aadhaar_ocr_proof');

        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
        $this->assertSame(0, BgvCase::on('tenant')->count());
    }

    public function test_submission_rejects_aadhaar_details_changed_after_ocr(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        $payload['aadhaar_last_four'] = '9876';

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('aadhaar_ocr_proof');

        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
    }

    public function test_submission_rejects_an_expired_aadhaar_ocr_proof(): void
    {
        $context = $this->createCandidateOffer();
        $proofCreatedAt = now();
        $payload = $this->validSubmissionPayload($context);
        $this->travelTo($proofCreatedAt->copy()->addMinutes(16));

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('aadhaar_ocr_proof');

        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
    }

    public function test_candidate_submission_saves_consented_documents_and_private_files(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $context = $this->createCandidateOffer();
        Queue::fake([SendHiringWorkflowEmail::class]);
        Storage::fake('local');
        $payload = $this->validSubmissionPayload($context);
        $payload['bank_statement_pdf_password'] = 'statement passphrase';

        $response = $this->from($context['url'])->post($context['url'], $payload);

        $response->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('received', $submission->status);
        $this->assertSame('2026-12-04 10:00:00', $submission->submitted_at->format('Y-m-d H:i:s'));
        $this->assertNotNull($submission->consent_given_at);
        $this->assertSame(CandidateLoiSubmission::PRIVACY_NOTICE_VERSION, $submission->privacy_notice_version);
        $this->assertSame('pending', $submission->identity_verification_status);
        $this->assertSame('Test Candidate', $submission->aadhaar_name);
        $this->assertSame('1234', $submission->aadhaar_last_four);
        $this->assertSame('Test Candidate', $submission->pan_name);
        $this->assertSame('ABCDE1234F', $submission->pan_number);
        $this->assertSame('statement passphrase', $submission->bank_statement_pdf_password);
        $storedSubmission = DB::connection('tenant')
            ->table('candidate_loi_submissions')
            ->where('id', $submission->id)
            ->first();
        $this->assertNotSame('Test Candidate', $storedSubmission->aadhaar_name);
        $this->assertNotSame('1234', $storedSubmission->aadhaar_last_four);
        $this->assertNotSame('Test Candidate', $storedSubmission->pan_name);
        $this->assertNotSame('ABCDE1234F', $storedSubmission->pan_number);
        $this->assertNotSame('statement passphrase', $storedSubmission->bank_statement_pdf_password);
        $this->assertSame('Test Candidate', Crypt::decryptString($storedSubmission->aadhaar_name));
        $this->assertSame('1234', Crypt::decryptString($storedSubmission->aadhaar_last_four));
        $this->assertSame('Test Candidate', Crypt::decryptString($storedSubmission->pan_name));
        $this->assertSame('ABCDE1234F', Crypt::decryptString($storedSubmission->pan_number));
        $this->assertSame('statement passphrase', Crypt::decryptString($storedSubmission->bank_statement_pdf_password));
        $this->assertArrayNotHasKey('aadhaar_name', $submission->toArray());
        $this->assertArrayNotHasKey('aadhaar_last_four', $submission->toArray());
        $this->assertArrayNotHasKey('pan_name', $submission->toArray());
        $this->assertArrayNotHasKey('pan_number', $submission->toArray());
        $this->assertArrayNotHasKey('bank_statement_pdf_password', $submission->toArray());
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $submission->id)
            ->firstOrFail();
        $this->assertSame('in_progress', $bgvCase->status);
        $this->assertSame($context['application']->id, $bgvCase->application_id);
        $this->assertSame($context['company']->id, $bgvCase->company_id);
        $this->assertSame(1, $bgvCase->branch_id);
        $this->assertSame(
            [],
            BgvCheck::on('tenant')
                ->where('bgv_case_id', $bgvCase->id)
                ->orderBy('category')
                ->pluck('category')
                ->all()
        );
        $this->assertSame(
            0,
            BgvCheck::on('tenant')->where('bgv_case_id', $bgvCase->id)->where('is_mandatory', true)->count()
        );
        $this->assertSame(
            0,
            BgvCheck::on('tenant')->where('bgv_case_id', $bgvCase->id)->where('status', 'pending')->count()
        );

        $documents = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $submission->id)
            ->orderBy('document_type')
            ->get();
        $this->assertCount(3, $documents);
        $this->assertSame(1, $documents->where('document_type', 'pan_card')->count());
        $this->assertSame(1, $documents->where('document_type', 'bank_statement_combined')->count());
        Storage::disk('local')->assertExists($documents->first()->file_path);
        $emailLogs = DB::connection('tenant')
            ->table('hiring_workflow_email_logs')
            ->where('application_id', $context['application']->id)
            ->orderBy('event_type')
            ->get();
        $this->assertSame(
            ['bgv_submission_notification', 'candidate_submission_confirmation'],
            $emailLogs->pluck('event_type')->all()
        );
        $this->assertSame(
            ['hr-admin@example.test', 'candidate@example.test'],
            $emailLogs->pluck('recipient')->all()
        );
        Queue::assertPushed(SendHiringWorkflowEmail::class, 2);
    }

    public function test_bgv_queue_includes_submitted_candidates_and_existing_round_summaries(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        HiringApproval::on('tenant')->create([
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 1,
            'status' => 'approved',
            'approved_ctc' => 999999,
            'approved_joining_date' => '2027-02-05',
        ]);

        foreach ([
            ['written', 'pass', '82.50'],
            ['technical', 'on_hold', '76.00'],
            ['final', 'pass', null],
        ] as [$roundType, $result, $score]) {
            $schedule = InterviewSchedule::on('tenant')->create([
                'interview_code' => strtoupper($roundType).'-001',
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 1,
                'round_type' => $roundType,
                'attempt_number' => 1,
                'status' => 'completed',
                'round_status' => $result,
            ]);

            InterviewEvaluation::on('tenant')->create([
                'interview_schedule_id' => $schedule->id,
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 1,
                'interviewer_id' => $context['user']->id,
                'score' => $score,
                'result' => $result,
            ]);
        }

        $latestHrSchedule = InterviewSchedule::on('tenant')->create([
            'interview_code' => 'HR-002',
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 1,
            'round_type' => 'written',
            'attempt_number' => 2,
            'status' => 'completed',
            'round_status' => 'pending',
        ]);
        InterviewEvaluation::on('tenant')->create([
            'interview_schedule_id' => $latestHrSchedule->id,
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 1,
            'interviewer_id' => $context['user']->id,
            'score' => '91.25',
            'result' => 'on_hold',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv?bgv_status=in_progress&application_code=APP-LOI-001&joining_date_from=2027-01-05&joining_date_to=2027-01-05', [
                'X-Company-Id' => (string) $context['company']->id,
            ]);
        $response->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.in_progress', 1)
            ->assertJsonPath('stats.rejected', 0)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.candidate_name', 'Test Candidate')
            ->assertJsonPath('data.0.application_code', 'APP-LOI-001')
            ->assertJsonPath('data.0.hr_round.status', 'on_hold')
            ->assertJsonPath('data.0.hr_round.score', '91.25')
            ->assertJsonPath('data.0.technical_round.status', 'on_hold')
            ->assertJsonPath('data.0.technical_round.score', '76.00')
            ->assertJsonPath('data.0.management_round.status', 'pass')
            ->assertJsonPath('data.0.loi_status', 'approved')
            ->assertJsonPath('data.0.approved_salary', '850000.00')
            ->assertJsonPath('data.0.joining_date', '2027-01-05')
            ->assertJsonPath('data.0.document_submission_status', 'received');

        BgvCase::on('tenant')->where('application_id', $context['application']->id)->update([
            'status' => 'rejected',
        ]);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv?bgv_status=rejected', [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertOk()
            ->assertJsonPath('stats.rejected', 1)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('data.0.bgv_status', 'rejected');
    }

    public function test_bgv_queue_limits_sub_admins_to_assigned_branches(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $subAdmin = User::create([
            'name' => 'Branch BGV Reviewer',
            'email' => 'branch-bgv-reviewer@example.test',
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
        ]);

        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($subAdmin, 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('stats.total', 0)
            ->assertJsonPath('pagination.total', 0);

        DB::connection('tenant')->table('branch_user_access')->insert([
            'company_id' => $context['company']->id,
            'user_id' => $subAdmin->id,
            'branch_id' => 1,
            'status' => 'active',
        ]);

        $this->actingAs($subAdmin, 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('pagination.total', 1);
    }

    public function test_bgv_case_details_return_aadhaar_and_pan_details_with_review_data(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $context['submission']->update([
            'bank_statement_pdf_password' => 'reviewer-visible-password',
            'aadhaar_ocr_status' => 'failed',
            'pan_name' => 'Test Candidate',
            'pan_number' => 'ABCDE1234F',
            'pan_ocr_status' => 'extracted',
        ]);
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        BgvCheck::on('tenant')->create([
            'bgv_case_id' => $bgvCase->id,
            'category' => 'pan_verification',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.application.full_name', 'Test Candidate')
            ->assertJsonPath('data.application.email', 'candidate@example.test')
            ->assertJsonPath('data.application.phone', '9876543210')
            ->assertJsonPath('data.loi.submission_id', $context['submission']->id)
            ->assertJsonPath('data.loi.bank_statement.pdf_password', 'reviewer-visible-password')
            ->assertJsonPath('data.loi.identity_verification.submitted_name', 'Test Candidate')
            ->assertJsonPath('data.loi.identity_verification.aadhaar_last_four', '1234')
            ->assertJsonPath('data.loi.identity_verification.ocr_status', 'failed')
            ->assertJsonPath('data.loi.identity_verification.pan_name', 'Test Candidate')
            ->assertJsonPath('data.loi.identity_verification.pan_number', 'ABCDE1234F')
            ->assertJsonPath('data.loi.identity_verification.pan_ocr_status', 'extracted');

        $data = $response->json('data');
        $this->assertSame(['id', 'full_name', 'email', 'phone'], array_keys($data['application']));
        $this->assertSame(['submission_id', 'bank_statement', 'identity_verification'], array_keys($data['loi']));
        $response->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(
            ['status', 'submitted_name', 'aadhaar_last_four', 'ocr_status', 'pan_name', 'pan_number', 'pan_ocr_status'],
            array_keys($data['loi']['identity_verification'])
        );
        $this->assertContains('pan_card', array_column($data['candidate_documents'], 'document_type'));
        $this->assertNotContains('pan_verification', array_column($data['checks'], 'category'));
        $this->assertArrayNotHasKey('file_path', $data['candidate_documents'][0]);
        $this->assertStringContainsString('ABCDE1234F', $response->getContent());
        $this->assertArrayNotHasKey('interview_history', $data);
    }

    public function test_bgv_case_details_return_404_outside_company_or_branch_scope(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();
        $otherCompany = Company::create([
            'name' => 'Other BGV Company',
            'code' => 'OTHER-BGV-TEST',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $subAdmin = User::create([
            'name' => 'Unassigned BGV Reviewer',
            'email' => 'unassigned-bgv-reviewer@example.test',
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
        ]);

        $bgvCase->update(['company_id' => $otherCompany->id]);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertNotFound();

        $bgvCase->update(['company_id' => $context['company']->id]);

        $otherApplication = JobApplication::on('tenant')->create([
            'application_code' => 'APP-MISMATCH-001',
            'first_name' => 'Mismatch',
            'last_name' => 'Candidate',
            'email' => 'mismatch-candidate@example.test',
            'phone' => '9876543211',
            'company_id' => $context['company']->id,
            'branch_id' => 1,
        ]);
        $bgvCase->update(['application_id' => $otherApplication->id]);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertNotFound();

        $bgvCase->update(['application_id' => $context['application']->id]);
        $context['approval']->update(['application_id' => $otherApplication->id]);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertNotFound();

        $context['approval']->update(['application_id' => $context['application']->id]);

        $this->actingAs($subAdmin, 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertNotFound();

        $this->actingAs($subAdmin, 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'in_progress',
                'verification_category' => 'overall_status',
                'remarks' => 'Unassigned branch attempt.',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertNotFound();

        $this->actingAs($subAdmin, 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification", [
                'status' => 'verified',
                'remarks' => 'Unassigned branch attempt.',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertNotFound();

        $this->assertSame('pending', $bgvCase->fresh()->status);
        $this->assertSame('pending', $panDocument->fresh()->verification_status);
    }

    public function test_reviewer_status_changes_create_separate_history_records_with_remarks(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $url = "/api/company/hiring-process/bgv/{$bgvCase->id}/status";
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'in_progress',
                'verification_category' => 'overall_status',
                'remarks' => 'Verification started.',
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $case = BgvCase::on('tenant')->findOrFail($bgvCase->id);
        $this->assertSame('in_progress', $case->status);
        $this->assertNotNull($case->started_at);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'on_hold',
                'verification_category' => 'identity_verification',
                'remarks' => 'Identity checks are no longer part of BGV status updates.',
            ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['verification_category']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'on_hold',
                'verification_category' => 'overall_status',
                'remarks' => 'BGV review is continuing.',
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'on_hold');

        $histories = BgvStatusHistory::on('tenant')
            ->where('bgv_case_id', $bgvCase->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $histories);
        $this->assertSame('pending', $histories[0]->old_status);
        $this->assertSame('in_progress', $histories[0]->new_status);
        $this->assertSame('Verification started.', $histories[0]->remarks);
        $this->assertSame('in_progress', $histories[1]->old_status);
        $this->assertSame('on_hold', $histories[1]->new_status);
        $this->assertSame('BGV review is continuing.', $histories[1]->remarks);
        $this->assertSame('BGV Reviewer', $histories[1]->reviewer_name);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.0.new_status', 'on_hold')
            ->assertJsonPath('data.status_history.0.reviewer_name', 'BGV Reviewer')
            ->assertJsonPath('data.status_history.1.new_status', 'in_progress')
            ->assertJsonCount(0, 'data.checks');
    }

    public function test_case_status_requires_a_new_status_and_mandatory_remarks(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $url = "/api/company/hiring-process/bgv/{$bgvCase->id}/status";
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'pending',
                'verification_category' => 'overall_status',
                'remarks' => 'No change.',
            ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'in_progress',
                'verification_category' => 'overall_status',
            ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['remarks']);

        $this->assertSame('pending', $bgvCase->fresh()->status);
        $this->assertSame(0, BgvStatusHistory::on('tenant')->where('bgv_case_id', $bgvCase->id)->count());
    }

    public function test_bgv_case_can_be_approved_with_a_pending_legacy_identity_check(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $url = "/api/company/hiring-process/bgv/{$bgvCase->id}/status";
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $legacyIdentityCheck = BgvCheck::on('tenant')->create([
            'bgv_case_id' => $bgvCase->id,
            'category' => 'identity_verification',
            'status' => 'pending',
            'is_mandatory' => true,
        ]);
        Queue::fake([SendHiringWorkflowEmail::class]);

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data.checks');

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => 'approved',
                'verification_category' => 'overall_status',
                'remarks' => 'Approved after BGV review.',
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $history = BgvStatusHistory::on('tenant')->where('bgv_case_id', $bgvCase->id)->firstOrFail();
        $this->assertSame('approved', $history->new_status);
        $this->assertNull($history->exception_approved_by);
        $this->assertSame('pending', $legacyIdentityCheck->fresh()->status);
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_approved_notification',
            'recipient' => 'hr-admin@example.test',
            'status' => 'queued',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_approved_notification',
            'recipient' => 'company-admin@example.test',
            'status' => 'queued',
        ], 'tenant');
        Queue::assertPushed(SendHiringWorkflowEmail::class, 2);
    }

    public function test_sub_admin_exception_request_returns_422_when_no_checks_are_required(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $subAdmin = User::create([
            'name' => 'Branch BGV Reviewer',
            'email' => 'branch-bgv-exception@example.test',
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
        ]);
        DB::connection('tenant')->table('branch_user_access')->insert([
            'company_id' => $context['company']->id,
            'user_id' => $subAdmin->id,
            'branch_id' => 1,
            'status' => 'active',
        ]);

        $this->actingAs($subAdmin, 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'approved',
                'verification_category' => 'overall_status',
                'remarks' => 'Attempt unauthorized exception.',
                'approve_exception' => true,
                'exception_remarks' => 'Attempted by Sub Admin.',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['approve_exception']);

        $this->assertSame('pending', $bgvCase->fresh()->status);
        $this->assertSame(0, BgvStatusHistory::on('tenant')->where('bgv_case_id', $bgvCase->id)->count());
    }

    public function test_reviewer_receives_404_when_updating_legacy_verification_checks(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $legacyIdentityCheck = BgvCheck::on('tenant')->create([
            'bgv_case_id' => $bgvCase->id,
            'category' => 'identity_verification',
            'status' => 'pending',
            'is_mandatory' => true,
        ]);
        $legacyBankStatementCheck = BgvCheck::on('tenant')->create([
            'bgv_case_id' => $bgvCase->id,
            'category' => 'bank_statement_verification',
            'status' => 'pending',
            'is_mandatory' => true,
        ]);
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'in_progress',
                'verification_category' => 'overall_status',
                'remarks' => 'Start BGV review.',
            ], $headers)
            ->assertOk();

        $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data.checks');

        foreach ([$legacyIdentityCheck, $legacyBankStatementCheck] as $legacyCheck) {
            $this->actingAs($context['user'], 'sanctum')
                ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/checks/{$legacyCheck->id}", [
                    'status' => 'passed',
                    'remarks' => 'Legacy verification check is no longer active.',
                ], $headers)
                ->assertNotFound();

            $this->assertSame('pending', $legacyCheck->fresh()->status);
        }
    }

    #[DataProvider('candidateDocumentReviewDecisionCases')]
    public function test_bgv_reviewer_records_pan_document_review_with_remarks(
        string $status,
        bool $isVerified
    ): void {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();
        $url = "/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification";
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => $status,
                'remarks' => 'PAN details reviewed.',
                'carefully_reviewed' => true,
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.verification_status', $status)
            ->assertJsonPath('data.carefully_reviewed', true)
            ->assertJsonPath('data.reviewer_name', 'BGV Reviewer')
            ->assertJsonPath('data.remarks', 'PAN details reviewed.');

        $reviewedDocument = $panDocument->fresh();
        $this->assertSame($status, $reviewedDocument->verification_status);
        $this->assertSame(true, $reviewedDocument->carefully_reviewed);
        $this->assertSame('PAN details reviewed.', $reviewedDocument->verification_remarks);
        $this->assertSame($context['user']->id, $reviewedDocument->reviewed_by);
        $this->assertNotNull($reviewedDocument->reviewed_at);
        $this->assertSame($isVerified, $reviewedDocument->verified_by !== null);
        $this->assertSame($isVerified, $reviewedDocument->verified_at !== null);

        $details = $this->actingAs($context['user'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", $headers)
            ->assertOk()
            ->json('data');
        $panDocumentDetails = collect($details['candidate_documents'])->firstWhere('id', $panDocument->id);
        $this->assertNotNull($panDocumentDetails);
        $this->assertSame($status, $panDocumentDetails['verification_status']);
        $this->assertSame('PAN details reviewed.', $panDocumentDetails['remarks']);
        $this->assertSame('BGV Reviewer', $panDocumentDetails['reviewer_name']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson($url, [
                'status' => $isVerified ? 'rejected' : 'verified',
                'remarks' => 'Attempted second review.',
                'carefully_reviewed' => true,
            ], $headers)
            ->assertConflict();

        $this->assertSame($status, $panDocument->fresh()->verification_status);
    }

    public static function candidateDocumentReviewDecisionCases(): array
    {
        return [
            'verified' => ['verified', true],
            'not_verified' => ['rejected', false],
        ];
    }

    public function test_bgv_document_review_requires_remarks(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification", [
                'status' => 'verified',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['remarks']);

        $this->assertSame('pending', $panDocument->fresh()->verification_status);
        $this->assertNull($panDocument->fresh()->reviewed_by);
    }

    public function test_bgv_bank_statement_review_requires_careful_confirmation(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $bankStatement = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'bank_statement_combined')
            ->firstOrFail();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$bankStatement->id}/verification",
                [
                    'status' => 'verified',
                    'remarks' => 'Three-month statement checked.',
                ],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['carefully_reviewed']);

        $this->assertSame('pending', $bankStatement->fresh()->verification_status);
        $this->assertNull($bankStatement->fresh()->carefully_reviewed);
        $this->assertNull($bankStatement->fresh()->reviewed_by);
    }

    #[DataProvider('candidateDocumentReviewDecisionCases')]
    public function test_bgv_reviewer_records_bank_statement_result_after_careful_confirmation(
        string $status,
        bool $isVerified
    ): void {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $bankStatement = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'bank_statement_combined')
            ->firstOrFail();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$bankStatement->id}/verification",
                [
                    'status' => $status,
                    'remarks' => 'Three-month statement checked.',
                    'carefully_reviewed' => true,
                ],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk()
            ->assertJsonPath('data.verification_status', $status)
            ->assertJsonPath('data.carefully_reviewed', true)
            ->assertJsonPath('data.remarks', 'Three-month statement checked.');

        $reviewedDocument = $bankStatement->fresh();
        $this->assertSame($status, $reviewedDocument->verification_status);
        $this->assertSame(true, $reviewedDocument->carefully_reviewed);
        $this->assertSame('Three-month statement checked.', $reviewedDocument->verification_remarks);
        $this->assertSame($context['user']->id, $reviewedDocument->reviewed_by);
        $this->assertSame($isVerified, $reviewedDocument->verified_by !== null);
    }

    public function test_bgv_document_review_returns_422_for_unsupported_status(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification", [
                'status' => 'pending',
                'remarks' => 'Unsupported status.',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertSame('pending', $panDocument->fresh()->verification_status);
        $this->assertNull($panDocument->fresh()->reviewed_by);
    }

    public function test_bgv_document_review_requires_authentication(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();

        $this->patchJson(
            "/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification",
            ['status' => 'verified', 'remarks' => 'Unauthenticated attempt.'],
            ['X-Company-Id' => (string) $context['company']->id]
        )->assertUnauthorized();

        $this->assertSame('pending', $panDocument->fresh()->verification_status);
    }

    public function test_unprivileged_user_cannot_review_bgv_candidate_documents(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $panDocument = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'pan_card')
            ->firstOrFail();
        $context['user']->update(['user_type' => 'Recruiter']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/documents/{$panDocument->id}/verification", [
                'status' => 'verified',
                'remarks' => 'Unauthorized reviewer attempt.',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertForbidden();

        $this->assertSame('pending', $panDocument->fresh()->verification_status);
    }

    public function test_bgv_on_hold_and_rejection_queue_hr_and_candidate_notifications(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        Queue::fake([SendHiringWorkflowEmail::class]);
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'on_hold',
                'verification_category' => 'overall_status',
                'remarks' => 'Waiting for an external verification response.',
            ], $headers)
            ->assertOk();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'rejected',
                'verification_category' => 'overall_status',
                'remarks' => 'The mandatory verification could not be completed.',
            ], $headers)
            ->assertOk();

        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_on_hold_notification',
            'recipient' => 'hr-admin@example.test',
            'status' => 'queued',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_rejected_notification',
            'recipient' => 'hr-admin@example.test',
            'status' => 'queued',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_rejected_notification',
            'recipient' => 'company-admin@example.test',
            'status' => 'queued',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'bgv_rejected_outcome',
            'recipient' => 'candidate@example.test',
            'status' => 'queued',
        ], 'tenant');
        Queue::assertPushed(SendHiringWorkflowEmail::class, 4);

        $candidateEmailLog = DB::connection('tenant')
            ->table('hiring_workflow_email_logs')
            ->where('event_type', 'bgv_rejected_outcome')
            ->firstOrFail();
        Mail::fake();
        (new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $candidateEmailLog->id,
            (int) $context['application']->id,
            (int) $context['approval']->id
        ))->handle();

        Mail::assertSent(BgvWorkflowMail::class, function (BgvWorkflowMail $mail): bool {
            $rendered = $mail->render();

            return $mail->eventType === 'bgv_rejected_outcome'
                && str_contains($rendered, 'background verification was not approved')
                && ! str_contains($rendered, 'The mandatory verification could not be completed.');
        });
    }

    public function test_on_hold_reviewer_can_request_documents_with_a_new_secure_candidate_link(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $context = $this->submitCandidateIdentityDocumentForReview();
        Queue::fake([SendHiringWorkflowEmail::class]);
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $requestUrl = "/api/company/hiring-process/bgv/{$bgvCase->id}/document-requests";

        $this->actingAs($context['user'], 'sanctum')
            ->postJson($requestUrl, [
                'remarks' => 'Please provide an updated document.',
                'requested_documents' => ['Updated PAN card'],
            ], $headers)
            ->assertConflict();
        $this->assertSame('received', $context['submission']->fresh()->status);
        $this->assertSame(0, BgvStatusHistory::on('tenant')->count());

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'on_hold',
                'verification_category' => 'overall_status',
                'remarks' => 'Waiting for corrected paperwork.',
            ], $headers)
            ->assertOk();

        $this->actingAs($context['user'], 'sanctum')
            ->postJson($requestUrl, [
                'requested_documents' => ['Updated PAN card'],
            ], $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['remarks']);

        $this->actingAs($context['user'], 'sanctum')
            ->postJson($requestUrl, [
                'remarks' => "Please correct <script>alert('xss')</script> in the uploaded details.",
                'requested_documents' => ['Updated PAN card'],
            ], $headers)
            ->assertOk()
            ->assertJsonPath('data.submission_status', 'correction_requested');

        $submission = $context['submission']->fresh();
        $this->assertSame('correction_requested', $submission->status);
        $this->assertSame($context['user']->id, $submission->correction_requested_by);
        $this->assertSame(
            "Please correct <script>alert('xss')</script> in the uploaded details.\n\nAdditional documents requested:\n- Updated PAN card",
            $submission->correction_request_remarks
        );
        $history = BgvStatusHistory::on('tenant')
            ->where('bgv_case_id', $bgvCase->id)
            ->where('verification_category', 'document_request')
            ->firstOrFail();
        $this->assertSame('on_hold', $history->old_status);
        $this->assertSame('on_hold', $history->new_status);
        $this->assertSame($context['user']->id, $history->reviewer_id);
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'application_id' => $context['application']->id,
            'event_type' => 'additional_document_request',
            'recipient' => 'candidate@example.test',
            'status' => 'queued',
        ], 'tenant');

        $emailLog = DB::connection('tenant')
            ->table('hiring_workflow_email_logs')
            ->where('event_type', 'additional_document_request')
            ->first();
        $emailMetadata = json_decode($emailLog->metadata, true);
        $uploadUrl = Crypt::decryptString($emailMetadata['upload_url_encrypted']);
        $this->assertStringNotContainsString($uploadUrl, $emailLog->metadata);
        $this->get($uploadUrl)
            ->assertOk()
            ->assertSee('LOI Document Submission')
            ->assertSee('Additional documents requested')
            ->assertSee('additional_documents[]');

        Mail::fake();
        (new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $emailLog->id,
            (int) $context['application']->id,
            (int) $context['approval']->id
        ))->handle();

        Mail::assertSent(BgvWorkflowMail::class, function (BgvWorkflowMail $mail): bool {
            $rendered = $mail->render();

            return $mail->eventType === 'additional_document_request'
                && str_contains($rendered, 'Updated PAN card')
                && str_contains($rendered, 'Open secure document form')
                && str_contains($rendered, '&lt;script&gt;')
                && ! str_contains($rendered, "<script>alert('xss')</script>");
        });
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'id' => $emailLog->id,
            'status' => 'sent',
        ], 'tenant');

        $this->travelTo('2026-12-04 10:00:01');
        $invalidResubmission = $this->validSubmissionPayload($context);
        $invalidResubmission['additional_documents'] = [
            UploadedFile::fake()->create('executable.exe', 100, 'application/octet-stream'),
        ];
        $this->from($uploadUrl)
            ->post($uploadUrl, $invalidResubmission)
            ->assertRedirect()
            ->assertSessionHasErrors('additional_documents.0');
        $this->assertSame('correction_requested', $submission->fresh()->status);
        $this->assertSame(3, CandidateLoiDocument::on('tenant')->count());

        $resubmission = $this->validSubmissionPayload($context);
        $resubmission['additional_documents'] = [
            UploadedFile::fake()->create('requested-support.pdf', 100, 'application/pdf'),
        ];
        $this->from($uploadUrl)
            ->post($uploadUrl, $resubmission)
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $this->assertSame('received', $submission->fresh()->status);
        $this->assertSame(7, CandidateLoiDocument::on('tenant')->count());
        $additionalDocument = CandidateLoiDocument::on('tenant')
            ->where('document_type', 'additional_document')
            ->firstOrFail();
        Storage::disk('local')->assertExists($additionalDocument->file_path);
        $this->assertSame(1, BgvCase::on('tenant')->count());
        $this->assertSame(
            2,
            DB::connection('tenant')
                ->table('hiring_workflow_email_logs')
                ->where('event_type', 'candidate_submission_confirmation')
                ->count()
        );
        $this->assertSame(
            2,
            DB::connection('tenant')
                ->table('hiring_workflow_email_logs')
                ->where('event_type', 'bgv_submission_notification')
                ->count()
        );
        Queue::assertPushed(SendHiringWorkflowEmail::class, 4);
    }

    public function test_bgv_queue_denies_users_without_a_reviewer_role(): void
    {
        $context = $this->createCandidateOffer();
        $candidate = User::create([
            'name' => 'Candidate Account',
            'email' => 'candidate-account@example.test',
            'password' => 'password',
            'user_type' => 'Candidate',
            'status' => 'active',
        ]);

        $this->actingAs($candidate, 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertForbidden();
    }

    public function test_users_without_a_bgv_reviewer_role_cannot_change_case_or_check_status(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $check = BgvCheck::on('tenant')->where('bgv_case_id', $bgvCase->id)->firstOrFail();
        $candidate = User::create([
            'name' => 'Candidate Account',
            'email' => 'candidate-bgv-status@example.test',
            'password' => 'password',
            'user_type' => 'Candidate',
            'status' => 'active',
        ]);
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $this->actingAs($candidate, 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/status", [
                'status' => 'in_progress',
                'verification_category' => 'overall_status',
                'remarks' => 'Unauthorized status change.',
            ], $headers)
            ->assertForbidden();

        $this->actingAs($candidate, 'sanctum')
            ->patchJson("/api/company/hiring-process/bgv/{$bgvCase->id}/checks/{$check->id}", [
                'status' => 'passed',
                'remarks' => 'Unauthorized check change.',
            ], $headers)
            ->assertForbidden();

        $this->actingAs($candidate, 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/{$bgvCase->id}/document-requests", [
                'remarks' => 'Unauthorized document request.',
            ], $headers)
            ->assertForbidden();

        $this->assertSame('pending', $bgvCase->fresh()->status);
        $this->assertSame('pending', $check->fresh()->status);
    }

    public function test_submission_requires_one_combined_bank_statement_pdf(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        unset($payload['bank_statement_combined']);
        $response = $this->from($context['url'])->post($context['url'], $payload);

        $response->assertRedirect()
            ->assertSessionHasErrors('bank_statement_combined');

        $this->assertSame(0, CandidateLoiSubmission::on('tenant')->count());
        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
        $this->assertSame(0, BgvCase::on('tenant')->count());
        $this->assertSame(0, BgvCheck::on('tenant')->count());
    }

    public function test_submission_requires_an_ocr_proof_for_the_uploaded_aadhaar_document(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        unset($payload['aadhaar_ocr_proof']);

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors([
                'aadhaar_ocr_proof' => 'Scan your Aadhaar document before submitting the form.',
            ]);

        $this->assertSame(0, CandidateLoiSubmission::on('tenant')->count());
    }

    public function test_submission_requires_an_ocr_proof_for_the_uploaded_pan_document(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        unset($payload['pan_ocr_proof']);

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors([
                'pan_ocr_proof' => 'Scan your PAN document before submitting the form.',
            ]);

        $this->assertSame(0, CandidateLoiSubmission::on('tenant')->count());
    }

    public function test_submission_rejects_pan_number_changed_after_ocr(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        $payload['pan_number'] = 'FGHIJ5678K';

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('pan_ocr_proof');

        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
    }

    public function test_invalid_aadhaar_last_four_digits_are_rejected_without_flashing_identity_values(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        $payload['aadhaar_last_four'] = '123';
        $payload['bank_statement_pdf_password'] = 'do-not-flash-this-password';

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors([
                'aadhaar_last_four' => 'Enter exactly four digits from your Aadhaar number.',
            ]);

        $oldInput = session()->get('_old_input', []);
        $this->assertArrayNotHasKey('aadhaar_name', $oldInput);
        $this->assertArrayNotHasKey('aadhaar_last_four', $oldInput);
        $this->assertArrayNotHasKey('aadhaar_ocr_proof', $oldInput);
        $this->assertArrayNotHasKey('pan_name', $oldInput);
        $this->assertArrayNotHasKey('pan_number', $oldInput);
        $this->assertArrayNotHasKey('pan_ocr_proof', $oldInput);
        $this->assertArrayNotHasKey('bank_statement_pdf_password', $oldInput);
        $this->assertSame(0, CandidateLoiSubmission::on('tenant')->count());
    }

    public function test_candidate_submission_stores_one_combined_bank_statement(): void
    {
        $context = $this->createCandidateOffer();
        Storage::fake('local');
        $payload = $this->validSubmissionPayload($context);

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $this->assertSame(
            1,
            CandidateLoiDocument::on('tenant')
                ->where('document_type', 'bank_statement_combined')
                ->count()
        );
    }

    public function test_previous_employer_offer_letter_is_required_only_for_experienced_candidates(): void
    {
        $context = $this->createCandidateOffer();
        $context['application']->update(['total_experience_years' => 2]);
        $payload = $this->validSubmissionPayload($context);

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('previous_employer_offer_letter');

        $payload['previous_employer_offer_letter'] = UploadedFile::fake()->create(
            'previous-offer.pdf',
            100,
            'application/pdf'
        );

        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $this->assertSame(
            1,
            CandidateLoiDocument::on('tenant')
                ->where('document_type', 'previous_employer_offer_letter')
                ->count()
        );
    }

    public function test_candidate_must_consent_before_submitting_documents(): void
    {
        $context = $this->createCandidateOffer();
        $payload = $this->validSubmissionPayload($context);
        unset($payload['consent']);

        $this->followingRedirects()
            ->from($context['url'])
            ->post($context['url'], $payload)
            ->assertOk()
            ->assertSee('candidate-validation-errors', false)
            ->assertSee('The consent field is required.', false)
            ->assertDontSee('class="alert error"', false);

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();

        $this->assertSame('pending', $submission->status);
        $this->assertNull($submission->submitted_at);
        $this->assertSame(0, CandidateLoiDocument::on('tenant')->count());
    }

    public function test_candidate_cannot_submit_the_same_form_twice(): void
    {
        $context = $this->createCandidateOffer();
        Queue::fake([SendHiringWorkflowEmail::class]);
        Storage::fake('local');

        $this->from($context['url'])
            ->post($context['url'], $this->validSubmissionPayload($context))
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $this->from($context['url'])
            ->post($context['url'], $this->validSubmissionPayload($context))
            ->assertRedirect()
            ->assertSessionHasErrors('submission');

        $this->assertSame(3, CandidateLoiDocument::on('tenant')->count());
        $this->assertSame(1, BgvCase::on('tenant')->count());
        $this->assertSame(2, BgvCheck::on('tenant')->count());
        $this->assertSame(2, DB::connection('tenant')->table('hiring_workflow_email_logs')->count());
        Queue::assertPushed(SendHiringWorkflowEmail::class, 2);
    }

    public function test_candidate_submission_is_unique_per_approved_loi(): void
    {
        $context = $this->createCandidateOffer();
        $this->get($context['url'])->assertOk();

        $this->expectException(QueryException::class);

        CandidateLoiSubmission::on('tenant')->create([
            'application_id' => $context['application']->id,
            'hiring_approval_id' => $context['approval']->id,
            'company_id' => $context['company']->id,
            'branch_id' => 1,
            'status' => 'pending',
            'bank_statement_period_end' => '2026-11-30',
        ]);
    }

    #[DataProvider('identityReviewDecisionCases')]
    public function test_authorized_reviewer_records_manual_identity_review_without_provider_name(
        string $status,
        bool $verified
    ): void {
        $context = $this->submitCandidateIdentityDocumentForReview();

        $response = $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                [
                    'status' => $status,
                    'remarks' => 'Identity document reviewed by HR.',
                    'carefully_reviewed' => true,
                ],
                ['X-Company-Id' => (string) $context['company']->id]
            );

        $response->assertOk()
            ->assertJsonPath('data.identity_verification_method', 'manual_document_review')
            ->assertJsonPath('data.identity_verification_status', $status)
            ->assertJsonPath('data.carefully_reviewed', true)
            ->assertJsonPath('data.reviewer_name', 'BGV Reviewer');
        $this->assertArrayNotHasKey('identity_verified_name', $response->json('data'));

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $document = CandidateLoiDocument::on('tenant')->findOrFail($context['identity_document']->id);

        $this->assertSame($status, $submission->identity_verification_status);
        $this->assertSame($verified, $submission->identity_verified_at !== null);
        $this->assertNull($submission->identity_verified_name);
        $this->assertNull($submission->identity_verification_provider);
        $this->assertNull($submission->identity_verification_reference);
        $this->assertSame($status, $document->verification_status);
        $this->assertSame(true, $document->carefully_reviewed);
        $this->assertSame($context['user']->id, $document->reviewed_by);
        $this->assertNotNull($document->reviewed_at);
        $this->assertSame('Identity document reviewed by HR.', $document->verification_remarks);
        $this->assertSame($verified, $document->verified_by !== null);
    }

    public static function identityReviewDecisionCases(): array
    {
        return [
            'verified' => ['verified', true],
            'rejected' => ['rejected', false],
        ];
    }

    public function test_identity_review_requires_remarks_and_does_not_change_pending_status(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                ['status' => 'verified'],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['remarks']);

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $this->assertSame('pending', $submission->identity_verification_status);
        $this->assertNull($submission->identity_verified_at);
    }

    public function test_identity_review_requires_authentication(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();

        $this->patchJson(
            "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
            ['status' => 'verified', 'remarks' => 'Identity document reviewed.'],
            ['X-Company-Id' => (string) $context['company']->id]
        )->assertUnauthorized();
    }

    public function test_unprivileged_company_user_cannot_review_candidate_identity_document(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $context['user']->update(['user_type' => 'Recruiter']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                ['status' => 'verified', 'remarks' => 'Not authorized.'],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertForbidden();

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $this->assertSame('pending', $submission->identity_verification_status);
    }

    public function test_sub_admin_cannot_review_candidate_identity_document_outside_their_branch(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $context['user']->update(['user_type' => 'Sub Admin']);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                ['status' => 'verified', 'remarks' => 'No branch access.'],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertNotFound();

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $this->assertSame('pending', $submission->identity_verification_status);
    }

    public function test_identity_review_does_not_overwrite_a_previous_decision(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $reviewedAt = now();
        $context['submission']->update([
            'identity_verification_status' => 'rejected',
        ]);
        $context['identity_document']->update([
            'verification_status' => 'rejected',
            'verification_remarks' => 'Previous review decision.',
            'reviewed_by' => $context['user']->id,
            'reviewed_at' => $reviewedAt,
        ]);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                ['status' => 'verified', 'remarks' => 'Attempt to replace the first review.'],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertConflict();

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $document = CandidateLoiDocument::on('tenant')->findOrFail($context['identity_document']->id);
        $this->assertSame('rejected', $submission->identity_verification_status);
        $this->assertSame('Previous review decision.', $document->verification_remarks);
        $this->assertSame($context['user']->id, $document->reviewed_by);
    }

    public function test_reviewer_cannot_access_an_identity_submission_from_another_company(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $otherCompany = Company::create([
            'name' => 'Other Company',
            'code' => 'OTHER-TEST',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $otherApplication = JobApplication::on('tenant')->create([
            'application_code' => 'APP-OTHER-001',
            'first_name' => 'Other',
            'last_name' => 'Candidate',
            'email' => 'other-candidate@example.test',
            'phone' => '9876543210',
            'company_id' => $otherCompany->id,
            'branch_id' => 1,
        ]);

        $this->actingAs($context['user'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/applications/{$otherApplication->id}/loi-submissions/{$context['submission']->id}/identity-verification",
                ['status' => 'verified', 'remarks' => 'Cross-company attempt.'],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertNotFound();

        $submission = CandidateLoiSubmission::on('tenant')->findOrFail($context['submission']->id);
        $this->assertSame('pending', $submission->identity_verification_status);
    }

    public function test_authorized_reviewer_downloads_candidate_loi_document_from_private_storage(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();

        $this->actingAs($context['user'], 'sanctum')
            ->get(
                "/api/company/hiring-process/applications/{$context['application']->id}/loi-submissions/{$context['submission']->id}/documents/{$context['identity_document']->id}/download",
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'attachment; filename='.basename($context['identity_document']->file_path));
    }

    public function test_reviewer_cannot_download_candidate_document_for_another_company(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $otherCompany = Company::create([
            'name' => 'Other Company',
            'code' => 'OTHER-TEST',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $otherApplication = JobApplication::on('tenant')->create([
            'application_code' => 'APP-OTHER-001',
            'first_name' => 'Other',
            'last_name' => 'Candidate',
            'email' => 'other-candidate@example.test',
            'phone' => '9876543210',
            'company_id' => $otherCompany->id,
            'branch_id' => 1,
        ]);

        $this->actingAs($context['user'], 'sanctum')
            ->get(
                "/api/company/hiring-process/applications/{$otherApplication->id}/loi-submissions/{$context['submission']->id}/documents/{$context['identity_document']->id}/download",
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertNotFound();
    }

    public function test_bgv_case_password_is_not_returned_to_candidate_users(): void
    {
        $context = $this->submitCandidateIdentityDocumentForReview();
        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->firstOrFail();
        $candidate = User::create([
            'name' => 'Candidate Account',
            'email' => 'candidate-bgv-password@example.test',
            'password' => 'password',
            'user_type' => 'Candidate',
            'status' => 'active',
        ]);

        $this->actingAs($candidate, 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertForbidden();
    }

    public function test_invalid_candidate_token_cannot_open_an_approved_application_form(): void
    {
        $context = $this->createCandidateOffer();
        $invalidUrl = URL::temporarySignedRoute(
            'candidate-onboarding.show',
            $context['approval']->document_upload_token_expires_at,
            [
                'company' => $context['company']->id,
                'approval' => $context['approval']->id,
                'token' => str_repeat('x', 64),
            ]
        );

        $this->get($invalidUrl)->assertNotFound();

        $this->assertSame(0, CandidateLoiSubmission::on('tenant')->count());
    }

    /**
     * @return array{
     *     company: Company,
     *     user: User,
     *     application: JobApplication,
     *     approval: HiringApproval,
     *     url: string,
     *     ocr_url: string
     * }
     */
    private function createCandidateOffer(): array
    {
        $landlordConnection = config('multitenancy.landlord_database_connection_name');
        DB::purge($landlordConnection);
        DB::purge('landlord');
        config([
            'database.connections.tenant.driver' => 'sqlite',
            'database.connections.tenant.database' => ':memory:',
        ]);
        DB::purge('tenant');

        Schema::connection($landlordConnection)->create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('status');
            $table->string('database');
            $table->timestamps();
            $table->softDeletes();
        });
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
        Schema::connection($landlordConnection)->create('departments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('department_code')->nullable();
            $table->string('name');
        });
        Schema::connection($landlordConnection)->create('designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('designation_code')->nullable();
            $table->string('name');
        });

        $company = Company::create([
            'name' => 'Test Company',
            'code' => 'LOI-TEST',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $user = User::create([
            'name' => 'BGV Reviewer',
            'email' => 'bgv-reviewer@example.test',
            'password' => 'password',
            'user_type' => 'Super Admin',
            'status' => 'active',
        ]);
        DB::connection($landlordConnection)->table('company_user_access')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'company_admin',
            'status' => 'active',
            'is_default' => true,
        ]);
        $hrAdmin = User::create([
            'name' => 'HR Admin',
            'email' => 'hr-admin@example.test',
            'password' => 'password',
            'user_type' => 'Admin',
            'status' => 'active',
        ]);
        DB::connection($landlordConnection)->table('company_user_access')->insert([
            'company_id' => $company->id,
            'user_id' => $hrAdmin->id,
            'role' => 'admin',
            'status' => 'active',
            'is_default' => false,
        ]);
        $companyAdmin = User::create([
            'name' => 'Company Admin',
            'email' => 'company-admin@example.test',
            'password' => 'password',
            'user_type' => 'Admin',
            'status' => 'active',
        ]);
        DB::connection($landlordConnection)->table('company_user_access')->insert([
            'company_id' => $company->id,
            'user_id' => $companyAdmin->id,
            'role' => 'admin',
            'status' => 'active',
            'is_default' => false,
        ]);
        $company->makeCurrent();
        Schema::connection('landlord')->create('departments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('department_code')->nullable();
            $table->string('name');
        });
        Schema::connection('landlord')->create('designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('designation_code')->nullable();
            $table->string('name');
        });
        DB::connection('landlord')->table('departments')->insert([
            'id' => 1,
            'company_id' => $company->id,
            'name' => 'Test Department',
        ]);
        DB::connection('landlord')->table('designations')->insert([
            'id' => 1,
            'company_id' => $company->id,
            'department_id' => 1,
            'name' => 'Test Designation',
        ]);

        $this->createTenantBaseSchema();
        $emailLogMigration = require base_path('database/migrations/tenant/2026_11_27_162828_create_hiring_workflow_email_logs_table.php');
        $emailLogMigration->up();
        $migration = require base_path('database/migrations/tenant/2026_12_04_125642_create_candidate_loi_bgv_tables.php');
        $migration->up();
        $aadhaarMigration = require base_path('database/migrations/tenant/2026_12_05_142625_add_aadhaar_submission_fields_to_candidate_loi_submissions_table.php');
        $aadhaarMigration->up();
        $aadhaarOcrMigration = require base_path('database/migrations/tenant/2026_12_06_162320_add_aadhaar_ocr_metadata_to_candidate_loi_submissions_table.php');
        $aadhaarOcrMigration->up();
        $panOcrMigration = require base_path('database/migrations/tenant/2026_12_06_170647_add_pan_ocr_metadata_to_candidate_loi_submissions_table.php');
        $panOcrMigration->up();
        $bankStatementMigration = require base_path('database/migrations/tenant/2026_12_08_110631_add_bank_statement_password_and_review_confirmation_to_candidate_loi_tables.php');
        $bankStatementMigration->up();
        $offerLetterMigration = require base_path('database/migrations/tenant/2026_12_09_154500_add_offer_letter_and_expiry_tracking_to_loi_tables.php');
        $offerLetterMigration->up();

        $application = JobApplication::on('tenant')->create([
            'application_code' => 'APP-LOI-001',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'candidate@example.test',
            'phone' => '9876543210',
            'company_id' => $company->id,
            'branch_id' => 1,
            'department_id' => 1,
            'designation_id' => 1,
        ]);

        $token = str_repeat('a', 64);
        $approval = HiringApproval::on('tenant')->create([
            'application_id' => $application->id,
            'company_id' => $company->id,
            'branch_id' => 1,
            'status' => 'approved',
            'approved_ctc' => 850000,
            'approved_joining_date' => '2027-01-05',
            'document_upload_token_hash' => hash('sha256', $token),
            'document_upload_token_expires_at' => now()->addDays(7),
            'loi_sent_at' => now(),
        ]);

        return [
            'company' => $company,
            'user' => $user,
            'application' => $application,
            'approval' => $approval,
            'url' => URL::temporarySignedRoute(
                'candidate-onboarding.show',
                $approval->document_upload_token_expires_at,
                [
                    'company' => $company->id,
                    'approval' => $approval->id,
                    'token' => $token,
                ]
            ),
            'ocr_url' => URL::temporarySignedRoute(
                'candidate-onboarding.aadhaar-ocr',
                $approval->document_upload_token_expires_at,
                [
                    'company' => $company->id,
                    'approval' => $approval->id,
                    'token' => $token,
                ]
            ),
            'pan_ocr_url' => URL::temporarySignedRoute(
                'candidate-onboarding.pan-ocr',
                $approval->document_upload_token_expires_at,
                [
                    'company' => $company->id,
                    'approval' => $approval->id,
                    'token' => $token,
                ]
            ),
        ];
    }

    /**
     * @return array{
     *     company: Company,
     *     user: User,
     *     application: JobApplication,
     *     approval: HiringApproval,
     *     url: string,
     *     submission: CandidateLoiSubmission,
     *     identity_document: CandidateLoiDocument
     * }
     */
    private function submitCandidateIdentityDocumentForReview(): array
    {
        $context = $this->createCandidateOffer();
        Storage::fake('local');

        $this->post($context['url'], $this->validSubmissionPayload($context))
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $context['submission'] = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $context['identity_document'] = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $context['submission']->id)
            ->where('document_type', 'identity_verification')
            ->firstOrFail();

        return $context;
    }

    private function createTenantBaseSchema(): void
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
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->decimal('total_experience_years', 5, 2)->nullable();
            $table->string('application_status')->default('submitted');
            $table->string('current_stage')->default('screening');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('tenant')->create('hiring_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('status')->default('pending');
            $table->decimal('approved_ctc', 12, 2)->nullable();
            $table->date('approved_joining_date')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->string('loi_sent_by_name')->nullable();
            $table->string('currency')->nullable();
            $table->text('approval_remarks')->nullable();
            $table->string('document_upload_token_hash', 64)->nullable()->unique();
            $table->dateTime('document_upload_token_expires_at')->nullable();
            $table->dateTime('loi_sent_at')->nullable();
            $table->dateTime('loi_send_failed_at')->nullable();
            $table->text('loi_send_error')->nullable();
            $table->json('required_documents_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::connection('tenant')->create('branch_user_access', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('status');
        });
        Schema::connection('tenant')->create('interview_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('interview_code');
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('round_type');
            $table->unsignedInteger('attempt_number')->default(1);
            $table->string('status')->default('scheduled');
            $table->string('round_status')->default('pending');
            $table->string('interviewer_name')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('interview_schedule_id');
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('interviewer_id');
            $table->decimal('score', 5, 2)->nullable();
            $table->string('result');
            $table->text('feedback')->nullable();
            $table->dateTime('evaluated_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluation_rounds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('interview_evaluation_id');
            $table->string('round_type');
            $table->unsignedBigInteger('evaluator_id')->nullable();
            $table->string('evaluator_name')->nullable();
            $table->unsignedInteger('total_rating')->nullable();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('status')->default('pending');
            $table->text('remarks')->nullable();
            $table->text('candidate_suitability')->nullable();
            $table->text('strengths')->nullable();
            $table->text('concerns')->nullable();
            $table->text('salary_recommendation')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluation_answers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('evaluation_round_id');
            $table->unsignedBigInteger('question_id')->nullable();
            $table->text('question_text');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('answer')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('job_application_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('job_application_id');
            $table->string('document_type');
            $table->string('original_name');
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('verification_status')->default('pending');
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->text('verification_remarks')->nullable();
            $table->timestamps();
        });
        DB::connection('tenant')->table('branches')->insert(['id' => 1, 'name' => 'Test Branch']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validSubmissionPayload(
        array $context,
        bool $manualReview = false,
        ?UploadedFile $identityDocument = null
    ): array {
        $identityDocument ??= UploadedFile::fake()->createWithContent(
            'identity.pdf',
            "%PDF-1.4\nCandidate identity document."
        );
        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->first();

        if ($submission === null) {
            $nextSubmissionId = (int) CandidateLoiSubmission::on('tenant')->max('id') + 1;
            $submission = new CandidateLoiSubmission([
                'application_id' => $context['application']->id,
                'hiring_approval_id' => $context['approval']->id,
                'company_id' => $context['company']->id,
                'status' => 'pending',
            ]);
            $submission->setAttribute('id', $nextSubmissionId);
        }

        $proofService = app(CandidateIdentityOcrProofService::class);
        $proof = $manualReview
            ? $proofService->issueManualReview($submission, $identityDocument, 'aadhaar')
            : $proofService->issueExtracted($submission, $identityDocument, 'aadhaar', [
                'name' => 'Test Candidate',
                'identifier' => '1234',
                'confidence' => 91.5,
            ]);
        $panDocument = UploadedFile::fake()->createWithContent(
            'pan.pdf',
            "%PDF-1.4\nCandidate PAN document."
        );
        $panProof = $proofService->issueExtracted($submission, $panDocument, 'pan', [
            'name' => 'Test Candidate',
            'identifier' => 'ABCDE1234F',
            'confidence' => 91.5,
        ]);

        $payload = [
            'identity_document' => $identityDocument,
            'pan_document' => $panDocument,
            'aadhaar_name' => $manualReview ? null : 'Test Candidate',
            'aadhaar_last_four' => $manualReview ? null : '1234',
            'aadhaar_ocr_proof' => $proof,
            'pan_name' => 'Test Candidate',
            'pan_number' => 'ABCDE1234F',
            'pan_ocr_proof' => $panProof,
            'bank_statement_combined' => UploadedFile::fake()->create('bank-statements.pdf', 100, 'application/pdf'),
            'consent' => '1',
        ];

        if ($manualReview) {
            $payload['aadhaar_manual_review_requested'] = '1';
        }

        return $payload;
    }
}
