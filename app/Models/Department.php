<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    use HasFactory;

    protected $connection = 'landlord';

    protected $table = 'departments';

    protected $fillable = [
        'department_code',
        'name',
        'slug',
        'description',
        'status',
        'company_id',
        'industry',
        'loi_onboarding_instructions',
        'loi_document_checklist',
        'loi_submission_deadline_days',
        'loi_hr_contact_email',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'loi_document_checklist' => 'array',
            'loi_submission_deadline_days' => 'integer',
        ];
    }

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
