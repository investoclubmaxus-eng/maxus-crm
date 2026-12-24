<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class EmployeeDocument extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'company_id',
        'employee_id',
        'document_type',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
