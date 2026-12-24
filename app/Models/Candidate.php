<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class Candidate extends Model
{
    use SoftDeletes, UsesTenantConnection;

    protected $hidden = [
        'pan_number',
    ];

    protected $fillable = [
        'candidate_code',
        'company_id',
        'branch_id',
        'application_id',
        'loi_submission_id',
        'bgv_case_id',
        'offer_letter_id',
        'candidate_name',
        'email',
        'phone',
        'address',
        'aadhaar_name',
        'aadhaar_last_four',
        'pan_name',
        'pan_number',
        'experience_years',
        'experience_months',
        'department_id',
        'designation_id',
        'grade_id',
        'employment_type',
        'proposed_salary',
        'currency',
        'joining_date',
        'reporting_manager_id',
        'reporting_manager_email',
        'candidate_status',
        'offer_status',
        'bgv_status',
        'login_email',
        'login_user_id',
        'account_status',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date:Y-m-d',
            'experience_years' => 'decimal:2',
            'experience_months' => 'integer',
            'proposed_salary' => 'decimal:2',
            'aadhaar_name' => 'encrypted',
            'aadhaar_last_four' => 'encrypted',
            'pan_name' => 'encrypted',
            'pan_number' => 'encrypted',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function loiSubmission(): BelongsTo
    {
        return $this->belongsTo(CandidateLoiSubmission::class, 'loi_submission_id');
    }

    public function bgvCase(): BelongsTo
    {
        return $this->belongsTo(BgvCase::class, 'bgv_case_id');
    }

    public function offerLetter(): BelongsTo
    {
        return $this->belongsTo(CandidateOfferLetter::class, 'offer_letter_id');
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'candidate_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class, 'grade_id');
    }

    public function joiningDateHistories(): HasMany
    {
        return $this->hasMany(CandidateJoiningDateHistory::class, 'candidate_id')
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }
}
