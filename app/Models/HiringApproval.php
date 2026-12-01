<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class HiringApproval extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'hiring_approvals';

    protected $fillable = [
        'application_id',
        'company_id',
        'branch_id',
        'designation_id',
        'department_id',
        'proposed_ctc',
        'currency',
        'proposed_joining_date',
        'employment_type',
        'work_location',
        'status', // pending, approved, rejected, cancelled
        'approval_token',
        'approval_token_expires_at',
        'pending_application_key',
        'requested_by',
        'requester_name',
        'requested_at',
        'approved_by',
        'approved_by_name',
        'approved_at',
        'remarks',
        'management_remarks',
        'request_remarks',
        'compensation_details',
        'evaluation_report_reference',
        'approval_remarks',
        'rejected_by',
        'rejected_by_name',
        'rejected_at',
        'rejection_remarks',
        'approved_ctc',
        'approved_joining_date',
        'loi_send_requested_at',
        'loi_sent_at',
        'loi_sent_by',
        'loi_sent_by_name',
        'loi_send_failed_at',
        'loi_send_error',
        'document_upload_token_hash',
        'document_upload_token_expires_at',
        'required_documents_snapshot',
        'department_instructions_snapshot',
        'submission_deadline_days_snapshot',
        'hr_contact_email_snapshot',
    ];

    protected $hidden = [
        'approval_token',
        'document_upload_token_hash',
    ];

    protected $casts = [
        'proposed_ctc' => 'decimal:2',
        'proposed_joining_date' => 'date',
        'approved_ctc' => 'decimal:2',
        'approved_joining_date' => 'date',
        'evaluation_report_reference' => 'array',
        'required_documents_snapshot' => 'array',
        'submission_deadline_days_snapshot' => 'integer',
        'pending_application_key' => 'integer',
        'approval_token_expires_at' => 'datetime',
        'document_upload_token_expires_at' => 'datetime',
        'requested_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'loi_send_requested_at' => 'datetime',
        'loi_sent_at' => 'datetime',
        'loi_sent_by' => 'integer',
        'loi_send_failed_at' => 'datetime',
        'application_id' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'designation_id' => 'integer',
        'department_id' => 'integer',
        'requested_by' => 'integer',
        'approved_by' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(HiringWorkflowEmailLog::class, 'hiring_approval_id');
    }
}
