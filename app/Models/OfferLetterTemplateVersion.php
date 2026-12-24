<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class OfferLetterTemplateVersion extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'offer_letter_template_id',
        'version',
        'name',
        'company_name',
        'company_address',
        'company_email',
        'company_phone',
        'logo_path',
        'authorized_person_name',
        'authorized_person_designation',
        'authorized_person_signature_path',
        'content_html',
        'created_by',
    ];

    protected $hidden = [
        'authorized_person_name',
    ];

    protected function casts(): array
    {
        return [
            'offer_letter_template_id' => 'integer',
            'version' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OfferLetterTemplate::class, 'offer_letter_template_id');
    }
}
