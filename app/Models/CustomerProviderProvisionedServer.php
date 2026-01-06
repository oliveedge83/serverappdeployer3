<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerProviderProvisionedServer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'my_provider_provisioning_request_id',
        'server_provider_id',
        'name',
        'provider',
        'provider_server_id',
        'ip_address',
        'region',
        'plan_slug',
        'ssh_private_key',
        'ssh_public_key',
        'root_password',
        'serveravatar_server_id',
        'server_specs',
        'status',
    ];

    protected $casts = [
        'server_specs' => 'array',
    ];

    protected $hidden = [
        'ssh_private_key',
        'root_password',
    ];

    protected static function booted(): void
    {
        static::creating(function ($server) {
            if (auth()->check()) {
                $server->user_id = auth()->id();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function serverProvider(): BelongsTo
    {
        return $this->belongsTo(ServerProvider::class);
    }

    public function provisioningRequest(): BelongsTo
    {
        return $this->belongsTo(MyProviderProvisioningRequest::class, 'my_provider_provisioning_request_id');
    }

    public function getDecryptedSshPrivateKeyAttribute(): string
    {
        return decrypt($this->ssh_private_key);
    }

    public function getDecryptedRootPasswordAttribute(): string
    {
        return decrypt($this->root_password);
    }
}