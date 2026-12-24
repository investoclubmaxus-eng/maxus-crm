<?php

namespace App\Services\CompanyRealEstate;

use App\Models\Branch;
use App\Models\CandidateOfferLetter;
use App\Models\Company;
use App\Models\DateTimeSetting;
use App\Models\HiringApproval;
use App\Models\InterviewRoundHistory;
use App\Models\JobApplication;
use App\Models\OfferLetterTemplate;
use App\Models\OfferLetterTemplateVersion;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CandidateOfferLetterService
{
    private const RESPONSE_EXPIRY_HOURS = 48;

    public function __construct(
        private OfferLetterTemplateService $templateService
    ) {}

    public function employmentTypeForApplication(JobApplication $application): ?string
    {
        if (
            ! $application->job_id
            || ! Schema::connection('tenant')->hasTable('job_openings')
        ) {
            return null;
        }

        $employmentType = DB::connection('tenant')
            ->table('job_openings')
            ->where('id', $application->job_id)
            ->value('employment_type');

        return is_string($employmentType) && filled($employmentType)
            ? trim($employmentType)
            : null;
    }

    public function isInternship(?string $employmentType): bool
    {
        return Str::contains(Str::lower(trim((string) $employmentType)), 'intern');
    }

    public function isTrainee(?string $employmentType): bool
    {
        return Str::contains(Str::lower(trim((string) $employmentType)), 'trainee');
    }

    /**
     * @return array<string, mixed>
     */
    public function prepare(
        Company $company,
        JobApplication $application,
        HiringApproval $approval,
        string $timezone
    ): array {
        $offerType = $this->resolveOfferType($application);
        $template = OfferLetterTemplate::on('tenant')
            ->where('company_id', $company->id)
            ->where('template_type', $offerType)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            throw ValidationException::withMessages([
                'template' => ["No active {$offerType} offer letter template is configured for this company."],
            ]);
        }

        $version = $template->versions()->first();
        if (! $version || blank($version->content_html)) {
            throw ValidationException::withMessages([
                'template' => ['The selected active offer letter template has no saved content.'],
            ]);
        }

        $companyDetails = $this->templateService->companyDetails($company);
        $location = $this->resolveReportingLocation($company, $application, $approval, $companyDetails['company_address']);
        $joiningDate = $approval->approved_joining_date;
        $experience = $application->total_experience_years;

        if ($joiningDate === null) {
            throw ValidationException::withMessages([
                'joining_date' => ['An approved joining date is required before generating an offer letter.'],
            ]);
        }

        if (blank($application->email)) {
            throw ValidationException::withMessages([
                'candidate_email' => ['The candidate email address is required before generating an offer letter.'],
            ]);
        }

        if (($experience === null && $offerType !== 'intern') || ($experience !== null && (float) $experience < 0)) {
            throw ValidationException::withMessages([
                'experience' => ['Candidate experience is missing or invalid; correct the application before generating an offer.'],
            ]);
        }

        $totalExperienceMonths = $experience === null ? null : (int) round((float) $experience * 12);
        $annualCtc = $offerType === 'intern' ? null : $approval->approved_ctc;
        $stipendAmount = $offerType === 'intern' ? $approval->stipend_amount : null;

        if ($offerType === 'intern' && (
            $stipendAmount === null
            || blank($approval->stipend_period)
            || blank($approval->internship_duration)
            || blank($approval->reporting_manager)
        )) {
            throw ValidationException::withMessages([
                'internship_terms' => ['Approved stipend, stipend period, internship duration, and reporting supervisor are required before generating an internship offer.'],
            ]);
        }

        if ($offerType !== 'intern' && $annualCtc === null) {
            throw ValidationException::withMessages([
                'annual_ctc' => ['Approved annual CTC is required before generating an employment offer.'],
            ]);
        }
        $logoDataUri = $this->templateService->logoDataUri($companyDetails['logo_path']);
        $companyLogo = $logoDataUri
            ? '<img src="'.e($logoDataUri).'" alt="Company logo" style="max-height: 70px; max-width: 180px;">'
            : '';

        $values = [
            'candidate_name' => $application->full_name,
            'candidate_email' => $application->email,
            'candidate_address' => $application->current_location,
            'company_name' => $companyDetails['company_name'],
            'company_logo' => $companyLogo,
            'company_email' => $companyDetails['company_email'],
            'company_address' => $companyDetails['company_address'],
            'branch_name' => $location['branch_name'],
            'reporting_location' => $location['reporting_location'],
            'work_location' => $location['reporting_location'],
            'designation' => $application->designation?->name,
            'department' => $application->department?->name,
            'offer_date' => Carbon::now($timezone)->format('d M Y'),
            'joining_date' => $joiningDate?->format('d M Y'),
            'annual_ctc' => $annualCtc === null
                ? null
                : '₹'.number_format((float) $annualCtc, 2).' '.($approval->currency ?: 'INR'),
            'experience_years' => $totalExperienceMonths === null ? null : intdiv($totalExperienceMonths, 12),
            'experience_months' => $totalExperienceMonths === null ? null : $totalExperienceMonths % 12,
            'authorized_person_signature' => $this->templateService->signatureImageHtml(
                $version->authorized_person_signature_path
            ),
            'authorized_person_designation' => $version->authorized_person_designation,
            'reporting_manager' => $offerType === 'intern' ? $approval->reporting_manager : null,
            'internship_duration' => $offerType === 'intern' ? $approval->internship_duration : null,
            'stipend_amount' => $stipendAmount === null
                ? null
                : '₹'.number_format((float) $stipendAmount, 2).' '.($approval->currency ?: 'INR'),
            'stipend_period' => $offerType === 'intern' ? $approval->stipend_period : null,
        ];
        $renderedContent = $this->renderTemplate($version, $values);
        $storedValues = $values;
        unset($storedValues['company_logo'], $storedValues['authorized_person_signature']);

        return [
            'offer_type' => $offerType,
            'template' => $template,
            'version' => $version,
            'company_details' => $companyDetails,
            'logo_data_uri' => $logoDataUri,
            'location' => $location,
            'offer_date' => Carbon::now($timezone)->toDateString(),
            'joining_date' => $joiningDate?->toDateString(),
            'annual_ctc' => $annualCtc,
            'stipend_amount' => $stipendAmount,
            'stipend_period' => $offerType === 'intern' ? $approval->stipend_period : null,
            'internship_duration' => $offerType === 'intern' ? $approval->internship_duration : null,
            'recipient_email' => $application->email,
            'placeholder_values' => $storedValues,
            'rendered_content_html' => $renderedContent,
        ];
    }

    /**
     * @return array{offer: CandidateOfferLetter, token: string, prepared: array<string, mixed>}
     */
    public function generate(
        Company $company,
        User $user,
        JobApplication $application,
        HiringApproval $approval,
        string $timezone
    ): array {
        $this->ensureOfferLetterTableExists();
        $prepared = $this->prepare($company, $application, $approval, $timezone);
        $generatedAt = Carbon::now($timezone);
        $token = Str::random(64);
        $reference = 'OL-'.$approval->id.'-'.$generatedAt->format('YmdHis').'-'.Str::upper(Str::random(6));
        $offer = CandidateOfferLetter::on('tenant')->create([
            'hiring_approval_id' => $approval->id,
            'company_id' => $company->id,
            'branch_id' => $prepared['location']['branch_id'],
            'application_id' => $application->id,
            'template_id' => $prepared['template']->id,
            'template_version_id' => $prepared['version']->id,
            'template_version' => $prepared['version']->version,
            'offer_type' => $prepared['offer_type'],
            'reference' => $reference,
            'offer_date' => $prepared['offer_date'],
            'joining_date' => $prepared['joining_date'],
            'annual_ctc' => $prepared['annual_ctc'],
            'stipend_amount' => $prepared['stipend_amount'],
            'stipend_period' => $prepared['stipend_period'],
            'internship_duration' => $prepared['internship_duration'],
            'recipient_email' => $prepared['recipient_email'],
            'placeholder_values' => $prepared['placeholder_values'],
            'status' => 'generated',
            'email_status' => 'pending',
            'generated_at' => $generatedAt,
            'response_token_hash' => hash('sha256', $token),
            'created_by' => $user->id,
        ]);

        try {
            $pdf = Pdf::loadView('company-realEstate.candidate-offer-letter-pdf', [
                'offer' => $offer,
                'companyDetails' => $prepared['company_details'],
                'contentHtml' => $prepared['rendered_content_html'],
            ])->setPaper('a4')
                ->setOption('isRemoteEnabled', false)
                ->setOption('isPhpEnabled', false);

            $pdf->render();
            $pdf->getDomPDF()->getCanvas()->page_text(
                480,
                810,
                'Page {PAGE_NUM} of {PAGE_COUNT}',
                $pdf->getDomPDF()->getFontMetrics()->getFont('helvetica', 'normal'),
                8,
                [90, 100, 116]
            );

            $path = "offer-letters/company-{$company->id}/{$reference}.pdf";
            if (! Storage::disk('local')->put($path, $pdf->output())) {
                throw new RuntimeException('The generated offer letter PDF could not be saved to private storage.');
            }

            $offer->update(['pdf_path' => $path]);
        } catch (Throwable $exception) {
            $offer->update([
                'status' => 'generation_failed',
                'generation_error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return [
            'offer' => $offer->fresh(),
            'token' => $token,
            'prepared' => $prepared,
        ];
    }

    /**
     * @param  array<int, int>  $approvalIds
     * @return Collection<int, CandidateOfferLetter>
     */
    public function latestForApprovals(Company $company, array $approvalIds): Collection
    {
        if ($approvalIds === []) {
            return new Collection;
        }
        if (! $this->candidateOfferLetterTableExists()) {
            return new Collection;
        }

        $this->expirePendingOffers($company, $approvalIds);

        return CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->whereIn('hiring_approval_id', $approvalIds)
            ->orderByDesc('id')
            ->get()
            ->unique('hiring_approval_id')
            ->keyBy('hiring_approval_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function responseContext(Company $company, string $token): array
    {
        $company->makeCurrent();
        $this->ensureOfferLetterTableExists();

        $offer = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->where('response_token_hash', hash('sha256', $token))
            ->firstOrFail();

        $this->expirePendingOffers($company, [$offer->hiring_approval_id]);
        $offer->refresh();

        if (! in_array($offer->status, [
            'awaiting_response',
            'accepted',
            'declined',
            'acceptance_expired',
        ], true)) {
            abort(410, 'This offer response link is not available.');
        }

        return [
            'offer' => $offer,
            'company_name' => $company->name,
            'candidate_name' => data_get($offer->placeholder_values, 'candidate_name'),
            'designation' => data_get($offer->placeholder_values, 'designation'),
            'department' => data_get($offer->placeholder_values, 'department'),
            'joining_date' => $offer->joining_date?->format('d M Y'),
            'responded_at' => $offer->responded_at
                ?->copy()
                ->timezone($this->companyTimezone())
                ->format('d M Y, h:i A T'),
            'response_expiry' => $offer->response_expires_at
                ?->copy()
                ->timezone($this->companyTimezone())
                ->format('d M Y, h:i A T'),
        ];
    }

    /**
     * @return array{status: string, responded_at: ?string}
     */
    public function respond(
        Company $company,
        string $token,
        string $decision,
        ?string $remarks,
        ?string $ipAddress
    ): array {
        $company->makeCurrent();
        $this->ensureOfferLetterTableExists();

        return DB::connection('tenant')->transaction(function () use (
            $company,
            $token,
            $decision,
            $remarks,
            $ipAddress
        ): array {
            $offer = CandidateOfferLetter::on('tenant')
                ->where('company_id', $company->id)
                ->where('response_token_hash', hash('sha256', $token))
                ->lockForUpdate()
                ->firstOrFail();

            if ($offer->status === 'awaiting_response' && ! $offer->response_expires_at?->isFuture()) {
                $this->expireOffer($company, $offer);

                return [
                    'status' => 'acceptance_expired',
                    'responded_at' => null,
                ];
            }

            if ($offer->status !== 'awaiting_response') {
                abort(409, 'This offer response link has already been used or withdrawn.');
            }

            $respondedAt = now();
            $offer->update([
                'status' => $decision,
                'responded_at' => $respondedAt,
                'response_remarks' => $remarks,
                'response_ip' => $ipAddress,
            ]);

            $this->writeResponseHistory($company, $offer->fresh(), $decision, $remarks);

            return [
                'status' => $decision,
                'responded_at' => $respondedAt->toIso8601String(),
            ];
        });
    }

    /**
     * @return array{path: string, name: string}
     */
    public function privatePdfPath(Company $company, int $offerLetterId): array
    {
        $company->makeCurrent();
        $this->ensureOfferLetterTableExists();
        $offer = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->whereKey($offerLetterId)
            ->firstOrFail();

        if (blank($offer->pdf_path) || ! Storage::disk('local')->exists($offer->pdf_path)) {
            abort(404, 'Offer letter PDF was not found in private storage.');
        }

        return [
            'path' => Storage::disk('local')->path($offer->pdf_path),
            'name' => $offer->reference.'.pdf',
        ];
    }

    public function issueResponseToken(CandidateOfferLetter $offer): string
    {
        $token = Str::random(64);
        $offer->update(['response_token_hash' => hash('sha256', $token)]);

        return $token;
    }

    public function withdrawPendingOffers(Company $company, int $approvalId): void
    {
        $company->makeCurrent();
        if (! $this->candidateOfferLetterTableExists()) {
            return;
        }
        $this->expirePendingOffers($company, [$approvalId]);
        $pendingOffers = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->where('hiring_approval_id', $approvalId)
            ->where('status', 'awaiting_response')
            ->get();

        foreach ($pendingOffers as $offer) {
            $offer->update([
                'status' => 'withdrawn',
                'response_token_hash' => null,
            ]);
        }
    }

    private function resolveOfferType(JobApplication $application): string
    {
        $employmentType = $this->employmentTypeForApplication($application);

        if ($this->isInternship($employmentType)) {
            return 'intern';
        }

        if ($this->isTrainee($employmentType)) {
            return 'fresher';
        }

        if ($application->total_experience_years === null) {
            throw ValidationException::withMessages([
                'experience' => ['Candidate experience is missing; update the application before selecting an offer template.'],
            ]);
        }

        return (float) $application->total_experience_years > 0
            ? 'experienced'
            : 'fresher';
    }

    /**
     * @return array{branch_id: ?int, branch_name: string, reporting_location: string}
     */
    private function resolveReportingLocation(
        Company $company,
        JobApplication $application,
        HiringApproval $approval,
        ?string $companyAddress
    ): array {
        $branchId = $approval->branch_id ?: $application->branch_id;
        $branch = null;

        if ($branchId && Schema::connection('tenant')->hasTable('branches')) {
            $branch = Branch::on('tenant')
                ->where('company_id', $company->id)
                ->whereKey($branchId)
                ->first();

            if (! $branch) {
                throw ValidationException::withMessages([
                    'branch' => ['The assigned reporting branch could not be found for this company.'],
                ]);
            }
        }

        if ($branchId && (! $branch || blank($branch->name))) {
            throw ValidationException::withMessages([
                'branch' => ['The assigned reporting branch must have a name before generating an offer letter.'],
            ]);
        }

        if ($branch) {
            $branchAddress = $this->formatAddress($branch);
            $reportingLocation = trim($branch->name.($branchAddress ? ', '.$branchAddress : ''));

            return [
                'branch_id' => (int) $branch->id,
                'branch_name' => $branch->name,
                'reporting_location' => $reportingLocation,
            ];
        }

        return [
            'branch_id' => null,
            'branch_name' => 'Head Office',
            'reporting_location' => trim('Head Office'.(filled($companyAddress) ? ', '.$companyAddress : '')),
        ];
    }

    private function formatAddress(object $record): ?string
    {
        $address = array_filter([
            $record->address ?? null,
            implode(', ', array_filter([
                $record->city ?? null,
                $record->state ?? null,
                $record->postal_code ?? null,
                $record->country ?? null,
            ])),
        ], static fn (?string $value): bool => filled($value));

        return $address === [] ? null : implode(', ', $address);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function renderTemplate(OfferLetterTemplateVersion $version, array $values): string
    {
        $content = $this->templateService->sanitizeContentHtml($version->content_html);
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/i', $content, $matches);

        $unknownPlaceholders = array_values(array_diff(
            array_unique($matches[1]),
            array_keys($values)
        ));

        if ($unknownPlaceholders !== []) {
            throw ValidationException::withMessages([
                'template' => ['The template contains unsupported placeholders: '.implode(', ', $unknownPlaceholders).'.'],
            ]);
        }

        $missingValues = [];
        $rendered = preg_replace_callback(
            '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/i',
            function (array $match) use ($values, &$missingValues): string {
                $name = $match[1];
                $value = $values[$name] ?? null;

                if (in_array($name, ['company_logo', 'authorized_person_signature'], true)) {
                    return is_string($value) ? $value : '';
                }

                if ($value === null || (is_string($value) && blank($value))) {
                    $missingValues[] = $name;

                    return '';
                }

                $escapedValue = e((string) $value);

                return in_array($name, ['candidate_address', 'company_address'], true)
                    ? nl2br($escapedValue)
                    : $escapedValue;
            },
            $content
        );

        $missingValues = array_values(array_unique($missingValues));
        if ($missingValues !== []) {
            throw ValidationException::withMessages([
                'offer_letter' => [
                    'Complete these required candidate, company, or approved offer details before generating the PDF: '
                    .implode(', ', $missingValues).'.',
                ],
            ]);
        }

        return $rendered ?? '';
    }

    /**
     * @param  array<int, int>  $approvalIds
     */
    private function expirePendingOffers(Company $company, array $approvalIds): void
    {
        if (! $this->candidateOfferLetterTableExists()) {
            return;
        }
        $expiredOffers = CandidateOfferLetter::on('tenant')
            ->where('company_id', $company->id)
            ->whereIn('hiring_approval_id', $approvalIds)
            ->where('status', 'awaiting_response')
            ->whereNotNull('response_expires_at')
            ->where('response_expires_at', '<=', now())
            ->get();

        foreach ($expiredOffers as $offer) {
            $this->expireOffer($company, $offer);
        }
    }

    private function candidateOfferLetterTableExists(): bool
    {
        return Schema::connection('tenant')->hasTable('candidate_offer_letters');
    }

    private function ensureOfferLetterTableExists(): void
    {
        if (! $this->candidateOfferLetterTableExists()) {
            throw ValidationException::withMessages([
                'offer_letter' => ['Offer Letter database setup is missing. Apply the tenant migrations and try again.'],
            ]);
        }
    }

    private function expireOffer(Company $company, CandidateOfferLetter $offer): void
    {
        $updated = CandidateOfferLetter::on('tenant')
            ->whereKey($offer->id)
            ->where('status', 'awaiting_response')
            ->where('response_expires_at', '<=', now())
            ->update(['status' => 'acceptance_expired']);

        if ($updated === 0) {
            return;
        }

        $this->writeResponseHistory(
            $company,
            $offer->fresh(),
            'acceptance_expired',
            'Candidate did not respond before the 48-hour offer response deadline.'
        );
    }

    private function writeResponseHistory(
        Company $company,
        CandidateOfferLetter $offer,
        string $status,
        ?string $remarks
    ): void {
        if (Schema::connection('tenant')->hasTable('interview_round_history')) {
            InterviewRoundHistory::on('tenant')->create([
                'application_id' => $offer->application_id,
                'interview_schedule_id' => null,
                'company_id' => $company->id,
                'branch_id' => $offer->branch_id,
                'action' => 'candidate_offer_letter_'.$status,
                'old_stage' => 'offer_letter_awaiting_response',
                'new_stage' => 'offer_letter_'.$status,
                'old_value' => ['status' => 'awaiting_response'],
                'new_value' => [
                    'offer_letter_id' => $offer->id,
                    'offer_letter_reference' => $offer->reference,
                    'status' => $status,
                    'responded_at' => $offer->responded_at?->toIso8601String(),
                ],
                'remarks' => $remarks,
                'performed_by' => null,
                'created_at' => now(),
            ]);
        }
    }

    private function companyTimezone(): string
    {
        $landlordConnection = (string) config('multitenancy.landlord_database_connection_name', 'landlord');

        if (Schema::connection($landlordConnection)->hasTable('date_time_settings')) {
            $timezone = DateTimeSetting::on($landlordConnection)->value('timezone');

            if (is_string($timezone) && filled($timezone)) {
                return $timezone;
            }
        }

        return (string) config('app.timezone', 'Asia/Kolkata');
    }
}
