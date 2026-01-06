<?php

namespace App\Jobs;

use App\Models\MyCustomServerProvisioning;
use App\Services\ServerAvatarService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MyCustomServerProvisioningJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 1800; // 30 minutes
    public $tries = 3;

    protected MyCustomServerProvisioning $provisioning;

    public function __construct(MyCustomServerProvisioning $provisioning)
    {
        $this->provisioning = $provisioning;
    }

    public function handle(): void
    {
        $this->provisioning->refresh();
        
        if ($this->provisioning->status === 'completed') {
            Log::info("MyCustomServerProvisioning {$this->provisioning->id} already completed");
            return;
        }

        try {
            // Step 1: Generate SSH key pair
            $this->updateStatus('generating_ssh_keys', 'Generating SSH key pair...');
            $sshKeyPair = $this->generateSSHKeyPair();
            
            $this->provisioning->update([
                'generated_ssh_private_key' => encrypt($sshKeyPair['private']),
                'generated_ssh_public_key' => $sshKeyPair['public'],
            ]);

            // Step 2: SSH to server and upload public key
            $this->updateStatus('connecting_to_server', 'Connecting to server...');
            $this->connectToServerAndUploadSSHKey($sshKeyPair['public']);

            // Step 3: Install ServerAvatar
            $this->updateStatus('installing_serveravatar', 'Installing ServerAvatar...');
            $serverAvatarResult = $this->installServerAvatar();

            if (!$serverAvatarResult['success']) {
                $errorMessage = $serverAvatarResult['error'] ?? 'Unknown error';
                $this->updateStatus('failed', "ServerAvatar installation failed: " . $errorMessage);
                throw new \Exception('ServerAvatar installation failed: ' . $errorMessage);
            }

            $this->provisioning->update([
                'serveravatar_server_id' => $serverAvatarResult['server_id'],
                'serveravatar_response' => $serverAvatarResult['response'],
            ]);

            $this->updateStatus('serveravatar_installed', 'ServerAvatar installed...');

            // Step 4: Install applications if specified
            if ($this->provisioning->application) {
                $this->updateStatus('installing_application', 'Installing application...');
                $this->installApplication();
            }

            // Step 5: Mark as completed
            $this->updateStatus('completed', 'Provisioning completed successfully!');

            $this->provisioning->update([
                'completed_at' => now(),
            ]);

            Log::info("MyCustomServerProvisioning {$this->provisioning->id} completed successfully");

        } catch (\Exception $e) {
            $this->updateStatus('failed', "Provisioning failed: {$e->getMessage()}");
            
            $this->provisioning->update([
                'failure_reason' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            Log::error("MyCustomServerProvisioning {$this->provisioning->id} failed: {$e->getMessage()}");
            
            throw $e;
        }
    }

    /**
     * Generate SSH key pair using native ssh-keygen
     */
    protected function generateSSHKeyPair(): array
    {
        try {
            // Generate SSH key pair using ssh-keygen
            $privateKeyPath = storage_path('tmp/ssh_' . $this->provisioning->id . '_' . time());
            $publicKeyPath = $privateKeyPath . '.pub';

            // Ensure tmp directory exists
            $tmpDir = storage_path('tmp');
            if (!file_exists($tmpDir)) {
                mkdir($tmpDir, 0755, true);
            }

            // Generate key pair
            $command = "ssh-keygen -t rsa -b 4096 -f {$privateKeyPath} -N '' -C 'provisioning@serverappdeployer'";
            exec($command, $output, $returnCode);

            if ($returnCode !== 0) {
                throw new \Exception('Failed to generate SSH key pair');
            }

            // Read the generated keys
            $privateKey = file_get_contents($privateKeyPath);
            $publicKey = file_get_contents($publicKeyPath);

            // Clean up temporary files
            unlink($privateKeyPath);
            unlink($publicKeyPath);

            if (!$privateKey || !$publicKey) {
                throw new \Exception('Failed to read generated SSH keys');
            }

            return [
                'private' => $privateKey,
                'public' => $publicKey,
            ];

        } catch (\Exception $e) {
            Log::error("SSH key generation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * SSH to server and upload public key
     */
    protected function connectToServerAndUploadSSHKey(string $publicKey): void
    {
        try {
            $serverIp = $this->provisioning->server_ip;
            $sshPort = $this->provisioning->ssh_port;
            $rootPassword = $this->provisioning->decrypted_root_password;

            // Use native SSH commands
            $sshOptions = "-o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null";
            
            // Test connection first
            $testCommand = "sshpass -p '{$rootPassword}' ssh {$sshOptions} -p {$sshPort} -o ConnectTimeout=10 root@{$serverIp} 'echo \"SSH connection test successful\"'";
            exec($testCommand, $testOutput, $testReturnCode);

            if ($testReturnCode !== 0) {
                throw new \Exception("SSH connection failed for {$serverIp}:{$sshPort}");
            }

            // Upload public key
            $tempKeyFile = storage_path('tmp/temp_key_' . $this->provisioning->id . '_' . time() . '.pub');
            file_put_contents($tempKeyFile, $publicKey);

            $uploadCommand = "sshpass -p '{$rootPassword}' scp {$sshOptions} -P {$sshPort} -o StrictHostKeyChecking=no {$tempKeyFile} root@{$serverIp}:/tmp/authorized_keys";
            exec($uploadCommand, $uploadOutput, $uploadReturnCode);

            if ($uploadReturnCode !== 0) {
                throw new \Exception("Failed to upload SSH key to {$serverIp}");
            }

            // Install the SSH key on the server
            $installCommand = "sshpass -p '{$rootPassword}' ssh {$sshOptions} -p {$sshPort} -o ConnectTimeout=10 root@{$serverIp} 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && cat /tmp/authorized_keys >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys && rm /tmp/authorized_keys'";
            exec($installCommand, $installOutput, $installReturnCode);

            if ($installReturnCode !== 0) {
                throw new \Exception("Failed to install SSH key on {$serverIp}");
            }

            // Clean up temp file
            unlink($tempKeyFile);

            Log::info("SSH key successfully uploaded and installed on {$serverIp}");

        } catch (\Exception $e) {
            Log::error("SSH connection and key upload failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Install ServerAvatar using direct installation API
     */
    protected function installServerAvatar(): array
    {
        try {
            $serverAvatarService = new ServerAvatarService(app()->make(\GuzzleHttp\ClientInterface::class));

            $createResult = $serverAvatarService->createServerDirectInstallation(
                $this->provisioning->server_name,
                $this->provisioning->web_server,
                $this->provisioning->database_type,
                $this->provisioning->nodejs,
                $this->provisioning->server_ip,
                $this->provisioning->decrypted_root_password,
                $this->provisioning->ssh_port
            );

            if (!$createResult['success']) {
                throw new \Exception('ServerAvatar server creation failed: ' . ($createResult['error'] ?? 'Unknown error'));
            }

            $serverId = $createResult['server_id'];

            // Poll for server completion
            $pollResult = $serverAvatarService->pollServerStatus($serverId);

            return [
                'success' => true,
                'server_id' => $serverId,
                'response' => $createResult['response'],
                'poll_result' => $pollResult,
            ];

        } catch (\Exception $e) {
            Log::error("ServerAvatar installation failed: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Install application after ServerAvatar is ready
     */
    protected function installApplication(): void
    {
        try {
            $serverAvatarService = new ServerAvatarService(app()->make(\GuzzleHttp\ClientInterface::class));
            $serverId = $this->provisioning->serveravatar_server_id;

            // Create database if needed
            if (in_array($this->provisioning->database_type, ['mysql', 'mariadb', 'mongodb'])) {
                $dbPayload = [
                    'type' => $this->provisioning->database_type,
                    'name' => $this->provisioning->database_name ?: $this->provisioning->server_name . '_db',
                    'username' => $this->provisioning->database_user ?: 'admin',
                    'password' => $this->provisioning->database_password ?: Str::random(12),
                ];

                $dbResult = $serverAvatarService->createDatabase($serverId, $dbPayload);
                
                if (!isset($dbResult['id'])) {
                    throw new \Exception('Failed to create database');
                }

                // Wait for database to be ready
                sleep(5);
            }

            // Create system user
            $userPayload = [
                'username' => $this->provisioning->app_system_user ?: 'deploy',
                'password' => $this->provisioning->app_system_password ?: Str::random(12),
                'sudo' => true,
            ];

            $userResult = $serverAvatarService->createSystemUser($serverId, $userPayload);

            if (!isset($userResult['id'])) {
                throw new \Exception('Failed to create system user');
            }

            // Create application
            if ($this->provisioning->application) {
                $appPayload = [
                    'name' => $this->provisioning->application_name ?: $this->provisioning->server_name,
                    'domain' => $this->provisioning->domain,
                    'www_enabled' => $this->provisioning->www_enabled ?? true,
                ];

                // Add application-specific fields
                if ($this->provisioning->application === 'wordpress') {
                    $appPayload = array_merge($appPayload, [
                        'language' => $this->provisioning->site_language,
                        'timezone' => $this->provisioning->timezone,
                        'admin_email' => $this->provisioning->wp_admin_email,
                        'admin_username' => $this->provisioning->wp_admin_user,
                        'admin_password' => $this->provisioning->wp_admin_password,
                        'site_title' => $this->provisioning->wp_site_title,
                        'install_lscache' => $this->provisioning->wp_lscache ?? false,
                    ]);
                } elseif ($this->provisioning->application === 'wordpress_recipe') {
                    $appPayload['recipe_id'] = $this->provisioning->application_id;
                }

                $appResult = $serverAvatarService->createApplication($serverId, $appPayload);

                if (!isset($appResult['id'])) {
                    throw new \Exception('Failed to create application');
                }

                // Poll for application installation completion
                $serverAvatarService->pollApplicationStatus($serverId, $appResult['id']);
            }

        } catch (\Exception $e) {
            Log::error("Application installation failed: {$e->getMessage()}");
            throw $e;
        }
    }

    protected function updateStatus(string $status, string $message): void
    {
        $this->provisioning->update([
            'status' => $status,
            'status_log' => array_merge(
                $this->provisioning->status_log ?? [],
                [[
                    'status' => $status,
                    'message' => $message,
                    'timestamp' => now()->toISOString(),
                ]]
            ),
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        $this->provisioning->update([
            'status' => 'failed',
            'failure_reason' => $exception->getMessage(),
            'completed_at' => now(),
        ]);
    }
}
