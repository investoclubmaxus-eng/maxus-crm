<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class OfferLetterTemplate extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'company_id',
        'template_type',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(OfferLetterTemplateVersion::class)
            ->orderByDesc('version');
    }
}
