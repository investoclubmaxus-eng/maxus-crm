<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class EvaluationQuestion extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'round_type',
        'question_code',
        'question_text',
        'max_rating',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'max_rating' => 'integer',
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function answers(): HasMany
    {
        return $this->hasMany(InterviewEvaluationAnswer::class, 'question_id');
    }
}
