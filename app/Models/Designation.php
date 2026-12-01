<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Designation extends Model
{
    use HasFactory;

    protected $connection = 'landlord';

    protected $table = 'designations';

    protected $fillable = [
        'company_id',
        'department_id',
        'designation_code',
        'name',
        'slug',
        'industry',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function grades()
    {
        $tenantDb = config('database.connections.tenant.database');
        $pivotTable = $tenantDb ? "{$tenantDb}.grade_designations" : 'grade_designations';

        return $this->belongsToMany(
            Grade::class,
            $pivotTable,
            'designation_id',
            'grade_id'
        )->withTimestamps();
    }
}
