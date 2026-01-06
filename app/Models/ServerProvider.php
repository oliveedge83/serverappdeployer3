<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServerProvider extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'provider',
        'api_key',
        'api_secret',
        'is_validated',
        'last_validated_at',
        'validation_response',
        'is_active',
    ];

    protected $casts = [
        'is_validated' => 'boolean',
        'is_active' => 'boolean',
        'last_validated_at' => 'datetime',
        'validation_response' => 'array',
    ];

    protected $hidden = [
        'api_key',
        'api_secret',
    ];

    protected static function booted(): void
    {
        static::creating(function ($serverProvider) {
            if (auth()->check()) {
                $serverProvider->user_id = auth()->id();
            }
        });

        // Encrypt API key before saving
        static::saving(function ($serverProvider) {
            if ($serverProvider->api_key && !str_starts_with($serverProvider->api_key, 'eyJpdiI6')) {
                $serverProvider->api_key = encrypt($serverProvider->api_key);
            }
            
            if ($serverProvider->api_secret && !str_starts_with($serverProvider->api_secret, 'eyJpdiI6')) {
                $serverProvider->api_secret = encrypt($serverProvider->api_secret);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provisioningRequests(): HasMany
    {
        return $this->hasMany(MyProviderProvisioningRequest::class);
    }

    public function provisionedServers(): HasMany
    {
        return $this->hasMany(CustomerProviderProvisionedServer::class);
    }

    public function getDecryptedApiKeyAttribute(): string
    {
        return decrypt($this->api_key);
    }

    public function getDecryptedApiSecretAttribute(): ?string
    {
        return $this->api_secret ? decrypt($this->api_secret) : null;
    }
}