<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class JobApplicationDocument extends Model
{
    use HasFactory, UsesTenantConnection;

    protected $table = 'job_application_documents';

    protected $fillable = [
        'job_application_id',
        'document_type',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'source_document_id',
        'source_system',
        'verification_status',
        'verified_by',
        'verified_at',
        'verification_remarks',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'source_document_id' => 'integer',
        'verified_by' => 'integer',
        'verified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function jobApplication()
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}
