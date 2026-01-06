<?php

namespace App\Filament\Resources\ProvisionedServers\Pages;

use App\Filament\Resources\ProvisionedServers\ProvisionedServerResource;
use App\Models\ProvisionedServer;
use App\Services\SshClientService;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;

class ServerDetails extends Page
{
    protected static string $resource = ProvisionedServerResource::class;
    protected string $view = 'filament.resources.provisioned-servers.pages.server-details';

    public ProvisionedServer $record;
    public array $serverDetails = [];
    public bool $isLoading = true;
    public string $error = '';

    public function mount(ProvisionedServer $record)
    {
        // Filament automatically injects the record from the route
        $this->record = $record->load('sshKey');
        $this->loadServerDetails();
    }

    public function loadServerDetails()
    {
        $this->isLoading = true;
        $this->error = '';

        try {
            // First, check if server has SSH key
            if (!$this->record->sshKey) {
                $this->error = 'No SSH key found for this server';
                Log::error("ServerDetails: No SSH key found", [
                    'server_id' => $this->record->id,
                    'server_name' => $this->record->name,
                    'ip_address' => $this->record->ip_address
                ]);
                $this->isLoading = false;
                return;
            }

            // Test connection first
            $sshClient = app(SshClientService::class);
            $connectionTest = $sshClient->testConnection($this->record);

            if (!$connectionTest['connected']) {
                $this->error = 'SSH connection failed: ' . ($connectionTest['error'] ?? 'Unknown error');
                Log::error("ServerDetails: SSH connection failed", [
                    'server_id' => $this->record->id,
                    'server_name' => $this->record->name,
                    'ip_address' => $this->record->ip_address,
                    'error' => $connectionTest['error'] ?? 'Unknown error'
                ]);
                $this->isLoading = false;
                return;
            }

            // If connection is successful, get server details
            $cacheKey = "server_details_{$this->record->id}";
            $cacheTime = 10; // Cache for 10 minutes

            $this->serverDetails = Cache::remember($cacheKey, now()->addMinutes($cacheTime), function () use ($sshClient) {
                return $sshClient->getServerDetails($this->record);
            });

            if (isset($this->serverDetails['error'])) {
                $this->error = $this->serverDetails['error'];
                Log::error("ServerDetails: Failed to get server details", [
                    'server_id' => $this->record->id,
                    'server_name' => $this->record->name,
                    'error' => $this->serverDetails['error']
                ]);
            } else {
                Log::info("ServerDetails: Successfully loaded server details", [
                    'server_id' => $this->record->id,
                    'server_name' => $this->record->name,
                    'details' => $this->serverDetails
                ]);
            }

        } catch (\Exception $e) {
            $this->error = 'Failed to load server details: ' . $e->getMessage();
            Log::error("ServerDetails: Exception occurred", [
                'server_id' => $this->record->id,
                'server_name' => $this->record->name,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        } finally {
            $this->isLoading = false;
        }
    }

    #[On('refreshDetails')]
    public function refreshDetails()
    {
        // Clear cache and reload
        $cacheKey = "server_details_{$this->record->id}";
        Cache::forget($cacheKey);
        $this->loadServerDetails();
    }

    public function getTitle(): string
    {
        return "Server Details: {$this->record->name}";
    }

    public function getBreadcrumb(): string
    {
        return "Server Details";
    }
}
