<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class CandidateJoiningDateHistory extends Model
{
    use UsesTenantConnection;

    public $timestamps = false;

    protected $fillable = [
        'candidate_id',
        'old_joining_date',
        'new_joining_date',
        'remarks',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'old_joining_date' => 'date:Y-m-d',
            'new_joining_date' => 'date:Y-m-d',
            'changed_at' => 'datetime',
        ];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }
}
