<?php

namespace Tests\Feature\CompanyRealEstate;

use App\Jobs\SendHiringWorkflowEmail;
use App\Mail\CompanyRealEstate\CandidateEmploymentFormMail;
use App\Mail\CompanyRealEstate\CandidateLoiAndDocumentRequestMail;
use App\Mail\CompanyRealEstate\CandidateOfferLetterMail;
use App\Models\BgvCase;
use App\Models\BgvStatusHistory;
use App\Models\Candidate;
use App\Models\CandidateLoiDocument;
use App\Models\CandidateLoiSubmission;
use App\Models\CandidateOfferLetter;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeCodeSetting;
use App\Models\HiringApproval;
use App\Models\HiringWorkflowEmailLog;
use App\Models\InterviewRoundHistory;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\CompanyRealEstate\CandidateIdentityOcrProofService;
use App\Services\CompanyRealEstate\CandidateOfferLetterService;
use App\Services\CompanyRealEstate\EmployeeCodeGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BgvAutomationOfferLetterTest extends TestCase
{
    public function test_loi_48_hour_countdown_expiry_and_resend_flow(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 15);
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        // Scenario 1: Candidate has not submitted yet -> countdown running
        $this->travelTo('2026-12-09 10:30:00');
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.document_submission_status', 'pending')
            ->assertJsonPath('data.0.bgv_status', 'pending')
            ->assertJsonPath('data.0.loi_is_expired', false)
            ->assertJsonPath('data.0.loi_remaining_seconds', 47 * 3600 + 30 * 60);

        // Candidate opens link -> creates pending submission row
        $this->get($context['url'])->assertOk();

        // Scenario 3 & 4: After 48 hours without submission -> Expired, BGV not Rejected, expired token rejected
        $this->travelTo('2026-12-11 10:01:00');
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.document_submission_status', 'expired')
            ->assertJsonPath('data.0.loi_is_expired', true)
            ->assertJsonPath('data.0.can_resend_loi', true)
            ->assertJsonPath('data.0.bgv_status', 'pending');

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('expired', $submission->status);
        $this->assertNotNull($submission->expired_at);

        $this->get($context['url'])->assertStatus(410);
        $this->post($context['url'], [])->assertStatus(410);

        // Scenario 5: HR resends the form -> new token, new 48h countdown, previous logs & history preserved
        Mail::fake();
        $previousTokenHash = $context['approval']->fresh()->document_upload_token_hash;

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/resend-loi", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.document_submission_status', 'pending');

        $freshApproval = $context['approval']->fresh();
        $this->assertNotSame($previousTokenHash, $freshApproval->document_upload_token_hash);
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertNull($submission->fresh()->expired_at);
        $this->assertSame(
            now()->addHours(48)->timestamp,
            $freshApproval->document_upload_token_expires_at->timestamp
        );
        $this->assertSame(
            2,
            HiringWorkflowEmailLog::on('tenant')
                ->where('hiring_approval_id', $context['approval']->id)
                ->where('event_type', 'candidate_offer')
                ->count()
        );
        $this->assertTrue(
            InterviewRoundHistory::on('tenant')
                ->where('application_id', $context['application']->id)
                ->where('action', 'loi_form_resent')
                ->exists()
        );
        Mail::assertSent(CandidateLoiAndDocumentRequestMail::class);
    }

    public function test_candidate_submission_sets_documents_received_and_moves_bgv_to_in_progress(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 15, experienceYears: 0);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        Storage::fake('local');
        Queue::fake([SendHiringWorkflowEmail::class]);

        // Scenario 2, 6, 7, 8: Zero experience does not require previous offer letter
        $payload = $this->validSubmissionPayload($context, includePreviousOffer: false);
        $this->from($context['url'])
            ->post($context['url'], $payload)
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $submission = CandidateLoiSubmission::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('received', $submission->status);
        $this->assertNotNull($submission->submitted_at);

        $bgvCase = BgvCase::on('tenant')
            ->where('candidate_loi_submission_id', $submission->id)
            ->firstOrFail();
        $this->assertSame('in_progress', $bgvCase->status);
        $this->assertNotNull($bgvCase->started_at);

        // Documents received but not yet verified
        $this->assertSame(
            3,
            CandidateLoiDocument::on('tenant')
                ->where('candidate_loi_submission_id', $submission->id)
                ->where('verification_status', 'pending')
                ->count()
        );

        $this->assertTrue(
            BgvStatusHistory::on('tenant')
                ->where('bgv_case_id', $bgvCase->id)
                ->where('old_status', 'pending')
                ->where('new_status', 'in_progress')
                ->exists()
        );

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.document_submission_status', 'received')
            ->assertJsonPath('data.0.bgv_status', 'in_progress')
            ->assertJsonPath('stats.in_progress', 1)
            ->assertJsonPath('stats.pending', 0);
    }

    public function test_offer_letter_eligibility_based_on_bgv_approval_and_10_day_joining_window(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 20);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $bgvCase = $this->submitAndApproveBgv($context);

        // Scenario 10: 20 days away -> not eligible
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.bgv_status', 'approved')
            ->assertJsonPath('data.0.days_remaining', 20)
            ->assertJsonPath('data.0.offer_letter_status', 'not_eligible')
            ->assertJsonPath('data.0.offer_letter_eligible', false);

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertUnprocessable();

        // Scenario 11: 10 days away -> eligible
        $context['approval']->update(['approved_joining_date' => '2026-12-19']);
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.days_remaining', 10)
            ->assertJsonPath('data.0.offer_letter_status', 'eligible')
            ->assertJsonPath('data.0.offer_letter_eligible', true);

        // Scenario 12: 5 days away -> outside the configured four-day send window
        $context['approval']->update(['approved_joining_date' => '2026-12-14']);
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.days_remaining', 5)
            ->assertJsonPath('data.0.offer_letter_status', 'overdue')
            ->assertJsonPath('data.0.offer_letter_eligible', false);

        // Scenario 13: Joining date is today -> outside the configured send window
        $context['approval']->update(['approved_joining_date' => '2026-12-09']);
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.days_remaining', 0)
            ->assertJsonPath('data.0.offer_letter_status', 'overdue')
            ->assertJsonPath('data.0.offer_letter_eligible', false);

        // Scenario 14: Joining date has already passed -> overdue
        $context['approval']->update(['approved_joining_date' => '2026-12-08']);
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.days_remaining', -1)
            ->assertJsonPath('data.0.offer_letter_status', 'overdue')
            ->assertJsonPath('data.0.offer_letter_eligible', false);

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertUnprocessable();

        $this->assertSame('approved', $bgvCase->fresh()->status);
    }

    public function test_offer_letter_preview_send_duplicate_prevention_and_failure_retry(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);

        // Preview endpoint returns candidate/CTC/joining details + rendered email HTML
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/preview", $headers)
            ->assertOk()
            ->assertJsonPath('data.candidate_name', 'Test Candidate')
            ->assertJsonPath('data.designation', 'Test Designation')
            ->assertJsonPath('data.company', 'Test Company')
            ->assertJsonPath('data.offer_letter_eligible', true);

        // Scenario 15: Send offer letter successfully
        Mail::fake();
        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.offer_letter_status', 'sent')
            ->assertJsonPath('data.offer_letter_email_status', 'sent');

        Mail::assertSent(CandidateOfferLetterMail::class);
        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame('experienced', $offer->offer_type);
        $this->assertSame('awaiting_response', $offer->status);
        $this->assertSame('sent', $offer->email_status);
        $this->assertNotNull($offer->pdf_path);
        $this->assertStringContainsString('Test Branch, 200 Branch Road', $offer->placeholder_values['reporting_location']);
        $approval = $context['approval']->fresh();
        $this->assertNotNull($approval->offer_letter_sent_at);
        $this->assertSame('sent', $approval->offer_letter_email_status);
        $this->assertNotNull($approval->offer_letter_reference);
        $this->assertSame(
            1,
            CandidateOfferLetter::on('tenant')->where('hiring_approval_id', $approval->id)->count()
        );

        // Scenario 16: Duplicate send prevented (409), explicit resend allowed
        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertStatus(409);

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/resend", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.offer_letter_email_status', 'sent');

        $offerLetters = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $approval->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $offerLetters);
        $this->assertSame('withdrawn', $offerLetters->first()->status);
        $this->assertSame('awaiting_response', $offerLetters->last()->status);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/approvals/{$approval->id}/offer-letter/history", $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $offerLetters->last()->id)
            ->assertJsonPath('data.0.status', 'awaiting_response')
            ->assertJsonPath('data.0.has_pdf', true)
            ->assertJsonMissingPath('data.0.pdf_path')
            ->assertJsonPath('data.1.id', $offerLetters->first()->id)
            ->assertJsonPath('data.1.status', 'withdrawn');

        $this->assertTrue(
            InterviewRoundHistory::on('tenant')
                ->where('application_id', $context['application']->id)
                ->where('action', 'offer_letter_resent')
                ->exists()
        );

        // Scenario 17: Failure status & authorized retry without duplicate email log records
        $emailLog = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $approval->id)
            ->where('event_type', 'candidate_offer_letter')
            ->latest('id')
            ->firstOrFail();

        $job = new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $emailLog->id,
            (int) $context['application']->id,
            (int) $approval->id
        );
        $job->failed(new \RuntimeException('SMTP connection refused'));

        $this->assertSame('failed', $approval->fresh()->offer_letter_email_status);
        $this->assertSame('SMTP connection refused', $approval->fresh()->offer_letter_error);

        $beforeRetryCount = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $approval->id)
            ->where('event_type', 'candidate_offer_letter')
            ->count();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$approval->id}/offer-letter/send", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.offer_letter_email_status', 'sent');

        $afterRetryCount = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $approval->id)
            ->where('event_type', 'candidate_offer_letter')
            ->count();

        $this->assertSame($beforeRetryCount, $afterRetryCount);
        $this->assertSame(
            2,
            CandidateOfferLetter::on('tenant')->where('hiring_approval_id', $approval->id)->count()
        );
        $this->assertNull($approval->fresh()->offer_letter_error);
    }

    public function test_zero_experience_candidate_uses_the_fresher_template(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8, experienceYears: 0);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $bgvCase = $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();

        $this->assertSame('fresher', $offer->offer_type);
        $this->assertSame(850000.0, (float) $offer->annual_ctc);
    }

    public function test_candidate_offer_preparation_inlines_the_configured_signature_image(): void
    {
        Storage::fake('public');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8, experienceYears: 0);
        $signaturePath = UploadedFile::fake()->createWithContent(
            'signature.jpg',
            base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAFU/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9k=', true)
        )->store("offer-letter-signatures/{$context['company']->id}", 'public');

        $template = DB::connection('tenant')
            ->table('offer_letter_templates')
            ->where('company_id', $context['company']->id)
            ->where('template_type', 'fresher')
            ->first();
        $templateVersion = DB::connection('tenant')
            ->table('offer_letter_template_versions')
            ->where('offer_letter_template_id', $template->id)
            ->orderByDesc('version')
            ->first();
        DB::connection('tenant')
            ->table('offer_letter_template_versions')
            ->where('id', $templateVersion->id)
            ->update(['authorized_person_signature_path' => $signaturePath]);

        $prepared = app(CandidateOfferLetterService::class)->prepare(
            $context['company'],
            $context['application'],
            $context['approval'],
            'UTC'
        );

        $this->assertStringContainsString('data:image/jpeg;base64,', $prepared['rendered_content_html']);
        $this->assertArrayNotHasKey('authorized_person_signature', $prepared['placeholder_values']);
    }

    public function test_trainee_employment_type_uses_fresher_template_before_experience_classification(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(
            joiningDaysFromNow: 8,
            experienceYears: 2,
            employmentType: 'Trainee'
        );
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $templateVersion = DB::connection('tenant')
            ->table('offer_letter_template_versions')
            ->where('id', $offer->template_version_id)
            ->firstOrFail();

        $this->assertSame('fresher', $offer->offer_type);
        $this->assertSame('Trainee Candidate Offer Letter', $templateVersion->name);
        $this->assertStringContainsString('TRAINEE CANDIDATE', $templateVersion->content_html);
    }

    public function test_internship_employment_type_takes_priority_over_experience(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(
            joiningDaysFromNow: 8,
            experienceYears: 7,
            employmentType: 'Internship'
        );
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();

        $this->assertSame('intern', $offer->offer_type);
        $this->assertNull($offer->annual_ctc);
        $this->assertSame(25000.0, (float) $offer->stipend_amount);
        $this->assertSame('3 months', $offer->internship_duration);
        Mail::assertSent(CandidateOfferLetterMail::class, function (CandidateOfferLetterMail $mail): bool {
            $this->assertSame('intern', $mail->offerType);
            $this->assertNotNull($mail->pdfPath);
            $this->assertCount(1, $mail->attachments());

            return str_starts_with($mail->envelope()->subject, 'Internship Offer');
        });
    }

    public function test_candidate_can_accept_or_decline_once_and_offer_expires_after_48_hours(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $this->assertSame(
            $offer->sent_at?->copy()->addHours(48)->toDateTimeString(),
            $offer->response_expires_at?->toDateTimeString()
        );
        $emailLog = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->where('event_type', 'candidate_offer_letter')
            ->firstOrFail();
        $metadata = $emailLog->metadata;
        $acceptUrl = Crypt::decryptString($metadata['accept_url_encrypted']);
        $responsePath = parse_url($acceptUrl, PHP_URL_PATH);

        $this->assertIsString($responsePath);
        $this->get($acceptUrl)
            ->assertOk()
            ->assertSee('Confirm acceptance')
            ->assertDontSee('Choose decline instead')
            ->assertDontSee('Offer reference');

        $this->post($responsePath, [
            'decision' => 'accepted',
            'remarks' => '',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'remarks' => 'The remarks field is required.',
            ]);
        $this->assertSame('awaiting_response', $offer->fresh()->status);

        $this->post($responsePath, [
            'decision' => 'accepted',
            'remarks' => 'I accept the offer.',
        ])->assertOk()
            ->assertSee('Your offer response has been recorded.');

        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertSame('I accept the offer.', $offer->fresh()->response_remarks);
        $this->post($responsePath, [
            'decision' => 'declined',
            'remarks' => 'I decline the offer.',
        ])->assertStatus(409);

        $this->assertDatabaseHas('interview_round_history', [
            'application_id' => $context['application']->id,
            'action' => 'candidate_offer_letter_accepted',
        ], 'tenant');

        $secondContext = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $secondHeaders = ['X-Company-Id' => (string) $secondContext['company']->id];
        $this->submitAndApproveBgv($secondContext);
        $this->actingAs($secondContext['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$secondContext['approval']->id}/offer-letter/send", [], $secondHeaders)
            ->assertOk();

        $secondOffer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $secondContext['approval']->id)
            ->firstOrFail();
        $secondLog = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $secondContext['approval']->id)
            ->where('event_type', 'candidate_offer_letter')
            ->firstOrFail();
        $expiryUrl = Crypt::decryptString($secondLog->metadata['accept_url_encrypted']);
        $this->travelTo('2026-12-11 10:00:00');
        $this->actingAs($secondContext['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $secondHeaders)
            ->assertOk()
            ->assertJsonPath('data.0.offer_letter_response_status', 'acceptance_expired');
        $this->get($expiryUrl)
            ->assertOk()
            ->assertSee('This offer response link has expired');
        $this->assertSame('acceptance_expired', $secondOffer->fresh()->status);
    }

    public function test_candidate_decline_and_remarks_are_visible_in_bgv_history(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $bgvCase = $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $emailLog = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->where('event_type', 'candidate_offer_letter')
            ->firstOrFail();
        $declineUrl = Crypt::decryptString($emailLog->metadata['decline_url_encrypted']);
        $responsePath = parse_url($declineUrl, PHP_URL_PATH);

        $this->get($declineUrl)
            ->assertOk()
            ->assertSee('Confirm decline')
            ->assertDontSee('Choose accept instead');
        $this->post($responsePath, [
            'decision' => 'declined',
            'remarks' => 'I am unable to join at this time.',
        ])->assertOk()->assertSee('Your offer response has been recorded.');

        $this->assertSame(
            'declined',
            CandidateOfferLetter::on('tenant')
                ->where('hiring_approval_id', $context['approval']->id)
                ->value('status')
        );
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/hiring-process/bgv', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.offer_letter_response_status', 'declined')
            ->assertJsonPath('data.0.offer_letter_response_remarks', 'I am unable to join at this time.');

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/hiring-process/bgv/{$bgvCase->id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.loi.approval_id', $context['approval']->id)
            ->assertJsonPath('data.loi.offer_letter_response_status', 'declined')
            ->assertJsonPath('data.loi.offer_letter_response_remarks', 'I am unable to join at this time.')
            ->assertJsonPath('data.loi.offer_letter_has_pdf', true)
            ->assertJsonPath('data.loi.approved_joining_date', $context['approval']->approved_joining_date->format('Y-m-d'))
            ->assertJsonPath('data.permissions.can_manage_offer_letters', true);
    }

    public function test_candidate_can_accept_branchless_offer_and_history_records_a_null_branch(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $offer->update(['branch_id' => null]);

        $emailLog = HiringWorkflowEmailLog::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->where('event_type', 'candidate_offer_letter')
            ->firstOrFail();
        $acceptUrl = Crypt::decryptString($emailLog->metadata['accept_url_encrypted']);

        $this->post(parse_url($acceptUrl, PHP_URL_PATH), [
            'decision' => 'accepted',
            'remarks' => 'Accepted for the Head Office role.',
        ])->assertOk()
            ->assertSee('Your offer response has been recorded.');

        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertDatabaseHas('interview_round_history', [
            'application_id' => $context['application']->id,
            'company_id' => $context['company']->id,
            'branch_id' => null,
            'action' => 'candidate_offer_letter_accepted',
        ], 'tenant');
    }

    public function test_offer_pdf_requires_company_authentication_and_is_company_scoped(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8);
        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson("/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send", [], $headers)
            ->assertOk();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('hiring_approval_id', $context['approval']->id)
            ->firstOrFail();
        $viewUrl = "/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/{$offer->id}/view";
        $downloadUrl = "/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/{$offer->id}/download";

        auth()->forgetGuards();
        $this->getJson($viewUrl, $headers)->assertUnauthorized();

        $this->actingAs($context['admin'], 'sanctum')
            ->get($viewUrl, $headers)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($context['admin'], 'sanctum')
            ->get($downloadUrl, $headers)
            ->assertOk()
            ->assertDownload($offer->reference.'.pdf');

        $otherCompany = Company::create([
            'name' => 'Other Company',
            'code' => 'BGV-OTHER',
            'email' => 'hr@othercompany.test',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $this->actingAs($context['admin'], 'sanctum')
            ->get($viewUrl, ['X-Company-Id' => (string) $otherCompany->id])
            ->assertForbidden();
    }

    public function test_candidate_create_context_selects_designation_grade_and_returns_full_pan(): void
    {
        $prepared = $this->createSentCandidateOffer();
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        Queue::fake([SendHiringWorkflowEmail::class]);
        $offer->update(['status' => 'accepted']);

        Schema::connection('tenant')->table('branches', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable();
        });
        $this->migrateCandidateTables();
        Schema::connection('tenant')->create('grades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('department_id');
            $table->string('grade_code');
            $table->string('grade_name');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::connection('tenant')->create('grade_designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('grade_id');
            $table->unsignedBigInteger('designation_id');
            $table->timestamps();
        });

        $gradeId = DB::connection('tenant')->table('grades')->insertGetId([
            'company_id' => $context['company']->id,
            'department_id' => 1,
            'grade_code' => 'G1',
            'grade_name' => 'Grade One',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::connection('tenant')->table('grade_designations')->insert([
            'grade_id' => $gradeId,
            'designation_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson(
                "/api/company/candidates/offers/{$offer->id}/create",
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk()
            ->assertJsonPath('data.grade_id', $gradeId)
            ->assertJsonPath('data.grades.0.id', $gradeId)
            ->assertJsonPath('data.pan_last_four', '234F')
            ->assertJsonPath('data.pan_number', 'ABCDE1234F')
            ->assertJsonPath('data.employment_type', 'Full-time');
    }

    public static function candidateExperienceEmploymentTypes(): array
    {
        return [
            'zero experience creates an intern' => [0.0, 'Intern'],
            'below one year creates a trainee' => [0.5, 'Trainee'],
            'one year or more creates a full-time employee' => [1.0, 'Full-time'],
        ];
    }

    #[DataProvider('candidateExperienceEmploymentTypes')]
    public function test_candidate_context_derives_employment_type_from_experience(float $experienceYears, string $employmentType): void
    {
        $prepared = $this->createSentCandidateOffer($experienceYears);
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        $offer->update(['status' => 'accepted']);
        Schema::connection('tenant')->table('branches', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable();
        });
        $this->migrateCandidateTables();
        Schema::connection('tenant')->create('grades', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('department_id');
            $table->string('grade_code');
            $table->string('grade_name');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::connection('tenant')->create('grade_designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('grade_id');
            $table->unsignedBigInteger('designation_id');
            $table->timestamps();
        });

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson(
                "/api/company/candidates/offers/{$offer->id}/create",
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk()
            ->assertJsonPath('data.employment_type', $employmentType);
    }

    public function test_candidate_employee_login_is_created_in_tenant_and_can_be_updated(): void
    {
        $prepared = $this->createSentCandidateOffer();
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        $offer->update(['status' => 'accepted']);
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table): void {
            $table->unsignedBigInteger('candidate_id')->nullable();
            $table->timestamp('promoted_to_candidate_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });
        $this->migrateCandidateTables();
        (require base_path('database/migrations/tenant/2026_12_15_160138_create_candidate_joining_date_histories_table.php'))->up();
        $this->migrateEmployeeTables();

        Candidate::on('tenant')->create([
            'company_id' => $context['company']->id,
            'branch_id' => $offer->branch_id ?: $context['application']->branch_id,
            'application_id' => 900000001,
            'offer_letter_id' => 900000001,
            'candidate_name' => 'Existing Candidate',
            'email' => 'candidate@example.test',
            'phone' => '9876543210',
            'joining_date' => $offer->joining_date->toDateString(),
            'created_by' => $context['admin']->id,
        ]);

        $candidateInput = [
            'offer_letter_id' => $offer->id,
            'email' => 'candidate@example.test',
            'phone' => '9876543210',
            'address' => '22 Candidate Street',
            'experience_years' => 2,
            'experience_months' => 0,
            'department_id' => 1,
            'designation_id' => 1,
            'employment_type' => 'Full-time',
            'joining_date' => $offer->joining_date->toDateString(),
            'reporting_manager_id' => $context['admin']->id,
            'login_email' => 'candidate.employee@example.test',
            'password' => '12345678',
        ];

        $missingPasswordInput = $candidateInput;
        unset($missingPasswordInput['password']);
        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/candidates', $missingPasswordInput, ['X-Company-Id' => (string) $context['company']->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->assertFalse(User::on('landlord')->where('email', 'candidate.employee@example.test')->exists());

        $candidateInput['password'] = '12345678';
        $response = $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/candidates', $candidateInput, ['X-Company-Id' => (string) $context['company']->id]);

        $response->assertCreated()
            ->assertJsonPath('data.candidate_code', 'CAND-2026-0001')
            ->assertJsonPath('data.employee_code', null)
            ->assertJsonMissingPath('data.password');

        $candidate = Candidate::on('tenant')->where('offer_letter_id', $offer->id)->firstOrFail();
        $this->assertSame(
            2,
            Candidate::on('tenant')->where('email', 'candidate@example.test')->count()
        );
        $employee = Employee::on('tenant')->where('email', 'testcandidate@maxusindia.com')->firstOrFail();
        $invitationLog = HiringWorkflowEmailLog::on('tenant')
            ->where('application_id', $context['application']->id)
            ->where('event_type', 'candidate_employment_form_invitation')
            ->where('recipient', 'candidate@example.test')
            ->firstOrFail();
        $formUrl = Crypt::decryptString($invitationLog->metadata['form_url_encrypted']);
        $expiryDifference = $employee->created_at->diffInSeconds($employee->employment_form_token_expires_at);
        $this->assertLessThanOrEqual(1, abs($expiryDifference - (48 * 60 * 60)));
        parse_str((string) parse_url($formUrl, PHP_URL_QUERY), $formQuery);
        $this->assertSame(
            (string) $employee->employment_form_token_expires_at->timestamp,
            $formQuery['expires']
        );
        $this->assertNull($employee->employee_code);
        $this->assertNotSame(
            basename(parse_url($formUrl, PHP_URL_PATH)),
            $employee->employment_form_token_hash
        );
        $this->get($formUrl)
            ->assertOk()
            ->assertSee('Personal Details')
            ->assertSee('Employment Details')
            ->assertSee('2 years, 0 months')
            ->assertHeader('Cache-Control', 'no-store, private');
        $employee->refresh();
        $this->assertSame('pending', $employee->status);
        $this->assertStringNotContainsString($formUrl, json_encode($invitationLog->metadata));
        (new SendHiringWorkflowEmail(
            (int) $context['company']->id,
            (int) $invitationLog->id,
            (int) $context['application']->id,
            null
        ))->handle();

        $this->from($formUrl)
            ->post($formUrl, [
                'aadhaar_number' => '123456789012',
                'pan_number' => 'ABCDE1234F',
                'previous_employments_count' => 1,
                'previous_employments' => [[
                    'company_name' => 'Previous Employer Ltd',
                    'start_date' => '2021-01-01',
                    'end_date' => '2023-12-31',
                    'last_ctc' => '75000',
                    'notice_period_served' => '30 days',
                    'reason_for_leaving' => 'Career growth',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'father_mother_name',
                'blood_group',
                'alternate_mobile',
                'current_pincode',
                'bank_name',
                'account_number',
                'ifsc_code',
                'bank_branch',
                'emergency_contact_address',
                'emergency_contact_city',
                'emergency_contact_pincode',
                'photo',
                'education_certificate',
                'cancelled_cheque',
                'previous_employments.0.designation',
            ]);
        $this->assertNull(session()->getOldInput('aadhaar_number'));
        $this->assertNull(session()->getOldInput('pan_number'));
        $this->assertNull(session()->getOldInput('account_number'));

        Storage::fake('local');
        $employmentForm = [
            'father_mother_name' => 'Parent Name',
            'date_of_birth' => '1990-05-10',
            'gender' => 'Prefer not to say',
            'marital_status' => 'Single',
            'nationality' => 'Indian',
            'blood_group' => 'O+',
            'alternate_mobile' => '9876543212',
            'highest_education' => 'Bachelor of Engineering',
            'current_address_line' => '22 Candidate Street',
            'current_city' => 'Chennai',
            'current_pincode' => '600001',
            'permanent_address_line' => '22 Candidate Street',
            'permanent_city' => 'Chennai',
            'permanent_pincode' => '600001',
            'previous_employments_count' => 2,
            'previous_employments' => [
                [
                    'company_name' => 'Previous Employer Ltd',
                    'designation' => 'Previous Engineer',
                    'start_date' => '2021-01-01',
                    'end_date' => '2023-12-31',
                    'last_ctc' => '75000',
                    'notice_period_served' => '30 days',
                    'reason_for_leaving' => 'Career growth',
                ],
                [
                    'company_name' => 'Earlier Employer Ltd',
                    'designation' => 'Junior Engineer',
                    'start_date' => '2019-01-01',
                    'end_date' => '2020-12-31',
                    'last_ctc' => '50000',
                    'notice_period_served' => '15 days',
                    'reason_for_leaving' => 'Better opportunity',
                ],
            ],
            'employee_code' => 'EMP-SPOOFED',
            'uan' => '123456789012',
            'passport_number' => 'P1234567',
            'esic_number' => '1234567890',
            'bank_name' => 'Example Bank',
            'account_number' => '1234567890',
            'ifsc_code' => 'ABCD0123456',
            'bank_branch' => 'Chennai Main',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_number' => '9876543211',
            'emergency_contact_relationship' => 'Sibling',
            'emergency_contact_address' => '8 Emergency Road',
            'emergency_contact_city' => 'Chennai',
            'emergency_contact_pincode' => '600002',
            'photo' => UploadedFile::fake()->create('photo.png', 100, 'image/png'),
            'education_certificate' => UploadedFile::fake()->create('education.pdf', 100, 'application/pdf'),
            'cancelled_cheque' => UploadedFile::fake()->create('cheque.pdf', 100, 'application/pdf'),
            'relieving_letter' => UploadedFile::fake()->create('relieving.pdf', 100, 'application/pdf'),
        ];
        $invalidNumericFields = $employmentForm;
        $invalidNumericFields['current_pincode'] = '60AB01';
        $invalidNumericFields['account_number'] = '12345ABC';
        $this->from($formUrl)
            ->post($formUrl, $invalidNumericFields)
            ->assertRedirect()
            ->assertSessionHasErrors(['current_pincode', 'account_number']);

        $mismatchedPreviousEmploymentCount = $employmentForm;
        array_pop($mismatchedPreviousEmploymentCount['previous_employments']);
        $this->from($formUrl)
            ->post($formUrl, $mismatchedPreviousEmploymentCount)
            ->assertRedirect()
            ->assertSessionHasErrors('previous_employments_count');

        $missingRelievingLetter = $employmentForm;
        unset($missingRelievingLetter['relieving_letter']);
        $this->from($formUrl)
            ->post($formUrl, $missingRelievingLetter)
            ->assertRedirect()
            ->assertSessionHasErrors('relieving_letter');

        $this->post($formUrl, $employmentForm)
            ->assertOk()
            ->assertSee('submitted successfully');

        $employee->refresh();
        $this->assertSame('in_progress', $employee->status);
        $this->assertSame('MAXUS0001', $employee->employee_code);
        $this->assertSame('candidate@example.test', $employee->personal_email);
        $this->assertArrayNotHasKey('aadhaar_number', $employee->employment_profile);
        $this->assertArrayNotHasKey('pan_number', $employee->employment_profile);
        $this->assertSame('2021-01-01', $employee->employment_profile['previous_employment_start_date']);
        $this->assertSame('2023-12-31', $employee->employment_profile['previous_employment_end_date']);
        $this->assertSame(2, $employee->employment_profile['previous_employments_count']);
        $this->assertSame(
            'Earlier Employer Ltd',
            $employee->employment_profile['previous_employments'][1]['company_name']
        );
        $this->assertSame('600002', $employee->employment_profile['emergency_contact_pincode']);
        $this->assertNotNull($employee->employment_form_submitted_at);
        $this->assertNull($employee->employment_form_token_hash);
        $this->assertSame(
            ['cancelled_cheque', 'education_certificate', 'photo', 'relieving_letter'],
            $employee->documents()->orderBy('document_type')->pluck('document_type')->all()
        );
        foreach ($employee->documents as $document) {
            Storage::disk('local')->assertExists($document->path);
        }
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'event_type' => 'candidate_employment_form_submitted',
            'recipient' => 'candidate@example.test',
        ], 'tenant');
        $this->assertDatabaseHas('hiring_workflow_email_logs', [
            'event_type' => 'candidate_employment_form_submitted',
            'recipient' => $context['admin']->email,
        ], 'tenant');
        $submissionLogs = HiringWorkflowEmailLog::on('tenant')
            ->where('application_id', $context['application']->id)
            ->where('event_type', 'candidate_employment_form_submitted')
            ->get();
        foreach ($submissionLogs as $submissionLog) {
            (new SendHiringWorkflowEmail(
                (int) $context['company']->id,
                (int) $submissionLog->id,
                (int) $context['application']->id,
                null
            ))->handle();
        }
        $this->assertCount(3, Mail::sent(CandidateEmploymentFormMail::class));
        $this->get($formUrl)
            ->assertStatus(410)
            ->assertViewIs('candidate-employment-form-expired')
            ->assertSee('This secure link has expired or has already been used.')
            ->assertDontSee('Symfony\\Component\\HttpKernel\\Exception\\HttpException');

        $reviewedAt = now();
        $kycDocuments = CandidateLoiDocument::on('tenant')
            ->where('candidate_loi_submission_id', $candidate->loi_submission_id)
            ->whereIn('document_type', ['identity_verification', 'pan_card'])
            ->get()
            ->keyBy('document_type');
        $kycDocuments->each(fn (CandidateLoiDocument $document) => $document->update([
            'verification_status' => 'verified',
            'carefully_reviewed' => true,
            'verified_by' => $context['admin']->id,
            'verified_at' => $reviewedAt,
            'reviewed_by' => $context['admin']->id,
            'reviewed_at' => $reviewedAt,
            'verification_remarks' => 'Reviewed and verified.',
        ]));

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/candidates/{$candidate->id}?edit=1", [
                'X-Company-Id' => (string) $context['company']->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.candidate.suggested_login_email', 'testcandidate@maxusindia.com');

        $this->assertModelExists($candidate);
        $this->assertSame('pending', $candidate->candidate_status);
        $this->assertNull($candidate->login_user_id);
        $this->assertSame('activation_pending', $candidate->account_status);
        $this->assertSame($candidate->id, $employee->candidate_id);
        $this->assertSame('in_progress', $employee->status);
        $this->assertTrue(Hash::check('12345678', $employee->password));
        $this->assertTrue($employee->must_change_password);
        $this->assertFalse(User::on('landlord')->where('email', 'testcandidate@maxusindia.com')->exists());
        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/candidates', $candidateInput, ['X-Company-Id' => (string) $context['company']->id])
            ->assertCreated()
            ->assertJsonPath('data.id', $candidate->id);
        $this->assertDatabaseHas('candidate_joining_date_histories', [
            'candidate_id' => $candidate->id,
            'new_joining_date' => $offer->joining_date->toDateString(),
        ], 'tenant');

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/candidates', ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.0.candidate_status', 'pending')
            ->assertJsonMissingPath('data.0.pan_number');

        DB::connection('tenant')->table('branch_user_access')->updateOrInsert([
            'company_id' => $context['company']->id,
            'branch_id' => $candidate->branch_id,
            'user_id' => $context['admin']->id,
        ], ['status' => 'active']);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/candidates/{$candidate->id}", ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.candidate.pan_number', 'ABCDE1234F')
            ->assertJsonPath('data.kyc_documents.aadhaar.id', $kycDocuments->get('identity_verification')->id)
            ->assertJsonPath('data.kyc_documents.aadhaar.verification_status', 'verified')
            ->assertJsonPath('data.kyc_documents.aadhaar.reviewer_name', 'HR Admin')
            ->assertJsonPath('data.kyc_documents.aadhaar.remarks', 'Reviewed and verified.')
            ->assertJsonPath('data.kyc_documents.pan.verification_status', 'verified')
            ->assertJsonMissingPath('data.kyc_documents.pan.file_path')
            ->assertJsonPath('data.reporting_managers.0.id', $context['admin']->id)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/employees?search=testcandidate%40maxusindia.com', ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.0.candidate_id', $candidate->id)
            ->assertJsonPath('data.0.email', 'testcandidate@maxusindia.com')
            ->assertJsonPath('data.0.candidate_status', 'pending')
            ->assertJsonPath('data.0.account_status', 'in_progress')
            ->assertJsonPath('data.0.employee_code', $employee->employee_code)
            ->assertJsonPath('data.0.employee_status', 'in_progress')
            ->assertJsonPath('data.0.login_status', 'activation_pending')
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonPath('pagination.total', 1);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson('/api/company/employees?search='.$employee->employee_code, ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.0.employee_id', $employee->id);

        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/employees/{$employee->id}", ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.employee.employee_code', $employee->employee_code)
            ->assertJsonPath('data.employee.personal_email', 'candidate@example.test')
            ->assertJsonPath('data.personal_details.father_mother_name', 'Parent Name')
            ->assertJsonPath('data.personal_details.current_pincode', '600001')
            ->assertJsonPath('data.bank_work_details.account_number', '1234567890')
            ->assertJsonPath('data.previous_employments.0.company_name', 'Previous Employer Ltd')
            ->assertJsonPath('data.previous_employments.1.company_name', 'Earlier Employer Ltd')
            ->assertJsonPath('data.emergency_contact_details.emergency_contact_city', 'Chennai')
            ->assertJsonPath('data.documents.0.document_type', 'cancelled_cheque')
            ->assertJsonMissingPath('data.personal_details.aadhaar_number')
            ->assertJsonMissingPath('data.employee.password')
            ->assertHeader('Cache-Control', 'no-store, private');

        $educationDocument = $employee->documents()
            ->where('document_type', 'education_certificate')
            ->firstOrFail();
        $this->actingAs($context['admin'], 'sanctum')
            ->get(
                "/api/company/employees/{$employee->id}/documents/{$educationDocument->id}/view?company_id={$context['company']->id}",
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->postJson('/api/employee/login', [
            'company_code' => $context['company']->code,
            'email' => 'testcandidate@maxusindia.com',
            'password' => 'WrongPassword123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $loginResponse = $this->postJson('/api/employee/login', [
            'company_code' => $context['company']->code,
            'email' => 'testcandidate@maxusindia.com',
            'password' => '12345678',
        ]);
        $loginResponse->assertOk()
            ->assertJsonPath('user.user_type', 'Employee')
            ->assertJsonPath('user.status', 'in_progress')
            ->assertJsonPath('user.must_change_password', true)
            ->assertJsonMissingPath('user.password');

        $employeeToken = $loginResponse->json('token');
        $secondEmployeeToken = $this->postJson('/api/employee/login', [
            'company_code' => $context['company']->code,
            'email' => 'testcandidate@maxusindia.com',
            'password' => '12345678',
        ])->assertOk()->json('token');
        $employeeHeaders = [
            'Authorization' => 'Bearer '.$employeeToken,
            'X-Company-Code' => $context['company']->code,
        ];
        $this->getJson('/api/employee/me', $employeeHeaders)
            ->assertStatus(423)
            ->assertJsonPath('must_change_password', true);
        $this->postJson('/api/employee/change-password', [
            'current_password' => '12345678',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ], $employeeHeaders)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/employee/change-password', [
            'current_password' => '00000000',
            'password' => 'SecureNewCandidate123!',
            'password_confirmation' => 'SecureNewCandidate123!',
        ], $employeeHeaders)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
        $this->postJson('/api/employee/change-password', [
            'current_password' => '12345678',
            'password' => 'SecureNewCandidate123!',
            'password_confirmation' => 'SecureNewCandidate123!',
        ], $employeeHeaders)
            ->assertOk()
            ->assertJsonPath('must_change_password', false);
        $employee->refresh();
        $this->assertFalse($employee->must_change_password);
        $this->assertTrue(Hash::check('SecureNewCandidate123!', $employee->password));
        $this->getJson('/api/employee/me', $employeeHeaders)
            ->assertOk()
            ->assertJsonPath('employee.email', 'testcandidate@maxusindia.com')
            ->assertJsonPath('employee.status', 'in_progress')
            ->assertJsonPath('employee.must_change_password', false)
            ->assertJsonMissingPath('employee.password');
        $this->getJson('/api/employee/me', [
            'Authorization' => 'Bearer '.$secondEmployeeToken,
            'X-Company-Code' => $context['company']->code,
        ])->assertUnauthorized();
        $this->getJson('/api/employee/me', [
            'Authorization' => 'Bearer '.$employeeToken,
            'X-Company-Code' => 'ANOTHER-COMPANY',
        ])->assertNotFound();

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson("/api/company/candidates/{$candidate->id}", [
                'reporting_manager_id' => $context['admin']->id,
                'password' => '49382617',
                'password_confirmation' => '49382617',
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk()
            ->assertJsonPath('data.login_email', 'testcandidate@maxusindia.com')
            ->assertJsonMissingPath('data.password');

        $candidate->refresh();
        $employee->refresh();
        $this->assertSame('testcandidate@maxusindia.com', $candidate->login_email);
        $this->assertSame($context['admin']->id, $candidate->reporting_manager_id);
        $this->assertSame($context['admin']->email, $candidate->reporting_manager_email);
        $this->assertSame('testcandidate@maxusindia.com', $employee->email);
        $this->assertTrue(Hash::check('49382617', $employee->password));
        $this->assertTrue($employee->must_change_password);
        $this->assertFalse(User::on('landlord')->where('email', 'testcandidate@maxusindia.com')->exists());

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson("/api/company/candidates/{$candidate->id}", [
                'reporting_manager_id' => $context['admin']->id,
            ], ['X-Company-Id' => (string) $context['company']->id])
            ->assertOk();

        $employee->refresh();
        $this->assertTrue(Hash::check('49382617', $employee->password));
        $this->assertTrue($employee->must_change_password);
    }

    public function test_employee_code_prefix_update_preserves_the_sequence_and_existing_codes(): void
    {
        $context = $this->createApprovedLoiOffer();
        $this->migrateEmployeeTables();
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        $employee = Employee::on('tenant')->create([
            'company_id' => $context['company']->id,
            'name' => 'Existing Employee',
            'email' => 'existing.employee@example.test',
            'password' => 'TemporaryPass123!',
            'status' => 'pending',
        ]);

        app(EmployeeCodeGenerator::class)
            ->assign($employee, $context['company']);
        $this->assertSame('MAXUS0001', $employee->fresh()->employee_code);

        $this->actingAs($context['admin'], 'sanctum')
            ->putJson(
                '/api/company/employee-code-settings',
                ['code_prefix' => 'inv'],
                $headers
            )
            ->assertOk()
            ->assertJsonPath('data.settings.code_prefix', 'INV')
            ->assertJsonPath('data.settings.next_number', 2)
            ->assertJsonPath('data.preview', 'INV0002');

        $this->assertSame('MAXUS0001', $employee->fresh()->employee_code);
        $this->assertSame(
            1,
            EmployeeCodeSetting::on('tenant')
                ->where('company_id', $context['company']->id)
                ->count()
        );
    }

    public function test_candidate_login_email_is_generated_and_temporary_password_is_hashed(): void
    {
        $prepared = $this->createSentCandidateOffer();
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        $offer->update(['status' => 'accepted']);

        Schema::connection('tenant')->table('job_applications', function (Blueprint $table): void {
            $table->unsignedBigInteger('candidate_id')->nullable();
            $table->timestamp('promoted_to_candidate_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });
        $this->migrateCandidateTables();
        (require base_path('database/migrations/tenant/2026_12_15_160138_create_candidate_joining_date_histories_table.php'))->up();
        $this->migrateEmployeeTables();
        Schema::connection('tenant')->create('grade_designations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('grade_id');
            $table->unsignedBigInteger('designation_id');
        });

        $landlordConnection = config('multitenancy.landlord_database_connection_name');
        DB::connection($landlordConnection)->table('employee_login_email_reservations')->insert([
            'email' => 'testcandidate@maxusindia.com',
            'company_id' => 999,
            'candidate_id' => 999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = ['X-Company-Id' => (string) $context['company']->id];
        $this->actingAs($context['admin'], 'sanctum')
            ->getJson("/api/company/candidates/offers/{$offer->id}/create", $headers)
            ->assertOk()
            ->assertJsonPath('data.suggested_login_email', 'testcandidate1@maxusindia.com');

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson('/api/company/candidates', [
                'offer_letter_id' => $offer->id,
                'email' => 'candidate@example.test',
                'phone' => '9876543210',
                'experience_years' => 2,
                'experience_months' => 0,
                'department_id' => 1,
                'designation_id' => 1,
                'joining_date' => $offer->joining_date->toDateString(),
                'reporting_manager_id' => $context['admin']->id,
                'password' => '75316482',
                'password_confirmation' => '75316482',
            ], $headers)
            ->assertCreated()
            ->assertJsonMissingPath('data.password');

        $candidate = Candidate::on('tenant')->where('offer_letter_id', $offer->id)->firstOrFail();
        $employee = Employee::on('tenant')->where('candidate_id', $candidate->id)->firstOrFail();

        $this->assertSame('testcandidate1@maxusindia.com', $candidate->login_email);
        $this->assertSame($candidate->login_email, $employee->email);
        $this->assertTrue(Hash::check('75316482', $employee->password));
        $this->assertTrue($employee->must_change_password);
        $this->assertNotSame('unknown', password_get_info($employee->password)['algoName']);
        $this->assertDatabaseHas('employee_login_email_reservations', [
            'email' => 'testcandidate1@maxusindia.com',
            'company_id' => $context['company']->id,
            'candidate_id' => $candidate->id,
        ], $landlordConnection);
    }

    public function test_legacy_employee_credentials_are_copied_to_the_tenant_employee_table(): void
    {
        $prepared = $this->createSentCandidateOffer();
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        Schema::connection('tenant')->table('job_applications', function (Blueprint $table): void {
            $table->unsignedBigInteger('candidate_id')->nullable();
            $table->timestamp('promoted_to_candidate_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });
        $this->migrateCandidateTables();
        $this->migrateEmployeeTables();

        $landlordConnection = config('multitenancy.landlord_database_connection_name');
        $legacyUser = User::on($landlordConnection)->create([
            'name' => 'Legacy Employee',
            'email' => 'legacy.employee@example.test',
            'password' => Hash::make('LegacyPass123!'),
            'user_type' => 'Employee',
            'status' => 'inactive',
        ]);
        $legacyUser->companies()->attach($context['company']->id, [
            'role' => 'employee',
            'status' => 'pending',
        ]);
        $candidate = Candidate::on('tenant')->create([
            'candidate_code' => 'CAND-2026-0099',
            'company_id' => $context['company']->id,
            'branch_id' => $offer->branch_id,
            'application_id' => $offer->application_id,
            'offer_letter_id' => $offer->id,
            'candidate_name' => 'Legacy Employee',
            'email' => 'legacy.personal@example.test',
            'phone' => '9876543210',
            'joining_date' => $offer->joining_date->toDateString(),
            'login_email' => $legacyUser->email,
            'login_user_id' => $legacyUser->id,
            'account_status' => 'activation_pending',
            'created_by' => $context['admin']->id,
        ]);

        $this->assertSame($legacyUser->id, $candidate->login_user_id);
        $this->assertDatabaseHas('company_user_access', [
            'company_id' => $context['company']->id,
            'user_id' => $legacyUser->id,
            'role' => 'employee',
        ], $landlordConnection);

        (require base_path('database/migrations/tenant/2026_12_18_124145_migrate_legacy_employee_accounts_to_tenant.php'))->up();

        $employee = Employee::on('tenant')->where('candidate_id', $candidate->id)->firstOrFail();
        $this->assertSame('legacy.employee@example.test', $employee->email);
        $this->assertSame('inactive', $employee->status);
        $this->assertTrue(Hash::check('LegacyPass123!', $employee->password));
        $this->assertModelExists($legacyUser);
        $this->postJson('/api/employee/login', [
            'company_code' => $context['company']->code,
            'email' => $employee->email,
            'password' => 'LegacyPass123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_employment_form_hides_previous_employment_for_zero_experience(): void
    {
        $prepared = $this->createSentCandidateOffer(experienceYears: 0);
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        $this->migrateCandidateTables();
        $this->migrateEmployeeTables();

        $candidate = Candidate::on('tenant')->create([
            'candidate_code' => 'CAND-2026-0999',
            'company_id' => $context['company']->id,
            'branch_id' => $offer->branch_id ?: $context['application']->branch_id,
            'application_id' => $context['application']->id,
            'offer_letter_id' => $offer->id,
            'candidate_name' => $context['application']->full_name,
            'email' => 'zero-experience@example.test',
            'phone' => '9876543210',
            'joining_date' => $offer->joining_date->toDateString(),
            'experience_years' => 0,
            'experience_months' => 0,
            'created_by' => $context['admin']->id,
        ]);
        $token = str_repeat('A', 64);
        $employee = Employee::on('tenant')->create([
            'company_id' => $context['company']->id,
            'candidate_id' => $candidate->id,
            'name' => $candidate->candidate_name,
            'email' => 'zero-experience.employee@example.test',
            'password' => 'TestPass123!',
            'status' => 'pending',
            'employment_form_token_hash' => hash('sha256', $token),
            'employment_form_token_expires_at' => now()->addHours(48),
        ]);
        $formUrl = URL::temporarySignedRoute(
            'candidate-employment-form.show',
            now()->addHours(48),
            [
                'company' => $context['company']->id,
                'employee' => $employee->id,
                'token' => $token,
            ]
        );

        $this->get($formUrl)
            ->assertOk()
            ->assertSee('Personal Details')
            ->assertSee('data-step-progress')
            ->assertSee('0 years, 0 months')
            ->assertDontSee('Previous Employment')
            ->assertDontSee('Previous Employment Details')
            ->assertDontSee('previous_employment_start_date')
            ->assertSee('Passport-size Photo')
            ->assertSee('Highest Education Certificate')
            ->assertSee('Cancelled Cheque')
            ->assertDontSee('Relieving Letter')
            ->assertDontSee('Aadhaar Number')
            ->assertDontSee('PAN Number')
            ->assertDontSee('Driving License Number')
            ->assertDontSee('Account Holder')
            ->assertDontSee('Aadhaar Document')
            ->assertDontSee('PAN Document')
            ->assertDontSee('Bank Statement')
            ->assertDontSee('CV / Resume')
            ->assertDontSee('Signed Offer Letter')
            ->assertDontSee('Employee Code')
            ->assertDontSee('Reporting Manager Email');

        $expiredSignedUrl = URL::temporarySignedRoute(
            'candidate-employment-form.show',
            now()->subMinute(),
            [
                'company' => $context['company']->id,
                'employee' => $employee->id,
                'token' => $token,
            ]
        );
        $this->get($expiredSignedUrl)
            ->assertStatus(410)
            ->assertViewIs('candidate-employment-form-expired')
            ->assertSee('Please contact your HR team to request a new employment form link.')
            ->assertDontSee('InvalidSignatureException');

        $tamperedUrl = preg_replace('/signature=[^&]+/', 'signature=tampered', $expiredSignedUrl);
        $this->get((string) $tamperedUrl)->assertForbidden();

        $employee->update(['employment_form_token_expires_at' => now()->subMinute()]);
        $this->get($formUrl)
            ->assertStatus(410)
            ->assertViewIs('candidate-employment-form-expired')
            ->assertSee('This secure link has expired or has already been used.')
            ->assertDontSee('HttpException');
        $employee->update(['employment_form_token_expires_at' => now()->addHours(48)]);

        Storage::fake('local');
        Queue::fake([SendHiringWorkflowEmail::class]);
        $this->post($formUrl, [
            'father_mother_name' => 'Parent Name',
            'date_of_birth' => '1990-05-10',
            'gender' => 'Prefer not to say',
            'marital_status' => 'Single',
            'nationality' => 'Indian',
            'blood_group' => 'O+',
            'alternate_mobile' => '9876543212',
            'highest_education' => 'Bachelor of Engineering',
            'current_address_line' => '22 Candidate Street',
            'current_city' => 'Chennai',
            'current_pincode' => '600001',
            'permanent_address_line' => '22 Candidate Street',
            'permanent_city' => 'Chennai',
            'permanent_pincode' => '600001',
            'bank_name' => 'Example Bank',
            'account_number' => '1234567890',
            'ifsc_code' => 'ABCD0123456',
            'bank_branch' => 'Chennai Main',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_number' => '9876543211',
            'emergency_contact_relationship' => 'Sibling',
            'emergency_contact_address' => '8 Emergency Road',
            'emergency_contact_city' => 'Chennai',
            'emergency_contact_pincode' => '600002',
            'previous_company_name' => 'Must not be saved',
            'previous_employment_start_date' => '2020-01-01',
            'photo' => UploadedFile::fake()->create('photo.png', 100, 'image/png'),
            'education_certificate' => UploadedFile::fake()->create('education.pdf', 100, 'application/pdf'),
            'cancelled_cheque' => UploadedFile::fake()->create('cheque.pdf', 100, 'application/pdf'),
            'relieving_letter' => UploadedFile::fake()->create('relieving.pdf', 100, 'application/pdf'),
        ])->assertOk();

        $employee->refresh();
        $this->assertArrayNotHasKey('previous_company_name', $employee->employment_profile);
        $this->assertSame(
            ['cancelled_cheque', 'education_certificate', 'photo'],
            $employee->documents()->orderBy('document_type')->pluck('document_type')->all()
        );
    }

    public function test_candidate_offer_pdf_supports_inline_view_and_download(): void
    {
        $prepared = $this->createSentCandidateOffer();
        $context = $prepared['context'];
        $offer = $prepared['offer'];
        $offer->update(['pdf_path' => 'offer-letters/test-offer.pdf']);
        Storage::disk('local')->put($offer->pdf_path, 'test offer PDF');

        $viewUrl = "/api/company/candidates/offers/{$offer->id}/offer-letter/view";
        $downloadUrl = "/api/company/candidates/offers/{$offer->id}/offer-letter/download";
        $headers = ['X-Company-Id' => (string) $context['company']->id];

        auth()->forgetGuards();
        $this->getJson($viewUrl, $headers)->assertUnauthorized();

        $this->actingAs($context['admin'], 'sanctum')
            ->get($viewUrl, $headers)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="Offer-Letter-'.$offer->reference.'.pdf"')
            ->assertStreamedContent('test offer PDF');

        $this->actingAs($context['admin'], 'sanctum')
            ->get($downloadUrl, $headers)
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="Offer-Letter-'.$offer->reference.'.pdf"')
            ->assertStreamedContent('test offer PDF');
    }

    /**
     * @return array{context: array<string, mixed>, offer: CandidateOfferLetter}
     */
    private function createSentCandidateOffer(float $experienceYears = 2): array
    {
        $this->travelTo('2026-12-09 10:00:00');
        $context = $this->createApprovedLoiOffer(joiningDaysFromNow: 8, experienceYears: $experienceYears);
        $this->submitAndApproveBgv($context);
        Mail::fake();

        $this->actingAs($context['admin'], 'sanctum')
            ->postJson(
                "/api/company/hiring-process/bgv/approvals/{$context['approval']->id}/offer-letter/send",
                [],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk();

        return [
            'context' => $context,
            'offer' => CandidateOfferLetter::on('tenant')
                ->where('hiring_approval_id', $context['approval']->id)
                ->firstOrFail(),
        ];
    }

    private function migrateEmployeeTables(): void
    {
        (require base_path('database/migrations/tenant/2026_12_18_124143_create_employees_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_18_124144_create_employee_access_tokens_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_18_160031_add_employment_onboarding_fields_to_employees_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_20_135008_add_must_change_password_to_employees_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_18_160032_create_employee_documents_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_22_112616_add_approval_fields_to_employees_table.php'))->up();
    }

    private function migrateCandidateTables(): void
    {
        (require base_path('database/migrations/tenant/2026_12_15_160133_create_candidates_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_18_162509_drop_unique_email_from_candidates_table.php'))->up();
    }

    /**
     * @return array{
     *     company: Company,
     *     admin: User,
     *     application: JobApplication,
     *     approval: HiringApproval,
     *     url: string
     * }
     */
    private function createApprovedLoiOffer(
        int $joiningDaysFromNow = 10,
        float $experienceYears = 2,
        string $employmentType = 'Full-time'
    ): array {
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
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('status')->default('active');
            $table->string('database')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection($landlordConnection)->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('user_type');
            $table->string('status');
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });
        (require base_path('database/migrations/2026_12_20_133103_create_employee_login_email_reservations_table.php'))->up();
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
            $table->string('hr_contact_email')->nullable();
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
            'code' => 'BGV-AUTO',
            'email' => 'hr@testcompany.test',
            'address' => '100 Company Road',
            'city' => 'Test City',
            'state' => 'Test State',
            'country' => 'India',
            'postal_code' => '100001',
            'status' => 'active',
            'database' => ':memory:',
        ]);
        $admin = User::create([
            'name' => 'HR Admin',
            'email' => 'hr-admin@example.test',
            'password' => 'password',
            'user_type' => 'Admin',
            'status' => 'active',
        ]);
        DB::connection($landlordConnection)->table('company_user_access')->insert([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'role' => 'admin',
            'status' => 'active',
            'is_default' => true,
        ]);

        $company->makeCurrent();

        Schema::connection('landlord')->create('departments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('department_code')->nullable();
            $table->string('name');
            $table->string('hr_contact_email')->nullable();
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
            'hr_contact_email' => 'hr@testcompany.test',
        ]);
        DB::connection('landlord')->table('designations')->insert([
            'id' => 1,
            'company_id' => $company->id,
            'department_id' => 1,
            'name' => 'Test Designation',
        ]);

        $this->createTenantBaseSchema();
        (require base_path('database/migrations/tenant/2026_12_20_154437_create_employee_code_settings_table.php'))->up();
        EmployeeCodeSetting::on('tenant')->create([
            'company_id' => $company->id,
            'code_prefix' => 'MAXUS',
            'next_number' => 1,
            'number_padding' => 4,
            'is_active' => true,
        ]);
        (require base_path('database/migrations/tenant/2026_11_27_162828_create_hiring_workflow_email_logs_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_04_125642_create_candidate_loi_bgv_tables.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_05_142625_add_aadhaar_submission_fields_to_candidate_loi_submissions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_06_162320_add_aadhaar_ocr_metadata_to_candidate_loi_submissions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_06_170647_add_pan_ocr_metadata_to_candidate_loi_submissions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_08_110631_add_bank_statement_password_and_review_confirmation_to_candidate_loi_tables.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_09_154500_add_offer_letter_and_expiry_tracking_to_loi_tables.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_153004_create_offer_letter_templates_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_153006_create_offer_letter_template_versions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_163224_add_internship_terms_to_hiring_approvals_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_160832_seed_default_offer_letter_templates.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_13_115640_rename_fresher_offer_templates_to_trainee.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_13_120426_add_authorized_person_signature_path_to_offer_letter_template_versions_table.php'))->up();
        (require base_path('database/migrations/tenant/2026_12_11_163225_create_candidate_offer_letters_table.php'))->up();
        DB::connection('tenant')->table('offer_letter_templates')
            ->where('company_id', $company->id)
            ->update(['is_active' => true]);
        DB::connection('tenant')->table('offer_letter_template_versions')
            ->update([
                'authorized_person_name' => 'Company Signatory',
                'authorized_person_designation' => 'HR Director',
            ]);

        $application = JobApplication::on('tenant')->create([
            'application_code' => 'APP-AUTO-001',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'candidate@example.test',
            'phone' => '9876543210',
            'total_experience_years' => $experienceYears,
            'current_location' => '22 Candidate Street, Test City',
            'company_id' => $company->id,
            'branch_id' => 1,
            'job_id' => 1,
            'department_id' => 1,
            'designation_id' => 1,
        ]);
        DB::connection('tenant')->table('job_openings')->insert([
            'id' => 1,
            'company_id' => $company->id,
            'employment_type' => $employmentType,
        ]);

        $token = str_repeat('a', 64);
        $expiresAt = now()->addHours(48);
        $approval = HiringApproval::on('tenant')->create([
            'application_id' => $application->id,
            'company_id' => $company->id,
            'branch_id' => 1,
            'department_id' => 1,
            'designation_id' => 1,
            'proposed_ctc' => str_contains(strtolower($employmentType), 'intern') ? null : 850000,
            'approved_ctc' => str_contains(strtolower($employmentType), 'intern') ? null : 850000,
            'currency' => 'INR',
            'proposed_joining_date' => now()->addDays($joiningDaysFromNow)->toDateString(),
            'approved_joining_date' => now()->addDays($joiningDaysFromNow)->toDateString(),
            'stipend_amount' => str_contains(strtolower($employmentType), 'intern') ? 25000 : null,
            'stipend_period' => str_contains(strtolower($employmentType), 'intern') ? 'month' : null,
            'internship_duration' => str_contains(strtolower($employmentType), 'intern') ? '3 months' : null,
            'reporting_manager' => str_contains(strtolower($employmentType), 'intern') ? 'Hiring Supervisor' : null,
            'status' => 'approved',
            'requested_by' => $admin->id,
            'requester_name' => $admin->name,
            'requested_at' => now(),
            'document_upload_token_hash' => hash('sha256', $token),
            'document_upload_token_expires_at' => $expiresAt,
            'loi_sent_at' => now(),
            'hr_contact_email_snapshot' => 'hr@testcompany.test',
        ]);

        HiringWorkflowEmailLog::on('tenant')->create([
            'application_id' => $application->id,
            'hiring_approval_id' => $approval->id,
            'event_type' => 'candidate_offer',
            'recipient' => $application->email,
            'notification_key' => 'candidate_offer:'.$approval->id.':initial',
            'status' => 'sent',
            'queued_at' => now(),
            'sent_at' => now(),
        ]);

        return [
            'company' => $company,
            'admin' => $admin,
            'application' => $application,
            'approval' => $approval,
            'url' => URL::temporarySignedRoute('candidate-onboarding.show', $expiresAt, [
                'company' => $company->id,
                'approval' => $approval->id,
                'token' => $token,
            ]),
        ];
    }

    /**
     * @param  array{company: Company, admin: User, application: JobApplication, approval: HiringApproval, url: string}  $context
     * @return array<string, mixed>
     */
    private function validSubmissionPayload(array $context, bool $includePreviousOffer = true): array
    {
        $aadhaar = UploadedFile::fake()->createWithContent('aadhaar.pdf', "%PDF-1.4\nAadhaar document.");
        $pan = UploadedFile::fake()->createWithContent('pan.pdf', "%PDF-1.4\nPAN document.");
        $bankStatement = UploadedFile::fake()->createWithContent('bank.pdf', "%PDF-1.4\nBank statement.");

        $submission = CandidateLoiSubmission::on('tenant')->firstOrCreate(
            ['hiring_approval_id' => $context['approval']->id],
            [
                'application_id' => $context['application']->id,
                'company_id' => $context['company']->id,
                'branch_id' => 1,
                'status' => 'pending',
                'bank_statement_period_end' => now()->startOfMonth()->subDay()->toDateString(),
                'identity_verification_status' => 'pending',
            ]
        );

        $proofService = app(CandidateIdentityOcrProofService::class);
        $payload = [
            'identity_document' => $aadhaar,
            'aadhaar_name' => 'Test Candidate',
            'aadhaar_last_four' => '1234',
            'aadhaar_ocr_proof' => $proofService->issueExtracted($submission, $aadhaar, 'aadhaar', [
                'name' => 'Test Candidate',
                'identifier' => '1234',
                'confidence' => 95.0,
            ]),
            'pan_document' => $pan,
            'pan_name' => 'Test Candidate',
            'pan_number' => 'ABCDE1234F',
            'pan_ocr_proof' => $proofService->issueExtracted($submission, $pan, 'pan', [
                'name' => 'Test Candidate',
                'identifier' => 'ABCDE1234F',
                'confidence' => 95.0,
            ]),
            'bank_statement_combined' => $bankStatement,
            'consent' => '1',
        ];

        if ($includePreviousOffer) {
            $payload['previous_employer_offer_letter'] = UploadedFile::fake()->createWithContent(
                'previous-offer.pdf',
                "%PDF-1.4\nPrevious offer."
            );
        }

        return $payload;
    }

    /**
     * @param  array{company: Company, admin: User, application: JobApplication, approval: HiringApproval, url: string}  $context
     */
    private function submitAndApproveBgv(array $context): BgvCase
    {
        Storage::fake('local');
        Mail::fake();

        $this->from($context['url'])
            ->post($context['url'], $this->validSubmissionPayload($context))
            ->assertRedirect()
            ->assertSessionHas('submission_received', true);

        $bgvCase = BgvCase::on('tenant')
            ->where('application_id', $context['application']->id)
            ->firstOrFail();

        $this->actingAs($context['admin'], 'sanctum')
            ->patchJson(
                "/api/company/hiring-process/bgv/{$bgvCase->id}/status",
                [
                    'status' => 'approved',
                    'verification_category' => 'overall_status',
                    'remarks' => 'All checks and documents verified.',
                    'documents_checked' => '1',
                ],
                ['X-Company-Id' => (string) $context['company']->id]
            )
            ->assertOk();

        return $bgvCase->fresh();
    }

    private function createTenantBaseSchema(): void
    {
        Schema::connection('tenant')->create('branches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('country')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection('tenant')->create('job_openings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('employment_type')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('branch_user_access', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::connection('tenant')->create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('application_code')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('current_location')->nullable();
            $table->decimal('total_experience_years', 5, 2)->nullable();
            $table->string('current_stage')->nullable();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::connection('tenant')->create('hiring_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->decimal('proposed_ctc', 12, 2)->nullable();
            $table->decimal('approved_ctc', 12, 2)->nullable();
            $table->string('currency', 10)->default('INR');
            $table->date('proposed_joining_date')->nullable();
            $table->date('approved_joining_date')->nullable();
            $table->string('employment_type')->nullable();
            $table->string('work_location')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('requester_name')->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->text('compensation_details')->nullable();
            $table->text('approval_remarks')->nullable();
            $table->dateTime('loi_send_requested_at')->nullable();
            $table->dateTime('loi_sent_at')->nullable();
            $table->unsignedBigInteger('loi_sent_by')->nullable();
            $table->string('loi_sent_by_name')->nullable();
            $table->dateTime('loi_send_failed_at')->nullable();
            $table->text('loi_send_error')->nullable();
            $table->string('document_upload_token_hash', 64)->nullable();
            $table->dateTime('document_upload_token_expires_at')->nullable();
            $table->json('required_documents_snapshot')->nullable();
            $table->text('department_instructions_snapshot')->nullable();
            $table->integer('submission_deadline_days_snapshot')->nullable();
            $table->string('hr_contact_email_snapshot')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->string('round_type')->nullable();
            $table->integer('attempt_number')->default(1);
            $table->string('round_status')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('interview_schedule_id');
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamps();
        });
        Schema::connection('tenant')->create('interview_round_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('interview_schedule_id')->nullable();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('action');
            $table->string('old_stage')->nullable();
            $table->string('new_stage')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        DB::connection('tenant')->table('branches')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Test Branch',
            'address' => '200 Branch Road',
            'city' => 'Test City',
            'state' => 'Test State',
            'postal_code' => '100002',
            'country' => 'India',
        ]);
    }
}
