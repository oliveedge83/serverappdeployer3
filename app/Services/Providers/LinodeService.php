<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LinodeService implements CloudProviderInterface
{
    protected $apiKey;
    protected $baseUrl = 'https://api.linode.com/v4';

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
        Log::info('Linode Service: Initialized', ['api_key_length' => strlen($apiKey)]);
    }

    public function validateCredentials(): array
    {
        Log::info('Linode Validation: Starting credential validation');
        Log::info('Linode Validation: API Key length: ' . strlen($this->apiKey));
        Log::info('Linode Validation: URL: ' . $this->baseUrl . '/profile');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/profile');
            
            Log::info('Linode Validation: Response status', [
                'status_code' => $response->status(),
                'successful' => $response->successful(),
                'failed' => $response->failed(),
            ]);
            
            if ($response->failed()) {
                Log::error('Linode Validation: Failed response', [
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
            
            Log::info('Linode Validation: Result', $result);
            
            return $result;
            
        } catch (\Exception $e) {
            Log::error('Linode Validation: Exception caught', [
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
        Log::info('Linode: Getting regions');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/regions');
            
            Log::info('Linode Regions: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $regions = collect($response->json('data'))
                    ->map(fn($region) => [
                        'id' => $region['id'],
                        'label' => $region['label'],
                        'country' => $region['country']
                    ])
                    ->toArray();
                
                Log::info('Linode Regions: Success', ['count' => count($regions)]);
                return $regions;
            }
            
            Log::error('Linode Regions: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Linode Regions: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function getPlans(string $region = null): array
    {
        Log::info('Linode: Getting plans', ['region' => $region]);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/linode/types');
            
            Log::info('Linode Plans: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $plans = collect($response->json('data'))
                    ->map(fn($plan) => [
                        'id' => $plan['id'],
                        'label' => $plan['label'],
                        'memory' => $plan['memory'],
                        'disk' => $plan['disk'],
                        'vcpus' => $plan['vcpus'],
                        'price' => $plan['price']['hourly'] ?? 0
                    ])
                    ->toArray();
                
                Log::info('Linode Plans: Success', ['count' => count($plans)]);
                return $plans;
            }
            
            Log::error('Linode Plans: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Linode Plans: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function getImages(): array
    {
        Log::info('Linode: Getting images');
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . '/images');
            
            Log::info('Linode Images: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            if ($response->successful()) {
                $images = collect($response->json('data'))
                    ->where('is_public', true)
                    ->map(fn($image) => [
                        'id' => $image['id'],
                        'label' => $image['label'],
                        'vendor' => $image['vendor'] ?? 'Custom'
                    ])
                    ->toArray();
                
                Log::info('Linode Images: Success', ['count' => count($images)]);
                return $images;
            }
            
            Log::error('Linode Images: Failed', ['body' => $response->body()]);
            return [];
            
        } catch (\Exception $e) {
            Log::error('Linode Images: Exception', ['message' => $e->getMessage()]);
            return [];
        }
    }

    public function createServer(array $config): array
    {
        Log::info('Linode: Creating server', [
            'config' => $config,
            'api_key_present' => !empty($this->apiKey),
        ]);
        
        $payload = [
            'type' => $config['plan_slug'],
            'region' => $config['region'],
            'image' => $config['image'],
            'label' => $config['server_name'],
            'root_pass' => $config['root_password'],
            'authorized_keys' => $config['ssh_keys'] ?? [],
            'booted' => true
        ];
        
        Log::info('Linode Create: Payload', $payload);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->post($this->baseUrl . '/linode/instances', $payload);
            
            Log::info('Linode Create: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
                'body' => $response->body(),
            ]);
            
            $result = [
                'success' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
            Log::info('Linode Create: Result', $result);
            
            return $result;
            
        } catch (\Exception $e) {
            Log::error('Linode Create: Exception', [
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
        Log::info('Linode: Getting server', ['server_id' => $serverId]);
        
        try {
            $response = Http::withToken($this->apiKey)
                ->get($this->baseUrl . "/linode/instances/{$serverId}");
            
            Log::info('Linode Get Server: Response', [
                'status' => $response->status(),
                'successful' => $response->successful(),
            ]);
            
            return [
                'success' => $response->successful(),
                'response' => $response->json(),
                'error' => $response->failed() ? $response->body() : null
            ];
            
        } catch (\Exception $e) {
            Log::error('Linode Get Server: Exception', ['message' => $e->getMessage()]);
            return [
                'success' => false,
                'response' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    public function resetPassword(string $serverId): array
    {
        Log::info('Linode: Reset password called (not needed)', ['server_id' => $serverId]);
        
        // Linode doesn't need password reset since user provides it
        return [
            'success' => false, 
            'message' => 'Password reset not needed for Linode'
        ];
    }
}