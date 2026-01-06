<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MyCustomServerProvisionedServer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'my_custom_server_provisioning_id',
        
        // Server identification
        'server_name',
        'server_ip',
        'root_password',
        'ssh_port',
        
        // Server configuration
        'web_server',
        'database_type',
        'nodejs',
        
        // Application details
        'application',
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
        
        // SSH Keys
        'generated_ssh_private_key',
        'generated_ssh_public_key',
        
        // ServerAvatar integration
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

    public function provisioning(): BelongsTo
    {
        return $this->belongsTo(MyCustomServerProvisioning::class, 'my_custom_server_provisioning_id');
    }

    public function getDecryptedRootPasswordAttribute(): ?string
    {
        return $this->root_password ? decrypt($this->root_password) : null;
    }

    public function getDecryptedSshPrivateKeyAttribute(): ?string
    {
        return $this->generated_ssh_private_key ? decrypt($this->generated_ssh_private_key) : null;
    }

    public function getDecryptedAppSystemPasswordAttribute(): ?string
    {
        return $this->app_system_password ? decrypt($this->app_system_password) : null;
    }

    public function getDecryptedDatabasePasswordAttribute(): ?string
    {
        return $this->database_password ? decrypt($this->database_password) : null;
    }

    public function getDecryptedWpAdminPasswordAttribute(): ?string
    {
        return $this->wp_admin_password ? decrypt($this->wp_admin_password) : null;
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

    public function getStatusBadgeColorAttribute(): string
    {
        return match($this->status) {
            'active' => 'success',
            'pending', 'generating_ssh_keys', 'connecting_to_server', 'installing_serveravatar', 'installing_application' => 'warning',
            'stopped' => 'info',
            'terminated' => 'gray',
            'failed' => 'danger',
            default => 'primary',
        };
    }

    public function getFullDomainAttribute(): string
    {
        if (!$this->domain) {
            return $this->server_ip;
        }

        $protocol = request()->getScheme();
        $wwwPrefix = $this->www_enabled ? 'www.' : '';
        
        return $protocol . '://' . $wwwPrefix . $this->domain;
    }
}
