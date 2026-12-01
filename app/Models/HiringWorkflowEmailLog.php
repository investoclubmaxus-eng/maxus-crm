<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class HiringWorkflowEmailLog extends Model
{
    use UsesTenantConnection;

    protected $fillable = [
        'application_id',
        'hiring_approval_id',
        'event_type',
        'recipient',
        'notification_key',
        'status',
        'queued_at',
        'sent_at',
        'failed_at',
        'last_error',
        'metadata',
    ];

    protected $casts = [
        'application_id' => 'integer',
        'hiring_approval_id' => 'integer',
        'metadata' => 'array',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];
}
