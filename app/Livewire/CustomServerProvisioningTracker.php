<?php

namespace App\Livewire;

use App\Models\MyCustomServerProvisioning;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

class CustomServerProvisioningTracker extends Component
{
    public ?int $provisioningId = null;
    public ?MyCustomServerProvisioning $provisioning = null;
    public int $refreshInterval = 5; // seconds
    
    protected $listeners = [
        'refreshStatus' => 'loadProvisioning'
    ];

    public function mount(?int $provisioningId = null): void
    {
        $this->provisioningId = $provisioningId;
        $this->loadProvisioning();
    }

    public function loadProvisioning(): void
    {
        if ($this->provisioningId) {
            $this->provisioning = MyCustomServerProvisioning::find($this->provisioningId);
        }
    }

    public function getIsCompletedProperty(): bool
    {
        return $this->provisioning?->status === 'completed';
    }

    public function getIsFailedProperty(): bool
    {
        return $this->provisioning?->status === 'failed';
    }

    public function getIsProcessingProperty(): bool
    {
        return in_array($this->provisioning?->status, [
            'generating_ssh_keys',
            'connecting_to_server', 
            'installing_serveravatar',
            'serveravatar_installed',
            'installing_application'
        ]);
    }

    public function getProgressPercentageProperty(): int
    {
        return match ($this->provisioning?->status) {
            'generating_ssh_keys' => 20,
            'connecting_to_server' => 40,
            'installing_serveravatar' => 60,
            'serveravatar_installed' => 80,
            'installing_application' => 90,
            'completed' => 100,
            'failed' => 0,
            default => 10,
        };
    }

    public function getCurrentStepProperty(): string
    {
        return match ($this->provisioning?->status) {
            'generating_ssh_keys' => 'Generating SSH key pair...',
            'connecting_to_server' => 'Connecting to server...',
            'installing_serveravatar' => 'Installing ServerAvatar...',
            'serveravatar_installed' => 'ServerAvatar installed!',
            'installing_application' => 'Installing application...',
            'completed' => 'Provisioning completed successfully!',
            'failed' => 'Provisioning failed',
            default => 'Initializing...',
        };
    }

    public function getStatusLogProperty(): array
    {
        return $this->provisioning?->status_log ?? [];
    }

    #[On('echo:custom-provisioning.{provisioningId},ProvisioningUpdated')]
    public function refreshFromBroadcast(): void
    {
        $this->loadProvisioning();
        $this->dispatch('$refresh');
    }

    public function render()
    {
        return view('livewire.custom-server-provisioning-tracker');
    }
}
