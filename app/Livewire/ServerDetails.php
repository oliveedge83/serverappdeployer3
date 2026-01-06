<?php

namespace App\Livewire;

use App\Models\ProvisionedServer;
use App\Services\SshClientService;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

class ServerDetails extends Component
{
    public ProvisionedServer $server;
    public array $serverDetails = [];
    public bool $isLoading = true;
    public string $error = '';

    public function mount(ProvisionedServer $server)
    {
        $this->server = $server;
        $this->loadServerDetails();
    }

    public function loadServerDetails()
    {
        $this->isLoading = true;
        $this->error = '';

        try {
            $cacheKey = "server_details_{$this->server->id}";
            $cacheTime = 10; // Cache for 10 minutes

            $this->serverDetails = Cache::remember($cacheKey, now()->addMinutes($cacheTime), function () {
                $sshClient = app(SshClientService::class);
                return $sshClient->getServerDetails($this->server);
            });

            if (isset($this->serverDetails['error'])) {
                $this->error = $this->serverDetails['error'];
            }
        } catch (\Exception $e) {
            $this->error = 'Failed to load server details: ' . $e->getMessage();
        } finally {
            $this->isLoading = false;
        }
    }

    public function refreshDetails()
    {
        // Clear cache and reload
        $cacheKey = "server_details_{$this->server->id}";
        Cache::forget($cacheKey);
        $this->loadServerDetails();
    }

    public function render()
    {
        return view('livewire.server-details', [
            'server' => $this->server,
            'details' => $this->serverDetails,
        ]);
    }
}
