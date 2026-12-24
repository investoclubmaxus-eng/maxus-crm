<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class BgvCheck extends Model
{
    use UsesTenantConnection;

    public const REQUIRED_CATEGORIES = [];

    public const STATUSES = [
        'pending',
        'in_progress',
        'passed',
        'failed',
    ];

    protected $fillable = [
        'bgv_case_id',
        'category',
        'status',
        'is_mandatory',
    ];

    protected $casts = [
        'bgv_case_id' => 'integer',
        'is_mandatory' => 'boolean',
    ];

    public function bgvCase(): BelongsTo
    {
        return $this->belongsTo(BgvCase::class, 'bgv_case_id');
    }
}
