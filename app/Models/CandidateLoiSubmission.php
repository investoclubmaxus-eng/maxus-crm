<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class CandidateLoiSubmission extends Model
{
    use UsesTenantConnection;

    public const PRIVACY_NOTICE_VERSION = 'candidate-loi-privacy-2026-12-08-v5';

    protected $fillable = [
        'application_id',
        'hiring_approval_id',
        'company_id',
        'branch_id',
        'status',
        'bank_statement_period_end',
        'bank_statement_pdf_password',
        'opened_at',
        'submitted_at',
        'expired_at',
        'consent_given_at',
        'bank_statement_coverage_confirmed_at',
        'privacy_notice_version',
        'correction_requested_at',
        'correction_requested_by',
        'correction_request_remarks',
        'identity_verification_method',
        'identity_verification_status',
        'identity_verification_provider',
        'identity_verification_reference',
        'identity_verified_name',
        'identity_verified_at',
        'aadhaar_name',
        'aadhaar_last_four',
        'aadhaar_ocr_status',
        'aadhaar_ocr_confidence',
        'aadhaar_ocr_processed_at',
        'pan_name',
        'pan_number',
        'pan_ocr_status',
        'pan_ocr_confidence',
        'pan_ocr_processed_at',
    ];

    protected $hidden = [
        'aadhaar_name',
        'aadhaar_last_four',
        'pan_name',
        'pan_number',
        'bank_statement_pdf_password',
    ];

    protected $casts = [
        'application_id' => 'integer',
        'hiring_approval_id' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'correction_requested_by' => 'integer',
        'bank_statement_period_end' => 'date:Y-m-d',
        'bank_statement_pdf_password' => 'encrypted',
        'opened_at' => 'datetime',
        'submitted_at' => 'datetime',
        'expired_at' => 'datetime',
        'consent_given_at' => 'datetime',
        'bank_statement_coverage_confirmed_at' => 'datetime',
        'correction_requested_at' => 'datetime',
        'identity_verification_reference' => 'encrypted',
        'identity_verified_name' => 'encrypted',
        'identity_verified_at' => 'datetime',
        'aadhaar_name' => 'encrypted',
        'aadhaar_last_four' => 'encrypted',
        'aadhaar_ocr_confidence' => 'decimal:2',
        'aadhaar_ocr_processed_at' => 'datetime',
        'pan_name' => 'encrypted',
        'pan_number' => 'encrypted',
        'pan_ocr_confidence' => 'decimal:2',
        'pan_ocr_processed_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function hiringApproval(): BelongsTo
    {
        return $this->belongsTo(HiringApproval::class, 'hiring_approval_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CandidateLoiDocument::class, 'candidate_loi_submission_id')
            ->orderByDesc('id');
    }

    public function bgvCase(): HasOne
    {
        return $this->hasOne(BgvCase::class, 'candidate_loi_submission_id');
    }
}
