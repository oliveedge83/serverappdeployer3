<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProvisioningAuditLog extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'provisioning_request_id',
        'user_id',
        'action',
        'details',
        'api_response_code',
    ];

    protected $casts = [
        'details' => 'array',
    ];

    public function provisioningRequest(): BelongsTo
    {
        return $this->belongsTo(ProvisioningRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
