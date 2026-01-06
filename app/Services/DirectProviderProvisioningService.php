<?php

namespace App\Services;

use App\Models\MyProviderProvisioningRequest;
use App\Services\Providers\CloudProviderInterface;
use App\Services\ServerAvatarService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use phpseclib3\Net\SFTP;
use phpseclib3\Crypt\PublicKeyLoader;

class DirectProviderProvisioningService
{
    public function __construct(
        private CloudProviderInterface $provider,
        private MyProviderProvisioningRequest $request
    ) {}

    public function createServer(): array
    {
        Log::info('DirectProviderProvisioningService: Starting server creation', [
            'request_id' => $this->request->id,
            'provider' => $this->request->provider,
        ]);

        // Generate SSH key pair using phpseclib
        $sshKey = $this->generateSSHKey();
        
        // Prepare config based on provider requirements
        $config = [
            'server_name' => $this->request->server_name,
            'region' => $this->request->region,
            'plan_slug' => $this->request->plan_slug,
            'image' => $this->request->image,
            'ssh_keys' => [$sshKey['public']],
        ];

        // Linode requires user-provided root password
        if ($this->request->provider === 'linode') {
            if (empty($this->request->root_password)) {
                return [
                    'success' => false,
                    'error' => 'Root password is required for Linode'
                ];
            }
            $config['root_password'] = $this->request->root_password;
        }

        Log::info('DirectProviderProvisioningService: Creating server with config', $config);

        // Create server via provider API
        $result = $this->provider->createServer($config);

        if (! $result['success']) {
            Log::error('DirectProviderProvisioningService: Server creation failed', [
                'error' => $result['error']
            ]);
            return ['success' => false, 'error' => $result['error']];
        }

        // Extract server details based on provider response format
        $serverData = $result['response'];
        
        if ($this->request->provider === 'hetzner') {
            // Hetzner response format
            $serverId = $serverData['server']['id'];
            $ip = $serverData['server']['public_net']['ipv4']['ip'];
            
            Log::info('DirectProviderProvisioningService: Hetzner server created', [
                'server_id' => $serverId,
                'ip' => $ip,
            ]);

            // Wait 60 seconds before resetting password
            Log::info('DirectProviderProvisioningService: Waiting 60 seconds before password reset');
            sleep(60);

            // Reset password for Hetzner
            Log::info('DirectProviderProvisioningService: Resetting Hetzner password');
            $resetResult = $this->provider->resetPassword($serverId);
            
            if (! $resetResult['success']) {
                return [
                    'success' => false,
                    'error' => "Password reset failed: {$resetResult['error']}"
                ];
            }

            $password = $resetResult['response']['root_password'] ?? null;
            
            Log::info('DirectProviderProvisioningService: Password reset successful', [
                'password_length' => $password ? strlen($password) : 0
            ]);

        } else {
            // Linode response format
            $serverId = $serverData['id'];
            $ip = $serverData['ipv4'][0] ?? null;
            $password = $this->request->root_password;
            
            Log::info('DirectProviderProvisioningService: Linode server created', [
                'server_id' => $serverId,
                'ip' => $ip,
            ]);
        }

        // Update request with server details
        $this->request->update([
            'provider_server_id' => $serverId,
            'server_ip' => $ip,
            'extracted_root_password' => $password,
            'generated_ssh_private_key' => $sshKey['private'],
            'generated_ssh_public_key' => $sshKey['public'],
            'provider_response' => $serverData,
        ]);

        return [
            'success' => true,
            'server_id' => $serverId,
            'ip' => $ip,
            'password' => $password,
            'ssh_private' => $sshKey['private'],
            'ssh_public' => $sshKey['public']
        ];
    }

    public function setupSSH(array $serverResult): array
    {
        Log::info('DirectProviderProvisioningService: Setting up SSH', [
            'ip' => $serverResult['ip'],
            'provider' => $this->request->provider,
        ]);

        // Wait for server to be ready
        Log::info('DirectProviderProvisioningService: Waiting 15 seconds for server to be ready');
        sleep(15);

        try {
            // Connect via SSH
            $ssh = $this->connectSSH(
                $serverResult['ip'],
                $serverResult['password'],
                $serverResult['ssh_private']
            );

            if (! $ssh) {
                Log::error('DirectProviderProvisioningService: SSH connection failed');
                return ['success' => false, 'error' => 'SSH connection failed'];
            }

            Log::info('DirectProviderProvisioningService: SSH connected successfully');

            // Install required packages
            $commands = [
                'apt-get update',
                'apt-get install -y curl wget git',
            ];

            foreach ($commands as $command) {
                Log::info("DirectProviderProvisioningService: Executing: {$command}");
                $output = $ssh->exec($command);
                Log::info("DirectProviderProvisioningService: Output: {$output}");
            }

            // Add the generated public key to authorized_keys
            $sshKeyPublic = $this->request->generated_ssh_public_key;
            $sshKeyPrivate = $this->request->generated_ssh_private_key;
            
            $addKeyCommand = "mkdir -p ~/.ssh && echo '{$sshKeyPublic}' >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys";
            $ssh->exec($addKeyCommand);
            
            Log::info('DirectProviderProvisioningService: SSH key added to authorized_keys');

            // Close connection
            $ssh->exec('exit');

            return ['success' => true];

        } catch (\Exception $e) {
            Log::error('DirectProviderProvisioningService: SSH setup exception', [
                'message' => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function installServerAvatar(array $sshResult): array
    {
        Log::info('DirectProviderProvisioningService: Installing ServerAvatar', [
            'server_name' => $this->request->server_name,
            'ip' => $this->request->server_ip,
            'web_server' => $this->request->web_server,
            'database_type' => $this->request->database_type,
            'nodejs' => $this->request->nodejs,
        ]);

        $saService = new ServerAvatarService();
        
        try {
            // Create server in ServerAvatar using direct installation API
            // This matches the exact format: curl --location 'https://api.serveravatar.com/organizations/2152/direct-installation/generate-command'
            $server = $saService->createServerDirectInstallation(
                $this->request->server_name,
                $this->request->web_server,
                $this->request->database_type,
                $this->request->nodejs,
                $this->request->server_ip,
                $this->request->extracted_root_password
            );

            if (! $server['success']) {
                Log::error('DirectProviderProvisioningService: ServerAvatar creation failed', [
                    'error' => $server['error']
                ]);
                return ['success' => false, 'error' => $server['error']];
            }

            Log::info('DirectProviderProvisioningService: ServerAvatar installed successfully', [
                'server_id' => $server['server_id']
            ]);

            return [
                'success' => true,
                'server_id' => $server['server_id'],
                'response' => $server['response']
            ];

        } catch (\Exception $e) {
            Log::error('DirectProviderProvisioningService: ServerAvatar installation exception', [
                'message' => $e->getMessage(),
            ]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function installApplication(array $sshResult): array
    {
        Log::info('DirectProviderProvisioningService: Installing application', [
            'request_id' => $this->request->id,
        ]);

        // Application installation via ServerAvatar API
        // This would typically be handled by ServerAvatar's application deployment
        // For now, we'll mark this as successful since ServerAvatar handles app installation

        return ['success' => true];
    }

    public function createFinalServerRecord(array $serverResult, array $sshResult, array $saResult): void
    {
        Log::info('DirectProviderProvisioningService: Creating final server record', [
            'server_id' => $saResult['server_id'],
        ]);

        $server = \App\Models\CustomerProviderProvisionedServer::create([
            'user_id' => $this->request->user_id,
            'my_provider_provisioning_request_id' => $this->request->id,
            'server_provider_id' => $this->request->server_provider_id,
            'name' => $this->request->server_name,
            'provider' => $this->request->provider,
            'provider_server_id' => $serverResult['server_id'],
            'ip_address' => $serverResult['ip'],
            'region' => $this->request->region,
            'plan_slug' => $this->request->plan_slug,
            'ssh_private_key' => $serverResult['ssh_private'],
            'ssh_public_key' => $serverResult['ssh_public'],
            'root_password' => $serverResult['password'],
            'serveravatar_server_id' => $saResult['server_id'],
            'server_specs' => [
                'web_server' => $this->request->web_server,
                'database' => $this->request->database_type,
                'nodejs' => $this->request->nodejs,
            ],
            'status' => 'active',
        ]);

        Log::info('DirectProviderProvisioningService: Final server record created', [
            'record_id' => $server->id,
        ]);
    }

    public function generateSSHKey(): array
    {
        Log::info('DirectProviderProvisioningService: Generating SSH key pair');

        // Generate RSA key pair using phpseclib
        $keyPair = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA
        ]);

        openssl_pkey_export($keyPair, $privateKey);
        $publicKeyDetails = openssl_pkey_get_details($keyPair);
        $publicKey = $publicKeyDetails['key'];

        Log::info('DirectProviderProvisioningService: SSH key pair generated', [
            'private_key_length' => strlen($privateKey),
            'public_key_length' => strlen($publicKey),
        ]);

        return [
            'private' => $privateKey,
            'public' => $publicKey
        ];
    }

    public function generatePassword(int $length = 16): string
    {
        Log::info('DirectProviderProvisioningService: Generating secure password');

        // Generate a secure random password
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+';
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= $characters[random_int(0, strlen($characters) - 1)];
        }

        Log::info('DirectProviderProvisioningService: Password generated', [
            'length' => strlen($password)
        ]);

        return $password;
    }

    public function testSSHConnection(string $ip, string $username, string $password, string $privateKey): bool
    {
        Log::info('DirectProviderProvisioningService: Testing SSH connection', [
            'ip' => $ip,
            'username' => $username,
        ]);

        try {
            // Connect via SSH
            $ssh = $this->connectSSH($ip, $password, $privateKey);

            if (! $ssh) {
                Log::error('DirectProviderProvisioningService: SSH connection failed');
                return false;
            }

            Log::info('DirectProviderProvisioningService: SSH connection successful');

            // Install the public key in authorized_keys
            $publicKey = $this->request->generated_ssh_public_key;
            $addKeyCommand = "mkdir -p ~/.ssh && echo '" . addslashes($publicKey) . "' >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys";
            $ssh->exec($addKeyCommand);

            Log::info('DirectProviderProvisioningService: SSH key installed in authorized_keys');

            // Test a simple command to verify the connection works
            $testResult = $this->executeSSH($ssh, 'echo "SSH connection test successful"');

            if (strpos($testResult, 'successful') === false) {
                Log::error('DirectProviderProvisioningService: SSH test command failed');
                return false;
            }

            Log::info('DirectProviderProvisioningService: SSH connection verified');
            return true;

        } catch (\Exception $e) {
            Log::error('DirectProviderProvisioningService: SSH connection test failed', [
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function connectSSH($ip, $password, $privateKey): ?SFTP
    {
        Log::info('DirectProviderProvisioningService: Attempting SSH connection', [
            'ip' => $ip,
        ]);

        try {
            $ssh = new SFTP($ip, 22, 30); // 30 second timeout

            if (! $ssh->login('root', $password)) {
                Log::error('DirectProviderProvisioningService: SSH login failed with password');
                
                // Try with private key
                $key = PublicKeyLoader::load($privateKey);
                if (! $ssh->login('root', $key)) {
                    Log::error('DirectProviderProvisioningService: SSH login failed with key');
                    return null;
                }
            }

            Log::info('DirectProviderProvisioningService: SSH connection successful');
            return $ssh;

        } catch (\Exception $e) {
            Log::error('DirectProviderProvisioningService: SSH connection exception', [
                'message' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function executeSSH($ssh, $command): string
    {
        $output = $ssh->exec($command);
        Log::info('DirectProviderProvisioningService: SSH command executed', [
            'command' => $command,
            'output' => $output,
        ]);
        return $output;
    }
}
