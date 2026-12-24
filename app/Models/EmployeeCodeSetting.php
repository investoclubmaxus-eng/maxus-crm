<?php

namespace App\Models;

use Database\Factories\EmployeeCodeSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class EmployeeCodeSetting extends Model
{
    /** @use HasFactory<EmployeeCodeSettingFactory> */
    use HasFactory, UsesTenantConnection;

    protected $fillable = [
        'company_id',
        'code_prefix',
        'next_number',
        'number_padding',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
            'number_padding' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
