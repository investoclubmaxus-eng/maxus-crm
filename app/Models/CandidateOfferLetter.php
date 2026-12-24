<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class CandidateOfferLetter extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'hiring_approval_id',
        'company_id',
        'branch_id',
        'application_id',
        'template_id',
        'template_version_id',
        'template_version',
        'offer_type',
        'reference',
        'offer_date',
        'joining_date',
        'annual_ctc',
        'stipend_amount',
        'stipend_period',
        'internship_duration',
        'recipient_email',
        'pdf_path',
        'placeholder_values',
        'status',
        'email_status',
        'generation_error',
        'generated_at',
        'sent_at',
        'sent_by',
        'response_token_hash',
        'response_expires_at',
        'responded_at',
        'response_remarks',
        'response_ip',
        'created_by',
    ];

    protected $hidden = [
        'response_token_hash',
        'pdf_path',
    ];

    protected function casts(): array
    {
        return [
            'hiring_approval_id' => 'integer',
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'application_id' => 'integer',
            'template_id' => 'integer',
            'template_version_id' => 'integer',
            'template_version' => 'integer',
            'annual_ctc' => 'decimal:2',
            'stipend_amount' => 'decimal:2',
            'placeholder_values' => 'array',
            'offer_date' => 'date:Y-m-d',
            'joining_date' => 'date:Y-m-d',
            'generated_at' => 'datetime',
            'sent_at' => 'datetime',
            'sent_by' => 'integer',
            'response_expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(HiringApproval::class, 'hiring_approval_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'application_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(OfferLetterTemplate::class, 'template_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(OfferLetterTemplateVersion::class, 'template_version_id');
    }
}
