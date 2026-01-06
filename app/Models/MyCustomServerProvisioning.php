<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MyCustomServerProvisioning extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'server_name',
        'server_ip',
        'root_password',
        'ssh_port',
        'web_server',
        'database_type',
        'nodejs',
        
        // Application-specific fields
        'application',
        'application_id',
        'domain',
        'www_enabled',
        'site_language',
        'timezone',
        
        // Credentials
        'application_name',
        'php_version',
        'app_system_user',
        'app_system_password',
        'database_name',
        'database_user',
        'database_password',
        
        // WordPress-specific
        'wp_admin_email',
        'wp_admin_user',
        'wp_admin_password',
        'wp_site_title',
        'wp_lscache',
        
        // Other application config
        'additional_app_config',
        
        // SSH Keys
        'generated_ssh_private_key',
        'generated_ssh_public_key',
        
        // ServerAvatar info
        'serveravatar_server_id',
        'serveravatar_response',
        
        // Status tracking
        'status',
        'failure_reason',
        'status_log',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'nodejs' => 'boolean',
        'www_enabled' => 'boolean',
        'wp_lscache' => 'boolean',
        'additional_app_config' => 'array',
        'serveravatar_response' => 'array',
        'status_log' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected $hidden = [
        'root_password',
        'generated_ssh_private_key',
        'app_system_password',
        'database_password',
        'wp_admin_password',
    ];

    protected static function booted(): void
    {
        static::creating(function ($provisioning) {
            if (auth()->check()) {
                $provisioning->user_id = auth()->id();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function addStatusLog(string $status, string $message = ''): void
    {
        $log = $this->status_log ?? [];
        $log[] = [
            'timestamp' => now()->toISOString(),
            'status' => $status,
            'message' => $message,
        ];
        
        $this->update([
            'status_log' => $log,
            'status' => $status,
        ]);
    }

    public function getDecryptedRootPasswordAttribute(): ?string
    {
        return $this->root_password ? decrypt($this->root_password) : null;
    }

    public function getDecryptedSshPrivateKeyAttribute(): ?string
    {
        return $this->generated_ssh_private_key ? decrypt($this->generated_ssh_private_key) : null;
    }
}
