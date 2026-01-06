<?php

namespace App\Services;

use App\Services\Providers\{LinodeService, HetznerService};
use App\Models\ServerProvider;
use Illuminate\Support\Facades\Log;

class CloudProviderFactory
{
    public static function make(ServerProvider $provider)
    {
        Log::info('CloudProviderFactory: Creating provider service', [
            'provider_id' => $provider->id,
            'provider_type' => $provider->provider,
            'user_id' => $provider->user_id,
            'api_key_present' => !empty($provider->api_key),
            'api_key_length' => strlen($provider->api_key ?? ''),
        ]);
        
        try {
            // Use the decrypted attribute from the model
            $apiKey = $provider->decrypted_api_key;
            
            Log::info('CloudProviderFactory: API key decrypted successfully', [
                'provider_id' => $provider->id,
                'decrypted_key_length' => strlen($apiKey),
            ]);
            
            $service = match($provider->provider) {
                'linode' => new LinodeService($apiKey),
                'hetzner' => new HetznerService($apiKey),
                default => throw new \InvalidArgumentException("Unsupported provider: {$provider->provider}")
            };
            
            Log::info('CloudProviderFactory: Service created successfully', [
                'provider_id' => $provider->id,
                'service_class' => get_class($service),
            ]);
            
            return $service;
            
        } catch (\Exception $e) {
            Log::error('CloudProviderFactory: Failed to create service', [
                'provider_id' => $provider->id,
                'provider_type' => $provider->provider,
                'error_message' => $e->getMessage(),
                'error_class' => get_class($e),
            ]);
            
            throw $e;
        }
    }
}