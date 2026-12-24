<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class JobApplication extends Model
{
    use HasFactory, SoftDeletes, UsesTenantConnection;

    protected $table = 'job_applications';

    protected $fillable = [
        'application_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'alternate_phone',
        'date_of_birth',
        'gender',
        'current_location',
        'highest_qualification',
        'total_experience_years',
        'current_ctc',
        'expected_ctc',
        'resume_path',
        'company_id',
        'branch_id',
        'job_id',
        'designation_id',
        'department_id',
        'candidate_id',
        'source_system',
        'source_application_id',
        'application_status',
        'current_stage',
        'screening_remarks',
        'rejection_reason',
        'submitted_at',
        'shortlisted_at',
        'promoted_to_candidate_at',
        'job_opening_vacancies',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'total_experience_years' => 'decimal:2',
        'current_ctc' => 'decimal:2',
        'expected_ctc' => 'decimal:2',
        'submitted_at' => 'datetime',
        'shortlisted_at' => 'datetime',
        'promoted_to_candidate_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $appends = [
        'full_name',
        'additional_document_path',
        'additional_document_name',
        'resume_document_name',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getAdditionalDocumentPathAttribute(): ?string
    {
        if ($this->relationLoaded('documents')) {
            $doc = $this->documents->firstWhere('document_type', 'additional');

            return $doc ? $doc->file_path : null;
        }

        return null;
    }

    public function getAdditionalDocumentNameAttribute(): ?string
    {
        if ($this->relationLoaded('documents')) {
            $doc = $this->documents->firstWhere('document_type', 'additional');

            return $doc ? $doc->original_name : null;
        }

        return null;
    }

    public function getResumeDocumentNameAttribute(): ?string
    {
        if ($this->relationLoaded('documents')) {
            $doc = $this->documents->firstWhere('document_type', 'resume');

            return $doc ? $doc->original_name : null;
        }

        return null;
    }

    /**
     * Relationship to Company (central/landlord table)
     */
    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Relationship to Branch
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * Relationship to Department
     */
    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /**
     * Relationship to Designation
     */
    public function designation()
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    /**
     * Candidate documents (Resume, Additional documents, etc.)
     */
    public function documents()
    {
        return $this->hasMany(JobApplicationDocument::class, 'job_application_id');
    }

    public function resumeDocument()
    {
        return $this->hasOne(JobApplicationDocument::class, 'job_application_id')->where('document_type', 'resume');
    }

    public function additionalDocument()
    {
        return $this->hasOne(JobApplicationDocument::class, 'job_application_id')->where('document_type', 'additional');
    }

    /**
     * Interview schedules for this application.
     */
    public function interviewSchedules()
    {
        return $this->hasMany(InterviewSchedule::class, 'application_id')->orderBy('id', 'asc');
    }

    /**
     * Interview evaluations recorded across all rounds.
     */
    public function interviewEvaluations()
    {
        return $this->hasMany(InterviewEvaluation::class, 'application_id')->orderBy('id', 'asc');
    }

    /**
     * Company Admin hiring approval record.
     */
    public function hiringApproval(): HasOne
    {
        return $this->hasOne(HiringApproval::class, 'application_id')->latestOfMany();
    }

    public function hiringApprovals(): HasMany
    {
        return $this->hasMany(HiringApproval::class, 'application_id')->orderByDesc('id');
    }

    public function candidateLoiSubmissions(): HasMany
    {
        return $this->hasMany(CandidateLoiSubmission::class, 'application_id');
    }

    /**
     * Round transitions and reschedule audit history.
     */
    public function roundHistories()
    {
        return $this->hasMany(InterviewRoundHistory::class, 'application_id')->orderBy('id', 'desc');
    }
}
