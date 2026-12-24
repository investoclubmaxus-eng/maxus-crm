<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class CandidateLoiDocument extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'candidate_loi_submission_id',
        'document_type',
        'statement_month',
        'file_path',
        'mime_type',
        'file_size',
        'verification_status',
        'carefully_reviewed',
        'verified_by',
        'verified_at',
        'verification_remarks',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'candidate_loi_submission_id' => 'integer',
        'statement_month' => 'date:Y-m-d',
        'file_size' => 'integer',
        'carefully_reviewed' => 'boolean',
        'verified_by' => 'integer',
        'verified_at' => 'datetime',
        'reviewed_by' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(CandidateLoiSubmission::class, 'candidate_loi_submission_id');
    }
}
