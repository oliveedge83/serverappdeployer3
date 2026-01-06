<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProvisioningRequest extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'organization_id',
        'status',
        'provider_type',
        'server_id',
        'application_id',
        'request_data',
        'response_data',
        'error_message',
        'completed_at',
        'expires_at',
    ];

    protected $casts = [
        'request_data' => 'encrypted:array',
        'response_data' => 'encrypted:array',
        'completed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generatedCredentials(): HasMany
    {
        return $this->hasMany(GeneratedCredential::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProvisioningAuditLog::class);
    }

    public function applicationConfig(): HasOne
    {
        return $this->hasOne(ApplicationConfig::class);
    }

    public function isComplete(): bool
    {
        return $this->status === 'app_active';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function getDuration(): ?string
    {
        if ($this->completed_at) {
            return $this->created_at->diffForHumans($this->completed_at, true);
        }
        return null;
    }

    public function getProgress(): array
    {
        $stages = [
            'pending' => ['percentage' => 0, 'label' => 'Queued for Provisioning'],
            'server_creating' => ['percentage' => 25, 'label' => 'Creating Server'],
            'server_ready' => ['percentage' => 50, 'label' => 'Server Ready, Deploying Application'],
            'app_deploying' => ['percentage' => 75, 'label' => 'Finalizing Application Setup'],
            'app_active' => ['percentage' => 100, 'label' => 'Deployment Complete'],
            'failed' => ['percentage' => 100, 'label' => 'Deployment Failed'],
        ];

        return $stages[$this->status] ?? ['percentage' => 0, 'label' => 'Unknown Status'];
    }

    public function markAsComplete(array $responseData): void
    {
        $this->update([
            'status' => 'app_active',
            'response_data' => $responseData,
            'completed_at' => now(),
            'error_message' => null,
        ]);
    }

    public function markAsFailed(string $error): void
    {
        $this->update([
            'status' => 'failed',
            'error_message' => $error,
            'completed_at' => now(),
        ]);
    }
}
