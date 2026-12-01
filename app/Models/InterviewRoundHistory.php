<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class InterviewRoundHistory extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'interview_round_history';

    public $timestamps = false;

    protected $fillable = [
        'application_id',
        'interview_schedule_id',
        'company_id',
        'branch_id',
        'action',
        'old_stage',
        'new_stage',
        'old_value',
        'new_value',
        'remarks',
        'performed_by',
        'created_at',
    ];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array',
        'application_id' => 'integer',
        'interview_schedule_id' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'performed_by' => 'integer',
        'created_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function schedule()
    {
        return $this->belongsTo(InterviewSchedule::class, 'interview_schedule_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
