<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class InterviewEvaluation extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'interview_evaluations';

    protected $fillable = [
        'interview_schedule_id',
        'application_id',
        'company_id',
        'branch_id',
        'interviewer_id',
        'score',
        'result', // pass, fail, on_hold, no_show
        'feedback',
        'evaluated_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'evaluated_at' => 'datetime',
        'interview_schedule_id' => 'integer',
        'application_id' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'interviewer_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function schedule()
    {
        return $this->belongsTo(InterviewSchedule::class, 'interview_schedule_id');
    }

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function interviewer()
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(InterviewEvaluationRound::class, 'interview_evaluation_id');
    }
}
