<?php

namespace App\Livewire;

use App\Models\ProvisioningRequest;
use App\Services\ServerAvatarService;
use Livewire\Component;
use Illuminate\Support\Facades\Log;

class ProvisioningStatusTracker extends Component
{
    public ProvisioningRequest $request;
    public array $progress = [];
    public string $currentStatus = '';
    public int $progressPercentage = 0;
    public bool $isComplete = false;
    public bool $hasError = false;
    public string $errorMessage = '';
    public int $pollingInterval = 45000; // 45 seconds in milliseconds as per API spec
    public array $stageHistory = [];

    protected $listeners = ['refreshStatus' => 'refresh'];

    public function mount(ProvisioningRequest $request)
    {
        $this->request = $request;
        $this->updateProgress();
    }

    public function refresh()
    {
        $this->updateProgress();
    }

    public function updateProgress()
    {
        try {
            if ($this->request->isComplete()) {
                $this->isComplete = true;
                $this->currentStatus = 'Provisioning Complete';
                $this->progressPercentage = 100;
                return;
            }

            if ($this->request->isFailed()) {
                $this->hasError = true;
                $this->currentStatus = 'Provisioning Failed';
                $this->errorMessage = $this->request->error_message;
                return;
            }

            // Get server status from ServerAvatar API
            if ($this->request->server_id) {
                $serverAvatarService = app(ServerAvatarService::class);
                $statusData = $serverAvatarService->getServerStatus($this->request->server_id);
                
                // Parse the progress information
                $this->currentStatus = $statusData['label'] ?? $statusData['key'] ?? 'Unknown';
                $this->progressPercentage = $statusData['configurationInPercentage'] ?? 0;
                
                // Check if complete
                if (($statusData['status'] ?? '') === 'completed' && $this->progressPercentage >= 100) {
                    $this->isComplete = true;
                    $this->currentStatus = 'Server Ready - Deploying Application';
                }
                
                // Store progress details
                $this->progress = [
                    'key' => $statusData['key'] ?? '',
                    'status' => $statusData['status'] ?? '',
                    'percentage' => $this->progressPercentage,
                    'label' => $this->currentStatus,
                ];
                
                // Update stage history from record array
                if (isset($statusData['record']) && is_array($statusData['record'])) {
                    $this->stageHistory = $statusData['record'];
                }
            } else {
                $this->currentStatus = 'Waiting for server creation';
                $this->progressPercentage = 0;
            }

        } catch (\Exception $e) {
            Log::error('Failed to update provisioning status: ' . $e->getMessage());
            $this->hasError = true;
            $this->errorMessage = 'Failed to fetch status: ' . $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.provisioning-status-tracker');
    }
}
