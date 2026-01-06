<?php

namespace App\Services;

use App\Exceptions\ServerAvatar\AuthorizationException;
use App\Exceptions\ServerAvatar\RateLimitException;
use App\Exceptions\ServerAvatar\ResourceNotFoundException;
use App\Exceptions\ServerAvatar\ServerException;
use App\Exceptions\ServerAvatar\ValidationException;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException as GuzzleServerException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ServerAvatarService
{
    private string $baseUrl;
    private string $apiToken;
    private string $organizationId;
    private int $requestsPerMinute;
    private int $backoffMultiplier;

    public function __construct(private ClientInterface $client)
    {
        $this->baseUrl = config('serveravatar.base_url');
        $this->apiToken = config('serveravatar.api_token');
        $this->organizationId = config('serveravatar.organization_id');
        $this->requestsPerMinute = config('serveravatar.rate_limit.requests_per_minute');
        $this->backoffMultiplier = config('serveravatar.rate_limit.backoff_multiplier');
    }

    private function request(string $method, string $uri, array $options = []): array
    {
        $attempt = 0;
        $maxAttempts = 5; // For transient errors

        while ($attempt < $maxAttempts) {
            try {
                $response = $this->client->request($method, $this->baseUrl . $uri, array_merge_recursive([
                    'headers' => [
                        'Authorization' => 'Bearer ' . $this->apiToken,
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ],
                ], $options));

                $responseBody = $response->getBody()->getContents();
                $decoded = json_decode($responseBody, true);

                // Ensure we always return an array, even if the response is empty or invalid
                if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                    // If JSON decoding fails, return an empty array or handle based on response status
                    if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                        return []; // Successful response but empty body
                    } else {
                        throw new ServerException("Invalid JSON response from ServerAvatar API: {$responseBody}");
                    }
                }

                return $decoded ?? [];

            } catch (ClientException $e) {
                $response = $e->getResponse();
                $statusCode = $response->getStatusCode();
                $responseBody = $response->getBody()->getContents();
                $data = json_decode($responseBody, true);
                $message = $data['message'] ?? 'An error occurred';

                match ($statusCode) {
                    401, 403 => throw new AuthorizationException($message),
                    404 => throw new ResourceNotFoundException($message),
                    422 => throw new ValidationException($message, $data['errors'] ?? []),
                    429 => throw new RateLimitException($message, $response->getHeaderLine('Retry-After')),
                    default => throw new ServerException("Client error: {$statusCode} - {$message}"),
                };
            } catch (GuzzleServerException | ConnectException $e) {
                $attempt++;
                if ($attempt >= $maxAttempts) {
                    throw new ServerException('ServerAvatar API is unavailable after multiple attempts.', 0, $e);
                }
                // Exponential backoff
                usleep(1000000 * $this->backoffMultiplier * $attempt);
            } catch (\Exception $e) {
                // Catch any other exceptions that might cause null return
                $attempt++;
                if ($attempt >= $maxAttempts) {
                    throw new ServerException('Unexpected error communicating with ServerAvatar API: ' . $e->getMessage(), 0, $e);
                }
                usleep(1000000 * $this->backoffMultiplier * $attempt);
            }
        }
        throw new ServerException('Failed to communicate with ServerAvatar API after multiple attempts.');
    }

    public function getHetznerRegions(int $providerId): array
    {
        $cacheKey = "serveravatar_hetzner_regions_{$providerId}";
        $ttl = config('serveravatar.cache.regions', 3600);

        return Cache::remember($cacheKey, $ttl, function () use ($providerId) {
            $uri = "/organizations/{$this->organizationId}/cloud-server-providers/{$providerId}/regions";
            return $this->request('GET', $uri);
        });
    }

    public function getHetznerSizes(int $providerId, string $region): array
    {
        $cacheKey = "serveravatar_hetzner_sizes_{$providerId}_{$region}";
        $ttl = config('serveravatar.cache.regions', 3600); // Using same TTL as regions

        return Cache::remember($cacheKey, $ttl, function () use ($providerId, $region) {
            $uri = "/organizations/{$this->organizationId}/cloud-server-providers/{$providerId}/sizes?region={$region}";
            return $this->request('GET', $uri);
        });
    }

    public function createServer(array $payload): array
    {
        $uri = "/organizations/{$this->organizationId}/servers";
        $response = $this->request('POST', $uri, ['json' => $payload]);
        
        // Log the actual response structure for debugging
        Log::info('ServerAvatar createServer response structure:', [
            'payload' => $payload,
            'response_keys' => array_keys($response),
            'response' => $response
        ]);
        
        // ServerAvatar API returns the server object directly in the response
        // Example response: {"message": "...", "server": {...}}
        if (isset($response['server'])) {
            // Validate that the server object contains the required 'id' field
            if (!isset($response['server']['id'])) {
                Log::error('ServerAvatar createServer response missing server.id field:', [
                    'response' => $response,
                    'payload' => $payload
                ]);
                throw new ServerException('ServerAvatar API response is missing required server.id field');
            }
            
            Log::info('ServerAvatar createServer successful:', [
                'server_id' => $response['server']['id'],
                'server_name' => $response['server']['name'] ?? 'unknown'
            ]);
            
            return $response;
        }
        
        // Fallback: if server is not wrapped, return the response as-is
        // But first validate it has the required structure
        if (!isset($response['id'])) {
            Log::error('ServerAvatar createServer response missing id field:', [
                'response' => $response,
                'payload' => $payload
            ]);
            throw new ServerException('ServerAvatar API response is missing required id field');
        }
        
        Log::info('ServerAvatar createServer fallback successful:', [
            'server_id' => $response['id']
        ]);
        
        return $response;
    }

    public function generateInstallCommand(array $payload): string
    {
        $uri = "/organizations/{$this->organizationId}/direct-installation/generate-command";
        $response = $this->request('POST', $uri, ['json' => $payload]);
        return $response['command'];
    }

    /**
     * Create server using direct installation API
     * Matches the exact format: curl --location 'https://api.serveravatar.com/organizations/2152/direct-installation/generate-command'
     */
    public function createServerDirectInstallation(string $name, string $webServer, string $databaseType, bool $nodejs, string $ip, string $rootPassword, int $sshPort = 22): array
    {
        $uri = "/organizations/{$this->organizationId}/direct-installation/generate-command";

        $payload = [
            'name' => $name,
            'web_server' => $webServer,
            'database_type' => $databaseType,
            'nodejs' => $nodejs ? 1 : 0,
            'root_password_available' => 1,
            'ip' => $ip,
            'ssh_port' => $sshPort,
            'root_password' => $rootPassword,
            'forceCleanup' => 1
        ];

        Log::info('ServerAvatar direct installation request', [
            'uri' => $uri,
            'payload' => $payload
        ]);

        $response = $this->request('POST', $uri, ['json' => $payload]);

        Log::info('ServerAvatar direct installation response', [
            'response' => $response
        ]);

        // Extract server_id from the API response structure
        // The API returns: {"server": {"id": 123, ...}, "message": "..."}
        $serverId = $response['server']['id'] ?? $response['response']['server']['id'] ?? $response['server_id'] ?? $response['id'] ?? null;

        if (! $serverId) {
            throw new ServerException('ServerAvatar direct installation response missing server_id. Response structure: ' . json_encode($response));
        }

        return [
            'success' => true,
            'server_id' => $serverId,
            'response' => $response
        ];
    }

    public function getServer(int $serverId): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}";
        return $this->request('GET', $uri);
    }

    public function getServerStatus(int $serverId): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}/status";
        $response = $this->request('GET', $uri);
        
        // Parse the complex API response structure
        // Expected structure: {"record": [...], "key": "...", "status": "...", "configurationInPercentage": ..., "server": {...}}
        
        $parsedResponse = [
            'key' => $response['key'] ?? '',
            'status' => $response['status'] ?? '',
            'configurationInPercentage' => $response['configurationInPercentage'] ?? 0,
            'label' => $response['label'] ?? '',
            'server' => $response['server'] ?? [],
            'record' => $response['record'] ?? [],
        ];
        
        return $parsedResponse;
    }

    public function pollServerStatus(int $serverId, int $maxWait = 1200): array
    {
        $startTime = time();
        $pollingInterval = config('serveravatar.timeout.polling_interval.server', 30); // Changed to 30 seconds as per API spec

        while (time() - $startTime < $maxWait) {
            $statusData = $this->getServerStatus($serverId);
            
            // Handle the new API response structure
            // Example response: {"key": "finalize", "status": "completed", "configurationInPercentage": 100, "server": {...}}
            
            // Extract progress information
            $currentKey = $statusData['key'] ?? '';
            $currentStatus = $statusData['status'] ?? '';
            $progressPercentage = $statusData['configurationInPercentage'] ?? 0;
            
            // Extract server information
            $serverState = $statusData['server'] ?? $statusData;

            // Check for completion: status is "completed" and configurationInPercentage is 100
            if ($currentStatus === 'completed' && $progressPercentage >= 100) {
                return [
                    'server' => $serverState,
                    'progress' => [
                        'key' => $currentKey,
                        'status' => $currentStatus,
                        'percentage' => $progressPercentage
                    ]
                ];
            }
            
            // Log progress for debugging
            Log::info("Server {$serverId} provisioning progress: {$currentKey} - {$currentStatus} - {$progressPercentage}%");

            sleep($pollingInterval);
        }

        throw new ServerException("Server polling timed out after {$maxWait} seconds for server ID: {$serverId}.");
    }

    public function createApplication(int $serverId, array $payload): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}/applications";
        
        // Log the application creation request
        Log::info("ServerAvatar createApplication request", [
            'server_id' => $serverId,
            'uri' => $uri,
            'payload' => $payload
        ]);
        
        $response = $this->request('POST', $uri, ['json' => $payload]);
        
        // Log the application creation response
        Log::info("ServerAvatar createApplication response", [
            'server_id' => $serverId,
            'response_keys' => array_keys($response),
            'response' => $response
        ]);
        
        return $response;
    }

    public function getApplication(int $serverId, int $appId): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}/applications/{$appId}";
        return $this->request('GET', $uri);
    }

    public function pollApplicationStatus(int $serverId, int $appId, int $maxWait = 600): array
    {
        $startTime = time();
        $pollingInterval = config('serveravatar.timeout.polling_interval.app', 10);

        while (time() - $startTime < $maxWait) {
            $application = $this->getApplication($serverId, $appId);
            if (($application['status'] ?? '') === 'active') {
                return $application;
            }
            sleep($pollingInterval);
        }

        throw new ServerException("Application polling timed out after {$maxWait} seconds for app ID: {$appId}.");
    }

    public function createDatabase(int $serverId, array $payload): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}/databases";
        return $this->request('POST', $uri, ['json' => $payload]);
    }

    public function createSystemUser(int $serverId, array $payload): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$serverId}/system-users";
        return $this->request('POST', $uri, ['json' => $payload]);
    }

    public function getWpLanguages(): array
    {
        $cacheKey = 'serveravatar_wp_languages';
        $ttl = config('serveravatar.cache.languages', 3600);

        return Cache::remember($cacheKey, $ttl, function () {
            try {
                $response = $this->request('GET', '/wp/languages');
                return collect($response['languages'])->pluck('english_name', 'language')->all();
            } catch (\Exception $e) {
                Log::error('Failed to fetch WordPress languages: ' . $e->getMessage());
                // Fallback to a minimal list in case of API failure
                return ['en_US' => 'English (United States)'];
            }
        });
    }

    public function getTimezones(): array
    {
        $cacheKey = 'serveravatar_timezones';
        $ttl = config('serveravatar.cache.timezones', 3600);

        // ServerAvatar doesn't have a dedicated timezone endpoint, so we use PHP's list.
        // For a real-world app, you might want to curate this list.
        return Cache::remember($cacheKey, $ttl, function () {
             $timezones = \DateTimeZone::listIdentifiers();
             return array_combine($timezones, $timezones);
        });
    }

    public function cloneSite(int $sourceServerId, array $payload): array
    {
        $uri = "/organizations/{$this->organizationId}/servers/{$sourceServerId}/site-migrations";
        
        // Log the clone site request with both server IDs
        $migrationServerId = $payload['migration_server_id'] ?? 'unknown';
        Log::info("ServerAvatar cloneSite request", [
            'source_server_id' => $sourceServerId,
            'migration_server_id' => $migrationServerId,
            'uri' => $uri,
            'payload' => $payload
        ]);
        
        $response = $this->request('POST', $uri, ['json' => $payload]);
        
        // Log the clone site response
        Log::info("ServerAvatar cloneSite response", [
            'source_server_id' => $sourceServerId,
            'migration_server_id' => $migrationServerId,
            'response_keys' => array_keys($response),
            'response' => $response
        ]);
        
        return $response;
    }
}
