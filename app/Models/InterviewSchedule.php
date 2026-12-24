<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class InterviewSchedule extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'interview_schedules';

    protected $fillable = [
        'interview_code',
        'application_id',
        'company_id',
        'branch_id',
        'round_type',
        'attempt_number',
        'scheduled_at',
        'expires_at',
        'duration_minutes',
        'interviewer_id',
        'interviewer_name',
        'interviewer_email',
        'meeting_type',
        'meeting_link',
        'location',
        'status',
        'round_status',
        'remarks',
        'created_by',
        'assessment_file_name',
        'assessment_file_path',
        'assessment_file_mime_type',
        'assessment_file_size',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'expires_at' => 'datetime',
        'attempt_number' => 'integer',
        'duration_minutes' => 'integer',
        'company_id' => 'integer',
        'branch_id' => 'integer',
        'application_id' => 'integer',
        'interviewer_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $appends = [
        'is_expired',
        'hours_since_scheduled',
        'time_left_seconds',
        'time_left_formatted',
    ];

    public function getExpiresAtAttribute(mixed $value): ?Carbon
    {
        $expiresAt = $value ? Carbon::parse($value) : null;
        $scheduledAt = $this->attributes['scheduled_at'] ?? null;

        if ($scheduledAt === null) {
            return $expiresAt;
        }

        $deadlineHours = in_array($this->attributes['round_type'] ?? null, ['technical', 'final'], true)
            ? 24
            : 48;
        $policyDeadline = Carbon::parse($scheduledAt)->addHours($deadlineHours);

        return $expiresAt && $expiresAt->lt($policyDeadline)
            ? $expiresAt
            : $policyDeadline;
    }

    public function getRoundStatusAttribute(): string
    {
        $val = $this->attributes['round_status'] ?? null;
        if (! empty($val) && $val !== 'pending') {
            return $val;
        }

        // If latest evaluation has a result
        $latestEval = $this->relationLoaded('evaluations')
            ? $this->evaluations->last()
            : $this->latestEvaluation;

        if ($latestEval) {
            return match ($latestEval->result) {
                'pass' => 'pass',
                'fail' => 'reject',
                'on_hold' => 'on_hold',
                'awaited' => 'awaited',
                default => 'pending',
            };
        }

        if ($this->is_expired || $this->status === 'expired') {
            return 'expired';
        }

        return $val ?: 'pending';
    }

    public function getIsExpiredAttribute(): bool
    {
        if (in_array($this->status, ['completed', 'cancelled'])) {
            return false;
        }

        $roundStatus = $this->attributes['round_status'] ?? null;
        if (in_array($roundStatus, ['pass', 'reject', 'awaited'])) {
            return false;
        }

        $expiresAt = $this->deadlineAt();
        if ($expiresAt) {
            return now()->greaterThanOrEqualTo($expiresAt);
        }

        return false;
    }

    public function getHoursSinceScheduledAttribute(): ?int
    {
        if (! $this->scheduled_at) {
            return null;
        }

        return (int) now()->diffInHours($this->scheduled_at, false);
    }

    public function getTimeLeftSecondsAttribute(): int
    {
        $roundStatus = $this->attributes['round_status'] ?? null;
        if (in_array($this->status, ['completed', 'cancelled']) || in_array($roundStatus, ['pass', 'reject', 'on_hold', 'awaited'])) {
            return 0;
        }

        $expiresAt = $this->deadlineAt();
        if (! $expiresAt) {
            return 0;
        }

        $diff = now()->diffInSeconds($expiresAt, false);

        return max(0, (int) $diff);
    }

    public function getTimeLeftFormattedAttribute(): string
    {
        $roundStatus = $this->getRoundStatusAttribute();
        if ($roundStatus === 'pass') {
            return 'Passed';
        }
        if ($roundStatus === 'reject') {
            return 'Rejected';
        }
        if ($roundStatus === 'on_hold') {
            return 'On Hold';
        }
        if ($roundStatus === 'awaited') {
            return 'Awaited';
        }
        if ($this->is_expired || $this->status === 'expired' || $roundStatus === 'expired') {
            return '0h left (Auto-Disabled)';
        }

        $expiresAt = $this->deadlineAt();
        if (! $expiresAt) {
            return 'N/A';
        }

        $diffHours = (int) now()->diffInHours($expiresAt, false);
        $diffMinutes = (int) (now()->diffInMinutes($expiresAt, false) % 60);

        if ($diffHours <= 0 && $diffMinutes <= 0) {
            return '0h left (Auto-Disabled)';
        }

        if ($diffHours >= 1) {
            return "{$diffHours}h {$diffMinutes}m left";
        }

        return "{$diffMinutes}m left";
    }

    private function deadlineAt(): ?Carbon
    {
        return $this->expires_at;
    }

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function evaluations()
    {
        return $this->hasMany(InterviewEvaluation::class, 'interview_schedule_id');
    }

    public function latestEvaluation()
    {
        return $this->hasOne(InterviewEvaluation::class, 'interview_schedule_id')->latestOfMany();
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function interviewer()
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
