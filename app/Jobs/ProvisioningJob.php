<?php

namespace App\Jobs;

use App\Mail\ProvisioningCompleted;
use App\Mail\ProvisioningFailed;
use App\Models\ApplicationConfig;
use App\Models\ProvisionedServer;
use App\Models\ProvisioningRequest;
use App\Services\CredentialService;
use App\Services\SshKeyService;
use App\Services\ServerAvatarService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ProvisioningJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;
    public int $tries;
    public array $backoff;

    private const NODE_APPS = ['uptimekuma', 'nodered', 'n8n', 'nodebb'];

    public function __construct(public ProvisioningRequest $request)
    {
        $this->timeout = config('provisioning.queue.timeout', 3600);
        $this->tries = config('provisioning.queue.tries', 3);
        $this->backoff = config('provisioning.queue.backoff', [300, 600, 1200]);
    }

    public function handle(ServerAvatarService $serverAvatar, CredentialService $credentialService, SshKeyService $sshKeyService): void
    {
        try {
            $data = $this->request->request_data;

            // 0. Generate SSH Key Pair
            $this->updateStatus('ssh_key_generating', 'Generating SSH key pair.');
            $keyPair = $sshKeyService->generateKeyPair("appcontrol@{$data['domain']}");
            $this->addAuditLog('ssh_key.generated', ['fingerprint' => $sshKeyService->getFingerprint($keyPair['public_key'])]);

            // 1. Create Server
            $this->updateStatus('server_creating', 'Initiating server creation.');
            $serverPayload = $this->buildServerPayload($data, $keyPair['public_key']);

            $response = $serverAvatar->createServer($serverPayload);
            
            // Extract the server object from the response
            // ServerAvatar API returns: {"message": "...", "server": {...}}
            if (!isset($response['server'])) {
                Log::error("Provisioning failed for request {$this->request->id}: Server response missing 'server' object", [
                    'response' => $response,
                    'server_payload' => $serverPayload
                ]);
                throw new \Exception("ServerAvatar API response is missing required 'server' object. Response keys: " . implode(', ', array_keys($response)));
            }
            
            $server = $response['server'];
            
            // Validate that the server object contains the required 'id' field
            if (!isset($server['id'])) {
                Log::error("Provisioning failed for request {$this->request->id}: Server object missing 'id' field", [
                    'response' => $response,
                    'server' => $server,
                    'server_payload' => $serverPayload
                ]);
                throw new \Exception("ServerAvatar API response server object is missing required 'id' field. Server keys: " . implode(', ', array_keys($server)));
            }
            
            $serverId = $server['id'];
            
            // Log the extracted server ID for confirmation
            Log::info("Server ID extracted successfully from nested server object", [
                'server_id' => $serverId,
                'server_name' => $server['name'] ?? 'unknown',
                'response_structure' => [
                    'has_message' => isset($response['message']),
                    'has_server' => isset($response['server']),
                    'server_keys' => array_keys($server)
                ]
            ]);
            
            $this->request->update(['server_id' => $serverId]);
            $this->addAuditLog('server.create.sent', ['payload' => $serverPayload]);

            // 2. Poll Server Status
            $this->addAuditLog('server.poll.start', ['server_id' => $serverId]);
            // polledStatus now returns structured data with server and progress info
            $pollResult = $serverAvatar->pollServerStatus($serverId, config('serveravatar.timeout.server_creation')); 
            $polledStatus = $pollResult['server'] ?? $pollResult;
            $progressInfo = $pollResult['progress'] ?? [];
            
            // Extract IP address from polling response when available
            // IP becomes available when status reaches "installing" phase
            // Check multiple possible keys for IP address
            $serverIp = $polledStatus['ip'] ?? $polledStatus['ip_address'] ?? $polledStatus['instance_ip'] ?? null;
            
            // If IP is not available yet, try to get it from the server object directly
            if (!$serverIp && isset($pollResult['server']) && isset($pollResult['server']['ip'])) {
                $serverIp = $pollResult['server']['ip'];
            }
            
            // Fallback: If IP still not available, we'll try to get it later
            if (!$serverIp) {
                Log::warning("IP address not found in initial polling response for server {$serverId}. Will attempt to retrieve during finalization.", [
                    'polled_status_keys' => array_keys($polledStatus),
                    'server_keys' => isset($pollResult['server']) ? array_keys($pollResult['server']) : [],
                ]);
            }
            
            // Log the IP extraction for debugging
            Log::info("IP address extracted from polling response", [
                'server_id' => $serverId,
                'extracted_ip' => $serverIp,
                'polled_status_keys' => array_keys($polledStatus),
                'polled_status' => $polledStatus
            ]);
            
            $this->addAuditLog('server.poll.end', [
                'server_id' => $serverId, 
                'status' => $polledStatus['agent_status'] ?? 'unknown',
                'progress' => $progressInfo,
                'ip_address' => $serverIp
            ]);
            $this->updateStatus('server_ready', 'Server is ready.');

            // 3. Create Application/Clone Site
            $this->updateStatus('app_deploying', 'Deploying application.');
            
            // Log the application creation step
            Log::info("Starting application creation step", [
                'server_id' => $serverId,
                'application_type' => $data['application'],
                'is_node_app' => in_array($data['application'], self::NODE_APPS),
                'is_wordpress_recipe' => $data['application'] === 'wordpress_recipe'
            ]);
            
            $application = match (true) {
                in_array($data['application'], self::NODE_APPS) => $this->handleNodeApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'wordpress_recipe' => $this->handleCloneApplication($data, $serverId, $serverAvatar),
                $data['application'] === 'wordpress' => $this->handleWordpressApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'joomla' => $this->handleJoomlaApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'prestashop' => $this->handlePrestashopApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'craftcms' => $this->handleCraftCmsApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'mautic' => $this->handleMauticApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'akaunting' => $this->handleAkauntingApplication($data, $serverId, $serverAvatar, $credentialService),
                $data['application'] === 'statamic' => $this->handleStatamicApplication($data, $serverId, $serverAvatar, $credentialService),
                default => $this->handlePhpApplication($data, $serverId, $serverAvatar, $credentialService),
            };
            
            // Log the application creation result
            Log::info("Application creation completed", [
                'server_id' => $serverId,
                'application_id' => $application['id'] ?? 'unknown',
                'application_name' => $application['name'] ?? 'unknown',
                'application_status' => $application['status'] ?? 'unknown'
            ]);
            
            $this->request->update(['application_id' => $application['id']]);

            // 4. Store Credentials and Config
            $credentialService->storeCredentials($this->request->id, $data);
            ApplicationConfig::create([
                'provisioning_request_id' => $this->request->id,
                'framework' => $data['application'],
                'domain' => $data['domain'],
                'www_enabled' => $data['www_enabled'],
                'server_id' => $serverId,
                'application_id' => $application['id'],
            ]);

            // 5. Create ProvisionedServer Record
            $provisionedServer = ProvisionedServer::create([
                'user_id' => $this->request->user_id,
                'provider' => $data['provider_type'],
                'provider_server_id' => $serverId,
                'name' => $data['server_name'],
                'ip_address' => $serverIp, // Use IP from polling response instead of initial response
                'region' => $data['hetzner_region'] ?? $data['custom_ip'],
                'size_slug' => $data['sizeSlug'],
                'os_version' => $data['os_version'] ?? 22,
                'web_server' => $data['web_server'],
                'database_type' => $data['database_type'],
                'status' => 'ready',
                'last_status_synced_at' => now(),
                'metadata' => $server,
            ]);

            // 6. Create SSH Key Record
            $provisionedServer->sshKey()->create([
                'public_key' => $keyPair['public_key'],
                'private_key' => $keyPair['private_key'],
                'fingerprint' => $sshKeyService->getFingerprint($keyPair['public_key']),
            ]);

            // 7. Finalize and Notify
            // We use the initial server object + polled status for completeness
            $finalServerState = array_merge($server, $polledStatus);
            
            // Try to get IP address from the final server state if it wasn't available before
            if (!$serverIp && isset($finalServerState['ip'])) {
                $serverIp = $finalServerState['ip'];
                Log::info("IP address found in final server state for server {$serverId}. Updating ProvisionedServer record.", [
                    'ip_address' => $serverIp
                ]);
                
                // Update the ProvisionedServer record with the IP address
                $provisionedServer->update(['ip_address' => $serverIp]);
            }
            
            $this->request->markAsComplete(['server' => $finalServerState, 'application' => $application]);
            $this->addAuditLog('provisioning.complete');
            // Temporarily disable email notifications to prevent mailpit connection errors
            // Mail::to($this->request->user)->send(new ProvisioningCompleted($this->request));

        } catch (Throwable $e) {
            $this->request->markAsFailed($e->getMessage());
            $this->addAuditLog('provisioning.failed', ['error' => $e->getMessage()], 500);
            Log::error("Provisioning failed for request {$this->request->id}: {$e->getMessage()}");
            $this->release(300);
        }
    }

    private function handlePhpApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting PHP application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);
        


       
        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for PHP application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("User payload", [
            'user_details' => $userResult
        ]);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }
        

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
          Log::info("DB payload", [
            'DB_details' => $dbPayload
        ]);
        
        
        Log::info("Creating database for PHP application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }



        // Create Application
        $appPayload = $this->buildPhpApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating PHP application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // PHP applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleNodeApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Node application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);
        
        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Node application", [
            'server_id' => $serverId,
            'username' => $userPayload['username']
        ]);
        $serverAvatar->createSystemUser($serverId, $userPayload);
        $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);

        // Create Application
        $appPayload = $this->buildNodeApplicationPayload($data);
        Log::info("Creating Node application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        $application = $serverAvatar->createApplication($serverId, $appPayload);
        $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);

        // Poll Application Status
        Log::info("Polling Node application status", [
            'server_id' => $serverId,
            'app_id' => $application['id'] ?? 'unknown'
        ]);
        $this->addAuditLog('application.poll.start', ['app_id' => $application['id']]);
        return $serverAvatar->pollApplicationStatus($serverId, $application['id'], config('serveravatar.timeout.app_deployment'));
    }

    private function handleCloneApplication(array $data, int $serverId, ServerAvatarService $serverAvatar): array
    {
        Log::info("Starting clone application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);
        
        // For Blog recipe, use source server ID 33077 in the API URL
        $sourceServerId = 33077; // Blog recipe source server ID
        $clonePayload = $this->buildClonePayload($data, $serverId);
        
        Log::info("Cloning site from source server", [
            'source_server_id' => $sourceServerId,
            'target_server_id' => $serverId,
            'clone_payload' => $clonePayload
        ]);
        
        $clonedApp = $serverAvatar->cloneSite($sourceServerId, $clonePayload);
        $this->addAuditLog('application.clone.sent', ['payload' => $clonePayload]);

        // Extract the actual application ID from the response data
        // The API response structure is: {"data": {"migration_application_id": 126850, ...}, "message": "..."}
        $actualAppId = $clonedApp['data']['migration_application_id'] ?? null;
        
        if (!$actualAppId) {
            Log::error("Clone application failed: migration_application_id not found in response", [
                'server_id' => $serverId,
                'cloned_app_response' => $clonedApp
            ]);
            throw new \Exception("Clone application failed: migration_application_id not found in response");
        }
        
        Log::info("Clone application created successfully", [
            'server_id' => $serverId,
            'cloned_app_id' => $clonedApp['data']['id'] ?? 'unknown',
            'migration_application_id' => $actualAppId,
            'migration_database_id' => $clonedApp['data']['migration_database_id'] ?? 'unknown'
        ]);

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when clone process starts successfully
        return [
            'id' => $actualAppId,
            'name' => $data['application_name'] ?? 'appClone',
            'status' => 'active', // Clone operations are considered active immediately
            'server_id' => $serverId,
            'migration_database_id' => $clonedApp['data']['migration_database_id'] ?? null,
            'clone_response' => $clonedApp
        ];
    }

    private function handleWordpressApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting WordPress application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for WordPress application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for WordPress application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildWordpressApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating WordPress application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("WordPress application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("WordPress application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("WordPress application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // WordPress applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleJoomlaApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Joomla application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Joomla application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for Joomla application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildJoomlaApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating Joomla application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Joomla application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Joomla application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Joomla application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // Joomla applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handlePrestashopApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting PrestaShop application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for PrestaShop application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for PrestaShop application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildPrestashopApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating PrestaShop application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("PrestaShop application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("PrestaShop application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("PrestaShop application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // PrestaShop applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleCraftCmsApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Craft CMS application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Craft CMS application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for Craft CMS application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildCraftCmsApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating Craft CMS application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Craft CMS application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Craft CMS application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Craft CMS application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // Craft CMS applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleMauticApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Mautic application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Mautic application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for Mautic application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildMauticApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating Mautic application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Mautic application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Mautic application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Mautic application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // Mautic applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleAkauntingApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Akaunting application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Akaunting application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for Akaunting application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildAkauntingApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating Akaunting application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Akaunting application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Akaunting application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Akaunting application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // Akaunting applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function handleStatamicApplication(array $data, int $serverId, ServerAvatarService $serverAvatar, CredentialService $credentialService): array
    {
        Log::info("Starting Statamic application creation", [
            'server_id' => $serverId,
            'application_type' => $data['application'],
            'domain' => $data['domain']
        ]);

        // Create System User
        $userPayload = $this->buildSystemUserPayload($data);
        Log::info("Creating system user for Statamic application", [
            'server_id' => $serverId,
            'username' => $userPayload['username'],
            'user_payload' => $userPayload
        ]);
        
        try {
            $userResult = $serverAvatar->createSystemUser($serverId, $userPayload);
            Log::info("System user creation successful", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'user_result' => $userResult
            ]);
            $this->addAuditLog('system_user.created', ['user' => $userPayload['username']]);
        } catch (\Exception $e) {
            Log::error("System user creation failed", [
                'server_id' => $serverId,
                'username' => $userPayload['username'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("System user creation failed: " . $e->getMessage());
        }

        // Create Database and DB User
        $dbPayload = $this->buildDatabasePayload($data);
        Log::info("Creating database for Statamic application", [
            'server_id' => $serverId,
            'database_name' => $dbPayload['name'],
            'database_user' => $dbPayload['username'],
            'database_payload' => $dbPayload
        ]);
        
        try {
            $databaseResult = $serverAvatar->createDatabase($serverId, $dbPayload);
            Log::info("Database creation successful", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'database_result' => $databaseResult
            ]);
            $this->addAuditLog('database.created', ['database' => $dbPayload['name']]);
        } catch (\Exception $e) {
            Log::error("Database creation failed", [
                'server_id' => $serverId,
                'database_name' => $dbPayload['name'],
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Database creation failed: " . $e->getMessage());
        }

        // Create Application
        $appPayload = $this->buildStatamicApplicationPayload($data, $userResult['systemUser']['id'] ?? null);
        Log::info("Creating Statamic application", [
            'server_id' => $serverId,
            'app_payload' => $appPayload
        ]);
        
        try {
            $application = $serverAvatar->createApplication($serverId, $appPayload);
            Log::info("Statamic application creation successful", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'],
                'application_result' => $application
            ]);
            $this->addAuditLog('application.create.sent', ['payload' => $appPayload]);
        } catch (\Exception $e) {
            Log::error("Statamic application creation failed", [
                'server_id' => $serverId,
                'application_name' => $appPayload['name'] ?? 'unknown',
                'error' => $e->getMessage()
            ]);
            throw new \Exception("Statamic application creation failed: " . $e->getMessage());
        }

        // ✅ FIX: Return application data immediately without polling
        // The ServerAvatar API returns a 200 response when application is successfully created
        // Application data is nested under 'application' key in the response
        $appData = $application['application'] ?? $application;
        return [
            'id' => $appData['id'],
            'name' => $appPayload['name'],
            'status' => 'active', // Statamic applications are considered active immediately
            'server_id' => $serverId,
            'application_response' => $application
        ];
    }

    private function buildServerPayload(array $data, string $publicKey): array
    {
        if ($data['provider_type'] === 'hetzner') {
            return [
                'name' => $data['server_name'],
                'provider' => 'hetzner',
                'cloud_server_provider_id' => (int) config('serveravatar.hetzner.provider_id'),
                'region' => $data['hetzner_region'],
                'sizeSlug' => (string) $data['sizeSlug'], // Cast to string to match curl "22"
                'version' => (int) ($data['os_version'] ?? 22), // Cast to int to match curl 22
                'ssh_key' => true, // Always true when we have a generated key
                'public_key' => $publicKey, // Use generated public key
                'web_server' => $data['web_server'],
                'database_type' => $data['database_type'],
                'nodejs' => (bool) ($data['nodejs_enabled'] ?? false), // Cast to boolean
                // 'yarn' is only for mern web server, handled by ServerAvatarService directly if mern web server is selected.
                // 'linode_root_password' is only for Linode
            ];
        }
        
        // Fallback for custom provider
        return [
            'ip' => $data['custom_ip'],
            'port' => $data['custom_port'],
            'root_password' => $data['custom_root_password'],
        ];
    }
    
    private function buildPhpApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        // For custom PHP applications, use the custom method and framework
        $isCustomPhp = $data['application'] === 'custom';
        
        $payload = [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => $isCustomPhp ? 'custom' : 'one_click',
            'framework' => $isCustomPhp ? 'custom' : $data['application'],
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
        ];

        // Handle system user configuration based on application type and whether we have an existing user ID
        if ($isCustomPhp && $systemUserId) {
            // For custom PHP apps with existing system user (after system user creation)
            $payload['systemUser'] = 'existing';
            $payload['systemUserId'] = $systemUserId;
        } elseif ($isCustomPhp) {
            // For custom PHP apps creating new system user (before system user creation)
            $payload['systemUser'] = 'new';
            $payload['systemUserInfo'] = [
                'username' => $data['app_system_user'],
                'password' => $data['app_system_password'],
            ];
        } else {
            // For other PHP apps (WordPress, etc.) or when system user is handled separately
            $payload['systemUser'] = 'new';
            $payload['systemUserInfo'] = [
                'username' => $data['app_system_user'],
                'password' => $data['app_system_password'],
            ];
        }

        // Add custom application specific fields
        if ($isCustomPhp) {
            $payload['temp_sub_domain_name'] = '';
            $payload['webroot'] = '';
        }

        // WordPress specific fields
        if ($data['application'] === 'wordpress') {
            $payload['title'] = $data['wp_site_title'];
            $payload['email'] = $data['wp_admin_email'];
            $payload['username'] = $data['wp_admin_user'];
            $payload['password'] = $data['wp_admin_password'];
            $payload['site_language'] = $data['site_language'];
            $payload['timezone'] = $data['timezone'];
            $payload['database_name'] = $data['database_name'];
            $payload['install_litespeed_cache_plugin'] = $data['web_server'] === 'openlitespeed';
        }

        return $payload;
    }

    private function buildNodeApplicationPayload(array $data): array
    {
        return [
            'name' => $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => $data['application'],
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'new',
            'systemUserInfo' => [
                'username' => $data['app_system_user'],
                'password' => $data['app_system_password'],
            ],
            'www' => $data['www_enabled'] ?? false,
            'package_manager' => 'npm',
            'process_mode' => 'fork',
            // Add other required fields with defaults if necessary
            'username' => $data['app_system_user'],
            'password' => $data['app_system_password'],
            'email' => $data['wp_admin_email'] ?? "admin@{$data['domain']}", // Placeholder
        ];
    }

    private function buildClonePayload(array $data, int $newServerId): array
    {
        return [
            'site_type' => 'clone',
            'migration_server_id' => $newServerId, // Target server ID
            'type' => 'application',
            'application_id' => 126843, // Blog recipe application ID
            'systemUser' => 'new',
            'systemUserInfo' => [
                'username' => $data['app_system_user'],
                'password' => $data['app_system_password'],
            ],
            'application_name' => $data['application_name'] ?? 'appClone', // From wizard form
            'database_id' => 102355, // Blog recipe database ID
            'database_name' => $data['database_name'] ?? 'databaseClone', // From wizard form
        ];
    }
    
    private function buildDatabasePayload(array $data): array
    {
        // Validate that required database fields are present
        if (!isset($data['database_name']) || !isset($data['database_user']) || !isset($data['database_password'])) {
            Log::error("Database fields missing from form data", [
                'has_database_name' => isset($data['database_name']),
                'has_database_user' => isset($data['database_user']),
                'has_database_password' => isset($data['database_password']),
                'form_data_keys' => array_keys($data),
                'application_type' => $data['application'] ?? 'unknown'
            ]);
            throw new \Exception("Database configuration is incomplete. Please provide database name, user, and password.");
        }

        // Generate database name - use provided name or generate random 10-character string
        $dbName = $data['database_name'] ?? null;
        if (empty($dbName)) {
            // Generate a 10-character alphabetical string if not provided
            $letters = 'abcdefghijklmnopqrstuvwxyz';
            $dbName = '';
            for ($i = 0; $i < 10; $i++) {
                $dbName .= $letters[random_int(0, strlen($letters) - 1)];
            }
        }
        
        // ServerAvatar API expects exact field names: name, username, password
        return [
            'name' => $dbName, // Database Name from create filament wizard form field
            'username' => $data['database_user'], // Database User from create filament wizard form field
            'password' => $data['database_password'], // Database Password from create filament wizard form field
        ];
    }

    private function buildSystemUserPayload(array $data): array
    {
        return [
            'username' => $data['app_system_user'], // System User from create wizard form field
            'password' => $data['app_system_password'], // System User Password from create wizard
            'password_confirmation' => $data['app_system_password'], // System User Password from create wizard
            'public_key' => $data['public_ssh_key'] ?? null, // Optional public key
        ];
    }

    private function buildWordpressApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'wordpress',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'title' => $data['wp_site_title'],
            'email' => $data['wp_admin_email'],
            'username' => $data['wp_admin_user'],
            'password' => $data['wp_admin_password'],
            'site_language' => $data['site_language'],
            'timezone' => $data['timezone'],
            'database_name' => $data['database_name'],
            'install_litespeed_cache_plugin' => $data['web_server'] === 'openlitespeed',
        ];
    }

    private function buildJoomlaApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'joomla',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => '',
        ];
    }

    private function buildPrestashopApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'prestashop',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => '',
            'firstname' => $data['prestashop_firstname'],
            'lastname' => $data['prestashop_lastname'],
            'email' => $data['prestashop_email'],
            'password' => $data['prestashop_password'],
            'database_name' => $data['database_name'],
        ];
    }

    private function buildCraftCmsApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'craftcms',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => $data['craftcms_webroot'] ?? 'web',
            'email' => $data['craftcms_email'],
            'username' => $data['craftcms_username'],
            'password' => $data['craftcms_password'],
            'database_name' => $data['database_name'],
        ];
    }

    private function buildMauticApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'mautic',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => '',
            'firstname' => $data['mautic_firstname'],
            'lastname' => $data['mautic_lastname'],
            'email' => $data['mautic_email'],
            'title' => $data['mautic_title'],
            'username' => $data['mautic_username'],
            'password' => $data['mautic_password'],
            'mailer_name' => $data['mautic_mailer_name'],
            'mailer_email' => $data['mautic_mailer_email'],
            'mailer_host' => $data['mautic_mailer_host'],
            'mailer_port' => $data['mautic_mailer_port'],
            'mailer_username' => $data['mautic_mailer_username'],
            'mailer_password' => $data['mautic_mailer_password'],
            'database_name' => $data['database_name'],
        ];
    }

    private function buildAkauntingApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'akaunting',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => '',
            'email' => $data['akaunting_email'],
            'password' => $data['akaunting_password'],
            'database_name' => $data['database_name'],
        ];
    }

    private function buildStatamicApplicationPayload(array $data, ?int $systemUserId = null): array
    {
        return [
            'name' => $data['application_name'] ?? $data['application'] . '_' . str_replace('.', '_', $data['domain']),
            'method' => 'one_click',
            'framework' => 'statamic',
            'temp_domain' => false,
            'hostname' => $data['domain'],
            'systemUser' => 'existing',
            'systemUserId' => $systemUserId,
            'php_version' => $data['php_version'] ?? '8.2',
            'www' => $data['www_enabled'] ?? false,
            'webroot' => $data['statamic_webroot'] ?? 'public',
            'email' => $data['statamic_email'],
            'password' => $data['statamic_password'],
            'database_name' => $data['database_name'],
        ];
    }

    public function failed(Throwable $exception): void
    {
        $this->request->markAsFailed('The provisioning job failed after multiple attempts: ' . $exception->getMessage());
        $this->addAuditLog('provisioning.job_failed', ['error' => $exception->getMessage()]);
        Mail::to($this->request->user)->send(new ProvisioningFailed($this->request));
    }

    private function updateStatus(string $status, string $auditAction): void
    {
        $this->request->update(['status' => $status]);
        $this->addAuditLog($auditAction, ['status' => $status]);
    }

    private function addAuditLog(string $action, array $details = [], ?int $code = 200): void
    {
        $this->request->auditLogs()->create([
            'user_id' => $this->request->user_id,
            'action' => $action,
            'details' => $details,
            'api_response_code' => $code,
        ]);
    }

    /**
     * Update IP address for a provisioned server if it's missing
     */
    private function updateServerIpAddress(ProvisionedServer $provisionedServer, ServerAvatarService $serverAvatar): void
    {
        try {
            // Try to get the latest server information
            $serverInfo = $serverAvatar->getServer($provisionedServer->provider_server_id);
            
            if (isset($serverInfo['ip']) && !$provisionedServer->ip_address) {
                $provisionedServer->update(['ip_address' => $serverInfo['ip']]);
                Log::info("Updated IP address for provisioned server {$provisionedServer->id}", [
                    'server_id' => $provisionedServer->provider_server_id,
                    'ip_address' => $serverInfo['ip']
                ]);
                $this->addAuditLog('server.ip_updated', ['ip_address' => $serverInfo['ip']]);
            }
        } catch (\Exception $e) {
            Log::warning("Failed to update IP address for provisioned server {$provisionedServer->id}: " . $e->getMessage());
        }
    }
}
