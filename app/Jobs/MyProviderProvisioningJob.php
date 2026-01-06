<?php

namespace App\Jobs;

use App\Models\MyProviderProvisioningRequest;
use App\Models\CustomerProviderProvisionedServer;
use App\Services\CloudProviderFactory;
use App\Services\DirectProviderProvisioningService;
use App\Services\ServerAvatarService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MyProviderProvisioningJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 1800; // 30 minutes
    public $tries = 3;

    protected MyProviderProvisioningRequest $request;
    protected DirectProviderProvisioningService $provisioningService;

    public function __construct(MyProviderProvisioningRequest $request)
    {
        $this->request = $request;
        // Create the DirectProviderProvisioningService with proper dependencies
        $provider = CloudProviderFactory::make($request->serverProvider);
        $this->provisioningService = new DirectProviderProvisioningService($provider, $request);
    }

    public function handle(): void
    {
        $this->request->refresh();
        
        if ($this->request->status === 'completed') {
            Log::info("Provisioning request {$this->request->id} already completed");
            return;
        }

        try {
            // Step 1: Validate provider credentials
            $this->updateStatus('creating_server', 'Validating provider credentials...');
            $serverProvider = $this->request->serverProvider;
            
            if (!$serverProvider || !$serverProvider->is_validated) {
                throw new \Exception('Server provider not found or not validated');
            }

            // Step 2: Generate SSH keys
            $this->updateStatus('setting_up_ssh', 'Generating SSH keys...');
            $sshKeyPair = $this->provisioningService->generateSSHKey();
            
            $this->request->update([
                'generated_ssh_private_key' => encrypt($sshKeyPair['private']),
                'generated_ssh_public_key' => $sshKeyPair['public'],
            ]);

            // Step 3: Create server on cloud provider
            $this->updateStatus('creating_server', 'Creating server on cloud provider...');
            $provider = CloudProviderFactory::make($serverProvider);
            
            $config = [
                'server_name' => $this->request->server_name,
                'region' => $this->request->region,
                'plan_slug' => $this->request->plan_slug,
                'image' => $this->request->image,
                'root_password' => $this->request->root_password ?? $this->provisioningService->generatePassword(),
            ];

            // Only include SSH keys for Linode (not for Hetzner)
            if ($serverProvider->provider === 'linode') {
                $config['ssh_keys'] = [$sshKeyPair['public']];
            }

            $result = $provider->createServer($config);

            if (!$result['success']) {
                throw new \Exception('Failed to create server: ' . ($result['error'] ?? 'Unknown error'));
            }

            $providerResponse = $result['response'];
            $providerServerId = $this->extractServerId($providerResponse, $serverProvider->provider);
            $serverIp = $this->extractServerIp($providerResponse, $serverProvider->provider);

            $this->request->update([
                'provider_response' => $providerResponse,
                'provider_server_id' => $providerServerId,
                'server_ip' => $serverIp,
            ]);

            $this->updateStatus('server_created', 'Server created, waiting for boot...');

            // Step 4: Wait for server to be ready and handle password for Hetzner
            sleep(30); // Initial wait for boot

            // For Hetzner, we need to reset password to get the root password
            $rootPassword = $config['root_password'];
            if ($serverProvider->provider === 'hetzner') {
                $this->updateStatus('setting_up_ssh', 'Resetting Hetzner server password...');
                
                $resetResult = $provider->resetPassword($providerServerId);
                if (!$resetResult['success']) {
                    throw new \Exception('Failed to reset Hetzner password: ' . ($resetResult['error'] ?? 'Unknown error'));
                }
                
                $rootPassword = $resetResult['response']['root_password'] ?? null;
                if (!$rootPassword) {
                    throw new \Exception('Failed to extract root password from Hetzner reset response');
                }

                $this->request->update([
                    'extracted_root_password' => encrypt($rootPassword),
                ]);

                // Wait a bit more for password reset to take effect
                sleep(10);
            } else {
                // For Linode, store the user-provided password
                $this->request->update([
                    'extracted_root_password' => encrypt($rootPassword),
                ]);
            }

            // Step 5: Configure SSH
            $this->updateStatus('ssh_configured', 'Configuring SSH access...');
            
            // Test SSH connection
            $sshConnected = $this->provisioningService->testSSHConnection(
                $serverIp,
                'root',
                $rootPassword,
                $sshKeyPair['private']
            );

            if (!$sshConnected) {
                throw new \Exception('SSH connection failed');
            }

            // Step 6: Install ServerAvatar using direct installation command
            $this->updateStatus('installing_serveravatar', 'Installing ServerAvatar...');

            $serverAvatarResult = $this->installServerAvatarDirect(
                $serverIp,
                $rootPassword,
                $sshKeyPair['private']
            );

            if (!$serverAvatarResult['success']) {
                $errorMessage = $serverAvatarResult['error'] ?? 'Unknown error';

                // Provide more specific error messages for common issues
                if (strpos($errorMessage, 'ip has already been taken') !== false) {
                    $errorMessage = 'ServerAvatar installation failed: This IP address is already registered in ServerAvatar. Please try a different server or contact support.';
                }

                $this->updateStatus('failed', "ServerAvatar installation failed: " . $errorMessage);
                throw new \Exception('ServerAvatar installation failed: ' . $errorMessage);
            }

            $this->request->update([
                'serveravatar_server_id' => $serverAvatarResult['server_id'],
                'serveravatar_response' => $serverAvatarResult['response'],
            ]);

            $this->updateStatus('serveravatar_installed', 'ServerAvatar installed...');

            // Step 7: Install application stack
            $this->updateStatus('installing_application', 'Installing application stack...');
            
            $appConfig = [
                'web_server' => $this->request->web_server,
                'database_type' => $this->request->database_type,
                'nodejs' => $this->request->nodejs,
            ];

            $appResult = $this->installApplicationStack(
                $serverAvatarResult['server_id'],
                $appConfig
            );

            if (!$appResult['success']) {
                throw new \Exception('Application stack installation failed: ' . ($appResult['error'] ?? 'Unknown error'));
            }

            // Step 8: Create final server record
            $this->updateStatus('completed', 'Provisioning completed successfully!');

            $finalServer = CustomerProviderProvisionedServer::create([
                'user_id' => $this->request->user_id,
                'my_provider_provisioning_request_id' => $this->request->id,
                'server_provider_id' => $this->request->server_provider_id,
                'name' => $this->request->server_name,
                'provider' => $this->request->provider,
                'provider_server_id' => $providerServerId,
                'ip_address' => $serverIp,
                'region' => $this->request->region,
                'plan_slug' => $this->request->plan_slug,
                'ssh_private_key' => encrypt($sshKeyPair['private']),
                'ssh_public_key' => $sshKeyPair['public'],
                'root_password' => encrypt($rootPassword),
                'serveravatar_server_id' => $this->request->serveravatar_server_id,
                'server_specs' => [
                    'web_server' => $this->request->web_server,
                    'database_type' => $this->request->database_type,
                    'nodejs' => $this->request->nodejs,
                ],
                'status' => 'active',
            ]);

            $this->request->update([
                'completed_at' => now(),
            ]);

            Log::info("Provisioning completed for request {$this->request->id}, server {$finalServer->id} created");

        } catch (\Exception $e) {
            $this->updateStatus('failed', "Provisioning failed: {$e->getMessage()}");
            
            $this->request->update([
                'failure_reason' => $e->getMessage(),
                'completed_at' => now(),
            ]);

            Log::error("Provisioning failed for request {$this->request->id}: {$e->getMessage()}");
            
            throw $e;
        }
    }

    /**
     * Install ServerAvatar using direct installation API
     */
    protected function installServerAvatarDirect(string $ip, string $rootPassword, string $privateKey): array
    {
        try {
            $serverAvatarService = new ServerAvatarService(app()->make(\GuzzleHttp\ClientInterface::class));

            // Create server using direct installation API
            $createResult = $serverAvatarService->createServerDirectInstallation(
                $this->request->server_name,
                $this->request->web_server,
                $this->request->database_type,
                $this->request->nodejs,
                $ip,
                $rootPassword,
                22 // SSH port
            );

            if (!$createResult['success']) {
                throw new \Exception('ServerAvatar server creation failed: ' . ($createResult['error'] ?? 'Unknown error'));
            }

            $serverId = $createResult['server_id'];

            // Poll for server completion using the existing polling method
            $pollResult = $serverAvatarService->pollServerStatus($serverId);

            return [
                'success' => true,
                'server_id' => $serverId,
                'response' => $createResult['response'],
                'poll_result' => $pollResult,
            ];

        } catch (\Exception $e) {
            Log::error("ServerAvatar direct installation failed: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Install application stack on ServerAvatar server
     */
    protected function installApplicationStack(int $serverId, array $config): array
    {
        try {
            $serverAvatarService = new ServerAvatarService(app()->make(\GuzzleHttp\ClientInterface::class));

            // Create database if needed
            if ($config['database_type'] !== 'none') {
                $dbPayload = [
                    'type' => $config['database_type'],
                    'name' => $this->request->database_name ?: $this->request->server_name . '_db',
                    'username' => $this->request->database_user ?: 'admin',
                    'password' => $this->request->database_password ?: $this->provisioningService->generatePassword(12),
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
                'username' => $this->request->app_system_user ?: 'deploy',
                'password' => $this->request->app_system_password ?: $this->provisioningService->generatePassword(12),
                'sudo' => true,
            ];

            $userResult = $serverAvatarService->createSystemUser($serverId, $userPayload);

            if (!isset($userResult['id'])) {
                throw new \Exception('Failed to create system user');
            }

            // Create application if application is specified
            if ($this->request->application) {
                $this->updateStatus('installing_application', 'Creating application...');

                $appPayload = [
                    'name' => $this->request->application_name ?: $this->request->server_name,
                    'domain' => $this->request->domain,
                    'www_enabled' => $this->request->www_enabled ?? true,
                ];

                // Add application-specific fields based on the application type
                if ($this->request->application === 'wordpress') {
                    $appPayload = array_merge($appPayload, [
                        'language' => $this->request->site_language,
                        'timezone' => $this->request->timezone,
                        'admin_email' => $this->request->wp_admin_email,
                        'admin_username' => $this->request->wp_admin_user,
                        'admin_password' => $this->request->wp_admin_password,
                        'site_title' => $this->request->wp_site_title,
                        'install_lscache' => $this->request->wp_lscache ?? false,
                    ]);
                } elseif ($this->request->application === 'wordpress_recipe') {
                    $appPayload['recipe_id'] = $this->request->application_id;
                }

                $appResult = $serverAvatarService->createApplication($serverId, $appPayload);

                if (!isset($appResult['id'])) {
                    throw new \Exception('Failed to create application');
                }

                // Poll for application installation completion
                $serverAvatarService->pollApplicationStatus($serverId, $appResult['id']);
            }

            return [
                'success' => true,
                'response' => [
                    'database' => $dbResult ?? null,
                    'user' => $userResult,
                    'application' => $appResult ?? null,
                ],
            ];

        } catch (\Exception $e) {
            Log::error("Application stack installation failed: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    protected function updateStatus(string $status, string $message): void
    {
        $this->request->update([
            'status' => $status,
            'status_log' => array_merge(
                $this->request->status_log ?? [],
                [[
                    'status' => $status,
                    'message' => $message,
                    'timestamp' => now()->toISOString(),
                ]]
            ),
        ]);
    }

    protected function extractServerId(array $response, string $provider): ?string
    {
        return match($provider) {
            'linode' => $response['id'] ?? null,
            'hetzner' => $response['server']['id'] ?? null,
            'vultr' => $response['instance']['id'] ?? null,
            'digitalocean' => $response['droplet']['id'] ?? null,
            default => null,
        };
    }

    protected function extractServerIp(array $response, string $provider): ?string
    {
        return match($provider) {
            'linode' => $response['ipv4'][0] ?? null,
            'hetzner' => $response['server']['public_net']['ipv4']['ip'] ?? null,
            'vultr' => $response['instance']['main_ip'] ?? null,
            'digitalocean' => $response['droplet']['networks']['v4'][0]['ip_address'] ?? null,
            default => null,
        };
    }

    public function failed(\Throwable $exception): void
    {
        $this->request->update([
            'status' => 'failed',
            'failure_reason' => $exception->getMessage(),
            'completed_at' => now(),
        ]);
    }
}
