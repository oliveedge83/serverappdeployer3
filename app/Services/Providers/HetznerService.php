<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HetznerService implements CloudProviderInterface
{
    protected $apiKey;
    protected $baseUrl = 'https://api.hetzner.cloud/v1';

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    public function validateCredentials(): array
    {
        Log::info('Hetzner Validation: Starting credential validation');
        Log::info('Hetzner Validation: API Key length: ' . strlen($this->apiKey));
        Log::info('Hetzner Validation: URL: ' . $this->baseUrl . '/servers');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/servers');
            
            Log::info('Hetzner Validation: Response status', [
                'status_code' => $response->status(),
                'successful' => $response->successful(),
                'failed' => $response->failed(),
            ]);
            
            if ($response->failed()) {
                Log::error('Hetzner Validation: Failed response', [
                    'body' => $response->body(),
                    'headers' => $response->headers(),
                    'status' => $response->status(),
                ]);
            }
            
            $result = [
                'valid' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
            Log::info('Hetzner Validation: Result', $result);
            
            return $result;
            
        } catch (\Exception $e) {
            Log::error('Hetzner Validation: Exception caught', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return [
                'valid' => false,
                'response' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    public function getRegions(): array
    {
        Log::info('Hetzner: Getting regions');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/locations');
            
            Log::info('Hetzner Regions: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $regions = collect($response->json('locations'))
                    ->map(fn($location) => [
                        'id' => $location['name'],
                        'label' => $location['description'],
                        'country' => $location['country']
                    ])
                    ->toArray();
                
                Log::info('Hetzner Regions: Success', ['count' => count($regions)]);
                return $regions;
            }
            
            Log::error('Hetzner Regions: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Hetzner Regions: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function getPlans(string $region = null): array
    {
        Log::info('Hetzner: Getting plans', ['region' => $region]);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/server_types');
            
            Log::info('Hetzner Plans: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $plans = collect($response->json('server_types'))
                    ->map(fn($type) => [
                        'id' => $type['name'],
                        'label' => $type['description'],
                        'memory' => $type['memory'],
                        'disk' => $type['disk'],
                        'vcpus' => $type['cores'],
                        'price' => $type['prices'][0]['price_hourly']['gross'] ?? 0
                    ])
                    ->toArray();
                
                Log::info('Hetzner Plans: Success', ['count' => count($plans)]);
                return $plans;
            }
            
            Log::error('Hetzner Plans: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Hetzner Plans: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function getImages(): array
    {
        Log::info('Hetzner: Getting images');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/images?type=system');
            
            Log::info('Hetzner Images: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $images = collect($response->json('images'))
                    ->map(fn($image) => [
                        'id' => $image['name'],
                        'label' => $image['description'],
                        'vendor' => $image['os_flavor']
                    ])
                    ->toArray();
                
                Log::info('Hetzner Images: Success', ['count' => count($images)]);
                return $images;
            }
            
            Log::error('Hetzner Images: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Hetzner Images: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function createServer(array $config): array
    {
        Log::info('Hetzner: Creating server', [
            'config' => $config,
            'api_key_present' => !empty($this->apiKey),
        ]);
        
        $payload = [
            'name' => $config['server_name'],
            'location' => $config['region'],
            'server_type' => $config['plan_slug'],
            'image' => $config['image'],
            'start_after_create' => true,
            'ssh_keys' => $config['ssh_keys'] ?? [],
            'automount' => false,
            'public_net' => [
                'enable_ipv4' => true,
                'enable_ipv6' => false,
                'ipv4' => null,
                'ipv6' => null
            ]
        ];
        
        Log::info('Hetzner Create: Payload', $payload);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->post($this->baseUrl . '/servers', $payload);
            
            Log::info('Hetzner Create: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
                'body' => $response->body(),
            ]);
            
            $result = [
                'success' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
            Log::info('Hetzner Create: Result', $result);
            
            return $result;
            
        } catch (\Exception $e) {
            Log::error('Hetzner Create: Exception', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return [
                'success' => false,
                'response' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    public function getServer(string $serverId): array
    {
        Log::info('Hetzner: Getting server', ['server_id' => $serverId]);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . "/servers/{$serverId}");
            
            Log::info('Hetzner Get Server: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            return [
                'success' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
        } catch (\Exception $e) {
            Log::error('Hetzner Get Server: Exception', ['message' => $e->getMessage()]);
            return [
                'success' => false,
                'response' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    public function resetPassword(string $serverId): array
    {
        Log::info('Hetzner: Resetting password', ['server_id' => $serverId]);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->post($this->baseUrl . "/servers/{$serverId}/actions/reset_password", []);
            
            Log::info('Hetzner Reset Password: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
                'body' => $response->body(),
            ]);
            
            return [
                'success' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
        } catch (\Exception $e) {
            Log::error('Hetzner Reset Password: Exception', ['message' => $e->getMessage()]);
            return [
                'success' => false,
                'response' => null,
                'error' => $e->getMessage()
            ];
        }
    }
}