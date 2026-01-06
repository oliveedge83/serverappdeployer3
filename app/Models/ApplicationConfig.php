<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationConfig extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'provisioning_request_id',
        'framework',
        'domain',
        'www_enabled',
        'server_id',
        'application_id',
        'additional_config',
    ];

    protected $casts = [
        'additional_config' => 'array',
        'www_enabled' => 'boolean',
    ];

    public function provisioningRequest(): BelongsTo
    {
        return $this->belongsTo(ProvisioningRequest::class);
    }
}
