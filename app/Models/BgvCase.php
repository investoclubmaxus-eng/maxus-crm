<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class BgvCase extends Model
{
    use UsesTenantConnection;

    public const STATUSES = [
        'pending',
        'in_progress',
        'on_hold',
        'approved',
        'rejected',
    ];

    protected $fillable = [
        'candidate_loi_submission_id',
        'application_id',
        'company_id',
        'branch_id',
        'status',
        'started_at',
        'approved_at',
        'rejected_at',
    ];

    protected $casts = [
        'candidate_loi_submission_id' => 'integer',
        'application_id' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'started_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(CandidateLoiSubmission::class, 'candidate_loi_submission_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(BgvCheck::class, 'bgv_case_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BgvStatusHistory::class, 'bgv_case_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
