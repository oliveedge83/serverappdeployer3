<?php

namespace App\Livewire;

use App\Models\ProvisioningRequest;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ProvisioningProgressModal extends Component
{
    public ?string $recordId = null;
    public ?string $recordUrl = null;
    public bool $showModal = false;
    public array $progressSteps = [];
    public string $currentStep = 'pending';
    public int $progressPercentage = 0;
    public bool $isCompleted = false;
    public bool $hasError = false;
    public string $errorMessage = '';

    protected $listeners = ['showProvisioningProgress' => 'showModal'];

    public function mount(): void
    {
        // Initialize progress steps
        $this->progressSteps = [
            'pending' => ['label' => 'Preparing', 'status' => 'pending', 'percentage' => 0],
            'ssh_key_generating' => ['label' => 'Generating SSH Key', 'status' => 'pending', 'percentage' => 5],
            'server_creating' => ['label' => 'Creating Server', 'status' => 'pending', 'percentage' => 10],
            'server_ready' => ['label' => 'Server Ready', 'status' => 'pending', 'percentage' => 20],
            'app_deploying' => ['label' => 'Deploying Application', 'status' => 'pending', 'percentage' => 50],
            'completed' => ['label' => 'Completed', 'status' => 'pending', 'percentage' => 100],
        ];
    }

    public function showModal(array $data): void
    {
        $this->recordId = $data['recordId'] ?? null;
        $this->recordUrl = $data['recordUrl'] ?? null;
        $this->showModal = true;
        
        // Start polling for progress
        $this->pollProgress();
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetProgress();
    }

    public function pollProgress(): void
    {
        if (!$this->recordId) {
            return;
        }

        try {
            $request = ProvisioningRequest::find($this->recordId);
            
            if ($request) {
                $this->updateProgress($request->status);
                
                // If not completed or failed, continue polling
                if (!$this->isCompleted && !$this->hasError) {
                    $this->dispatchBrowserEvent('pollProgress');
                }
            }
        } catch (\Exception $e) {
            $this->hasError = true;
            $this->errorMessage = 'Failed to load provisioning status';
        }
    }

    private function updateProgress(string $status): void
    {
        $this->currentStep = $status;
        
        // Update progress steps
        foreach ($this->progressSteps as $step => $data) {
            if ($step === $status) {
                $this->progressSteps[$step]['status'] = 'active';
                $this->progressPercentage = $data['percentage'];
            } elseif (array_key_exists($step, $this->progressSteps) && 
                     array_search($step, array_keys($this->progressSteps)) < array_search($status, array_keys($this->progressSteps))) {
                $this->progressSteps[$step]['status'] = 'completed';
            } else {
                $this->progressSteps[$step]['status'] = 'pending';
            }
        }

        // Check completion
        if ($status === 'completed') {
            $this->isCompleted = true;
            $this->progressPercentage = 100;
        } elseif ($status === 'failed') {
            $this->hasError = true;
            $this->errorMessage = 'Provisioning failed. Please check the details and try again.';
        }
    }

    private function resetProgress(): void
    {
        $this->recordId = null;
        $this->recordUrl = null;
        $this->currentStep = 'pending';
        $this->progressPercentage = 0;
        $this->isCompleted = false;
        $this->hasError = false;
        $this->errorMessage = '';
        
        foreach ($this->progressSteps as $step => $data) {
            $this->progressSteps[$step]['status'] = 'pending';
        }
    }

    public function render(): View
    {
        return view('livewire.provisioning-progress-modal');
    }
}
