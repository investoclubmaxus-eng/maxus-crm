<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class Grade extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'grades';

    protected $fillable = [
        'company_id',
        'department_id',
        'grade_code',
        'grade_name',
        'name',
        'description',
        'status',
    ];

    protected $appends = [
        'name',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Alias for grade_name
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['grade_name'] ?? null;
    }

    /**
     * Mutator for name -> grade_name
     */
    public function setNameAttribute(?string $value): void
    {
        $this->attributes['grade_name'] = $value;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function gradeDesignations(): HasMany
    {
        return $this->hasMany(GradeDesignation::class, 'grade_id');
    }

    public function designations(): BelongsToMany
    {
        $tenantDb = config('database.connections.tenant.database');
        $pivotTable = $tenantDb ? "{$tenantDb}.grade_designations" : 'grade_designations';

        return $this->belongsToMany(
            Designation::class,
            $pivotTable,
            'grade_id',
            'designation_id'
        )->withTimestamps();
    }
}
