# Deployment & Operations Guide

This document provides guidance on deploying and managing the ServerAvatar Provisioning Module in a production environment.

## 1. Server Requirements

Ensure your server environment meets the base requirements for your Laravel application, as well as the following:

- **PHP Extensions:** `bcmath` and `gd` may be required by dependencies.
- **Queue Worker:** A process manager like Supervisor or `systemd` is required to run the queue worker.
- **Database:** A supported Laravel database (e.g., MySQL, PostgreSQL).
- **Outbound HTTP Access:** The server must be able to make outbound HTTPS requests to the ServerAvatar API (`https://api.serveravatar.com`).

## 2. Queue Worker Configuration

The provisioning process is handled by a queued job and can take a significant amount of time (15-20 minutes). It is **critical** to have a robust queue worker setup.

### Supervisor Configuration Example

Create a new configuration file in your Supervisor `conf.d` directory (e.g., `/etc/supervisor/conf.d/laravel-worker.conf`).

```ini
[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/your/project/artisan queue:work --queue=provisioning --sleep=3 --tries=3 --timeout=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=your_user ; The user your app runs as
numprocs=1     ; Increase if you need more concurrent provisioning jobs
redirect_stderr=true
stdout_logfile=/path/to/your/project/storage/logs/worker.log
stopwaitsecs=3600
```

**Key Parameters:**
- `command`: Points to your `artisan` file and specifies the `provisioning` queue.
- `--timeout=3600`: This is crucial. It allows the job to run for up to 1 hour (3600 seconds) before being killed. This should be longer than the `timeout` configured in `config/provisioning.php`.
- `user`: The system user that owns your application files (e.g., `www-data`, `forge`).
- `numprocs`: Set to `1` to process one provisioning job at a time. Increase this only if your API plan and server resources can handle concurrent provisioning.

After creating the file, reload Supervisor:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start laravel-worker:*
```

## 3. Mail Configuration

The module sends email notifications for completed and failed provisioning requests. Ensure your application's mail driver is correctly configured in your `.env` file.

```env
MAIL_MAILER=smtp
MAIL_HOST=your_mail_host
MAIL_PORT=587
MAIL_USERNAME=your_username
MAIL_PASSWORD=your_password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

## 4. Security Considerations

### Encryption Key

All sensitive data (API payloads, credentials) is encrypted using Laravel's built-in encryption. **Ensure your `APP_KEY` is securely generated and backed up.** Losing this key will result in the inability to decrypt existing data.

```bash
# To generate a new key (only on initial setup)
php artisan key:generate
```

### Permissions

Access to the provisioning wizard is controlled by Spatie's permission system. Be restrictive about which roles you assign `create ProvisioningRequest` permissions to, as this action can incur costs with cloud providers.

### Credential Masking & Deletion

- Credentials are automatically masked in the UI and logs.
- The `ProvisioningRequest` and its associated `GeneratedCredential` records are set to expire and can be automatically deleted after 90 days. You can implement a scheduled command to clean up expired records:

```php
// In app/Console/Kernel.php
protected function schedule(Schedule $schedule): void
{
    // Prune expired provisioning requests daily
    $schedule->command('model:prune', [
        '--model' => [\App\Models\ProvisioningRequest::class],
    ])->daily();
}
```

To enable this, add the `MassPrunable` trait to the `ProvisioningRequest` model:

```php
// In app/Models/ProvisioningRequest.php
use Illuminate\Database\Eloquent\MassPrunable;

class ProvisioningRequest extends Model
{
    use HasFactory, HasUuids, MassPrunable;

    public function prunable()
    {
        return static::where('expires_at', '<=', now());
    }
    // ...
}
```

## 5. Backup & Retention

- **Database:** Regularly back up your application database. It contains the encrypted credentials and history of all provisioning requests.
- **Credentials:** Inform users that they are responsible for securely storing their credentials. The platform will automatically delete them after 90 days.
