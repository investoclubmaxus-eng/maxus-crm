<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class InterviewEvaluationRound extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'interview_evaluation_id',
        'round_type',
        'evaluator_id',
        'evaluator_name',
        'total_rating',
        'score',
        'status',
        'remarks',
        'candidate_suitability',
        'strengths',
        'concerns',
        'salary_recommendation',
        'submitted_at',
        'candidate_failure_notified_at',
    ];

    protected $casts = [
        'interview_evaluation_id' => 'integer',
        'evaluator_id' => 'integer',
        'total_rating' => 'integer',
        'score' => 'decimal:2',
        'submitted_at' => 'datetime',
        'candidate_failure_notified_at' => 'datetime',
    ];

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(InterviewEvaluation::class, 'interview_evaluation_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(InterviewEvaluationAnswer::class, 'evaluation_round_id');
    }
}
