<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class InterviewEvaluationAnswer extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'evaluation_round_id',
        'question_id',
        'question_text',
        'rating',
        'answer',
    ];

    protected $casts = [
        'evaluation_round_id' => 'integer',
        'question_id' => 'integer',
        'rating' => 'integer',
    ];

    public function round(): BelongsTo
    {
        return $this->belongsTo(InterviewEvaluationRound::class, 'evaluation_round_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(EvaluationQuestion::class, 'question_id');
    }
}
