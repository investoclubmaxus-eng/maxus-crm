<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $tenantDatabase = DB::connection('tenant')->getDatabaseName();
        $landlordConnection = (string) config('multitenancy.landlord_database_connection_name');
        $landlordDatabase = config("database.connections.{$landlordConnection}.database");
        $companiesQuery = DB::connection($landlordConnection)
            ->table('companies')
            ->whereNull('deleted_at');

        if ($tenantDatabase === $landlordDatabase) {
            $companiesQuery->where(function ($query) use ($tenantDatabase): void {
                $query->where('database', $tenantDatabase)
                    ->orWhereNull('database')
                    ->orWhere('database', '');
            });
        } else {
            $companiesQuery->where('database', $tenantDatabase);
        }

        $companies = $companiesQuery->get([
            'id',
            'name',
            'email',
            'phone',
            'address',
            'city',
            'state',
            'country',
            'postal_code',
            'logo_path',
        ]);
        $templates = $this->defaultTemplates();
        $now = now();

        foreach ($companies as $company) {
            foreach ($templates as $templateType => $template) {
                $alreadyExists = DB::connection('tenant')
                    ->table('offer_letter_templates')
                    ->where('company_id', $company->id)
                    ->where('template_type', $templateType)
                    ->exists();

                if ($alreadyExists) {
                    continue;
                }

                $companyAddress = array_filter([
                    $company->address,
                    implode(', ', array_filter([
                        $company->city,
                        $company->state,
                        $company->postal_code,
                        $company->country,
                    ])),
                ], static fn (?string $value): bool => filled($value));

                $templateId = DB::connection('tenant')
                    ->table('offer_letter_templates')
                    ->insertGetId([
                        'company_id' => $company->id,
                        'template_type' => $templateType,
                        'is_active' => false,
                        'created_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                DB::connection('tenant')
                    ->table('offer_letter_template_versions')
                    ->insert([
                        'offer_letter_template_id' => $templateId,
                        'version' => 1,
                        'name' => $template['name'],
                        'company_name' => $company->name,
                        'company_address' => $companyAddress === [] ? null : implode("\n", $companyAddress),
                        'company_email' => $company->email,
                        'company_phone' => $company->phone,
                        'logo_path' => $company->logo_path,
                        'authorized_person_name' => null,
                        'authorized_person_designation' => null,
                        'content_html' => $template['content_html'],
                        'created_by' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Default templates are editable company records and may contain user changes.
    }

    /**
     * @return array<string, array{name: string, content_html: string}>
     */
    private function defaultTemplates(): array
    {
        return [
            'experienced' => [
                'name' => 'Experienced Candidate Offer Letter',
                'content_html' => <<<'HTML'
<p style="text-align: center;">{{company_logo}}</p>
<h1 style="text-align: center;">LETTER OF OFFER – EXPERIENCED CANDIDATE</h1>
<p><strong>Date:</strong> {{offer_date}}</p>
<p><strong>To,</strong></p>
<p>{{candidate_name}}<br>{{candidate_address}}</p>
<p><strong>Subject: Offer of Employment</strong></p>
<p>Dear {{candidate_name}},</p>
<p>We are pleased to offer you employment with <strong>{{company_name}}</strong> for the position of <strong>{{designation}}</strong> in the <strong>{{department}} Department</strong>, at our <strong>{{reporting_location}}</strong> location.</p>
<p>Based on your qualifications, professional experience and interview performance, we believe you will be a valuable addition to our organization.</p>
<h2>1. Position Details</h2>
<ul>
<li>Employee Designation: {{designation}}</li>
<li>Department: {{department}}</li>
<li>Reporting Location: {{reporting_location}}</li>
<li>Date of Joining: {{joining_date}}</li>
<li>Work Location: {{work_location}}</li>
</ul>
<h2>2. Compensation Details</h2>
<p>Your annual Cost to Company (CTC) will be <strong>{{annual_ctc}}</strong>.</p>
<p>The detailed salary structure will be provided separately as part of your compensation annexure, where applicable.</p>
<h2>3. Previous Professional Experience</h2>
<p>Your professional experience as provided during the recruitment process is recorded as:</p>
<ul>
<li>Total Experience: {{experience_years}} years and {{experience_months}} months.</li>
</ul>
<p>Your previous employment information and supporting documents may be reviewed as part of the company's background verification process.</p>
<h2>4. Probation Period</h2>
<p>You will be subject to a probation period of <strong>6 months</strong> from your date of joining, subject to the company's employment policies.</p>
<p>Your performance and suitability will be reviewed during this period.</p>
<h2>5. Working Hours and Leave</h2>
<p>Your working hours, weekly offs, holidays and leave entitlements will be governed by the applicable company policies.</p>
<h2>6. Background Verification</h2>
<p>This offer is subject to satisfactory completion of the company's background verification process, including verification of identity, educational qualifications, previous employment and other relevant documents.</p>
<p>Any material discrepancy or misrepresentation may be dealt with in accordance with applicable company policies and law.</p>
<h2>7. Confidentiality and Company Policies</h2>
<p>You will be required to follow company policies relating to confidentiality, information security, professional conduct and protection of company information.</p>
<h2>8. Acceptance of Offer</h2>
<p>Please confirm your acceptance of this offer by signing and returning the acceptance section or completing the company's designated acceptance process.</p>
<p>We look forward to welcoming you to {{company_name}}.</p>
<p>Sincerely,</p>
<p>{{authorized_person_signature}}<br>{{authorized_person_designation}}<br>{{company_name}}<br>{{company_email}}<br>{{company_address}}</p>
<hr>
<h2>CANDIDATE ACCEPTANCE</h2>
<p>I, {{candidate_name}}, accept the employment offer for the position of {{designation}} at {{company_name}}.</p>
<ul>
<li>Accepted Salary/CTC: {{annual_ctc}}</li>
<li>Agreed Joining Date: {{joining_date}}</li>
</ul>
<p>Candidate Signature: __________________________</p>
<p>Date: __________________________</p>
HTML,
            ],
            'fresher' => [
                'name' => 'Trainee Candidate Offer Letter',
                'content_html' => <<<'HTML'
<p style="text-align: center;">{{company_logo}}</p>
<h1 style="text-align: center;">LETTER OF OFFER – TRAINEE CANDIDATE</h1>
<p><strong>Date:</strong> {{offer_date}}</p>
<p><strong>To,</strong></p>
<p>{{candidate_name}}<br>{{candidate_address}}</p>
<p><strong>Subject: Offer of Employment</strong></p>
<p>Dear {{candidate_name}},</p>
<p>We are pleased to offer you employment with <strong>{{company_name}}</strong> for the position of <strong>{{designation}}</strong> in the <strong>{{department}} Department</strong>, at our <strong>{{reporting_location}}</strong> location.</p>
<h2>1. Position Details</h2>
<ul>
<li>Employee Designation: {{designation}}</li>
<li>Department: {{department}}</li>
<li>Reporting Location: {{reporting_location}}</li>
<li>Date of Joining: {{joining_date}}</li>
<li>Work Location: {{work_location}}</li>
</ul>
<h2>2. Compensation Details</h2>
<p>Your annual Cost to Company (CTC) will be <strong>{{annual_ctc}}</strong>.</p>
<p>The detailed salary structure will be provided separately as part of your compensation annexure, where applicable.</p>
<h2>3. Training and Probation</h2>
<p>Training and probation arrangements applicable to your role will be communicated by the company and governed by the applicable company policies.</p>
<h2>4. Responsibilities</h2>
<p>You will be expected to carry out the responsibilities assigned for your position, participate in applicable learning activities and follow your department's instructions and work procedures.</p>
<h2>5. Working Hours and Leave</h2>
<p>Your working hours, weekly offs, holidays and leave entitlements will be governed by the applicable company policies.</p>
<h2>6. Background Verification</h2>
<p>This offer is subject to satisfactory completion of the company's background verification process, including verification of identity, educational qualifications and other relevant documents.</p>
<p>Any material discrepancy or misrepresentation may be dealt with in accordance with applicable company policies and law.</p>
<h2>7. Confidentiality and Company Policies</h2>
<p>You will be required to follow company policies relating to confidentiality, information security, professional conduct and protection of company information.</p>
<h2>8. Acceptance of Offer</h2>
<p>Please confirm your acceptance of this offer by signing and returning the acceptance section or completing the company's designated acceptance process.</p>
<p>We look forward to welcoming you to {{company_name}}.</p>
<p>Sincerely,</p>
<p>{{authorized_person_signature}}<br>{{authorized_person_designation}}<br>{{company_name}}<br>{{company_email}}<br>{{company_address}}</p>
<hr>
<h2>CANDIDATE ACCEPTANCE</h2>
<p>I, {{candidate_name}}, accept the employment offer for the position of {{designation}} at {{company_name}}.</p>
<ul>
<li>Accepted Salary/CTC: {{annual_ctc}}</li>
<li>Agreed Joining Date: {{joining_date}}</li>
</ul>
<p>Candidate Signature: __________________________</p>
<p>Date: __________________________</p>
HTML,
            ],
            'intern' => [
                'name' => 'Internship Offer Letter',
                'content_html' => <<<'HTML'
<p style="text-align: center;">{{company_logo}}</p>
<h1 style="text-align: center;">INTERNSHIP OFFER LETTER</h1>
<p><strong>Date:</strong> {{offer_date}}</p>
<p><strong>To,</strong></p>
<p>{{candidate_name}}<br>{{candidate_email}}<br>{{candidate_address}}</p>
<p><strong>Subject: Internship Offer – {{designation}}</strong></p>
<p>Dear {{candidate_name}},</p>
<p>We are pleased to offer you an internship opportunity with <strong>{{company_name}}</strong> in the <strong>{{department}} Department</strong>, for the position of <strong>{{designation}}</strong>, at our <strong>{{reporting_location}}</strong> location.</p>
<p>We believe this internship will provide you with valuable practical exposure, professional learning opportunities and experience working with our organization.</p>
<h2>1. Internship Details</h2>
<ul>
<li>Intern Name: {{candidate_name}}</li>
<li>Internship Designation: {{designation}}</li>
<li>Department: {{department}}</li>
<li>Reporting Location: {{reporting_location}}</li>
<li>Internship Start Date: {{joining_date}}</li>
<li>Internship Duration: {{internship_duration}}</li>
<li>Work Location: {{work_location}}</li>
<li>Reporting Supervisor: {{reporting_manager}}</li>
</ul>
<h2>2. Stipend Details</h2>
<p>You will receive an internship stipend of <strong>{{stipend_amount}}</strong> per {{stipend_period}}.</p>
<p>The applicable payment terms will be governed by the internship agreement and company policies.</p>
<h2>3. Internship Responsibilities</h2>
<p>During your internship, you will be expected to:</p>
<ul>
<li>Work on assignments provided by your reporting supervisor.</li>
<li>Participate in training and learning activities.</li>
<li>Follow the department's instructions and work procedures.</li>
<li>Maintain professional conduct.</li>
<li>Complete assigned tasks within the agreed timelines.</li>
</ul>
<h2>4. Attendance and Working Hours</h2>
<p>Your attendance, working hours, weekly offs and leave arrangements will be governed by the applicable internship policies.</p>
<h2>5. Confidentiality</h2>
<p>You must maintain confidentiality regarding company information, client information, business operations and any other confidential material accessed during your internship.</p>
<h2>6. Internship Evaluation</h2>
<p>Your performance, participation, learning progress and completion of assigned responsibilities may be evaluated by your reporting supervisor.</p>
<p>Subject to satisfactory completion, the company may issue an internship completion certificate in accordance with its policies.</p>
<h2>7. Background Verification and Documentation</h2>
<p>This internship offer is subject to the applicable identity, educational and document verification requirements of the company.</p>
<h2>8. Acceptance of Internship Offer</h2>
<p>Please confirm your acceptance of this internship offer by signing and returning the acceptance section or completing the company's designated acceptance process.</p>
<p>We look forward to welcoming you to {{company_name}}.</p>
<p>Sincerely,</p>
<p>{{authorized_person_signature}}<br>{{authorized_person_designation}}<br>{{company_name}}<br>{{company_email}}<br>{{company_address}}</p>
<hr>
<h2>INTERN ACCEPTANCE</h2>
<p>I, {{candidate_name}}, accept the internship offer for the position of {{designation}} at {{company_name}}.</p>
<ul>
<li>Agreed Stipend: {{stipend_amount}}</li>
<li>Internship Start Date: {{joining_date}}</li>
<li>Internship Duration: {{internship_duration}}</li>
</ul>
<p>Intern Signature: __________________________</p>
<p>Date: __________________________</p>
HTML,
            ],
        ];
    }
};
