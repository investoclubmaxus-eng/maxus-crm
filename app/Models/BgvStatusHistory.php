<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class BgvStatusHistory extends Model
{
    use UsesTenantConnection;

    public $timestamps = false;

    protected $fillable = [
        'bgv_case_id',
        'bgv_check_id',
        'verification_category',
        'old_status',
        'new_status',
        'remarks',
        'reviewer_id',
        'reviewer_name',
        'exception_approved_by',
        'exception_approved_by_name',
        'exception_approved_at',
        'exception_remarks',
        'created_at',
    ];

    protected $casts = [
        'bgv_case_id' => 'integer',
        'bgv_check_id' => 'integer',
        'reviewer_id' => 'integer',
        'exception_approved_by' => 'integer',
        'exception_approved_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function bgvCase(): BelongsTo
    {
        return $this->belongsTo(BgvCase::class, 'bgv_case_id');
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(BgvCheck::class, 'bgv_check_id');
    }
}
