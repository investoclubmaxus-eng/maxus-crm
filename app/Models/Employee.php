<?php

namespace App\Models;

use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class Employee extends Authenticatable
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, UsesTenantConnection;

    protected $fillable = [
        'company_id',
        'candidate_id',
        'employee_code',
        'name',
        'email',
        'personal_email',
        'password',
        'must_change_password',
        'phone',
        'status',
        'approval_status',
        'approved_at',
        'approved_by',
        'last_login_at',
        'employment_profile',
        'employment_form_token_hash',
        'employment_form_token_expires_at',
        'employment_form_submitted_at',
    ];

    protected $hidden = [
        'password',
        'employment_profile',
        'employment_form_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'employment_profile' => 'encrypted:array',
            'employment_form_token_expires_at' => 'datetime',
            'employment_form_submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(EmployeeAccessToken::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }
}
