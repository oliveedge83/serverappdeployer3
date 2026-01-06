<div
    x-data="{
        isCompleted: @js($this->isCompleted),
        isFailed: @js($this->isFailed),
        isProcessing: @js($this->isProcessing),
        progressPercentage: @js($this->progressPercentage),
        currentStep: @js($this->currentStep),
        statusLog: @js($this->statusLog),
        refreshInterval: {{ $refreshInterval }}
    }"
    x-init="
        setInterval(() => {
            if (isProcessing) {
                $wire.loadProvisioning()
            }
        }, refreshInterval * 1000)
    "
    class="space-y-6"
>
    <!-- Status Header -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                Server Provisioning Status
            </h3>
            <div class="flex items-center space-x-2">
                @if($this->isProcessing)
                    <div class="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>
                    <span class="text-sm text-blue-600">Processing</span>
                @elseif($this->isCompleted)
                    <svg class="w-4 h-4 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="text-sm text-green-600">Completed</span>
                @elseif($this->isFailed)
                    <svg class="w-4 h-4 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="text-sm text-red-600">Failed</span>
                @else
                    <span class="text-sm text-gray-600">Pending</span>
                @endif
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="mb-4">
            <div class="flex justify-between text-sm text-gray-600 mb-1">
                <span x-text="currentStep"></span>
                <span x-text="progressPercentage + '%'"></span>
            </div>
            <div class="w-full bg-gray-200 rounded-full h-2">
                <div 
                    class="bg-blue-600 h-2 rounded-full transition-all duration-500"
                    :style="`width: ${progressPercentage}%`"
                ></div>
            </div>
        </div>

        @if($this->isFailed && $this->provisioning?->failure_reason)
            <div class="bg-red-50 border border-red-200 rounded-md p-3">
                <div class="flex">
                    <svg class="w-5 h-5 text-red-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                    <div>
                        <h4 class="text-sm font-medium text-red-800">Error Details</h4>
                        <p class="text-sm text-red-700 mt-1">{{ $this->provisioning?->failure_reason }}</p>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <!-- Status Log -->
    @if($this->statusLog)
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">
                Progress Log
            </h4>
            <div class="space-y-2">
                @foreach($this->statusLog as $log)
                    <div class="flex items-start space-x-3 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                        <div class="flex-shrink-0 mt-0.5">
                            @if($loop->last)
                                <div class="animate-spin rounded-full h-3 w-3 border-b-2 border-blue-600"></div>
                            @else
                                <div class="w-2 h-2 bg-green-500 rounded-full"></div>
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-900 dark:text-white">
                                {{ $log['status'] ?? 'Unknown' }}
                            </p>
                            @if($log['message'])
                                <p class="text-sm text-gray-600 dark:text-gray-300">
                                    {{ $log['message'] }}
                                </p>
                            @endif
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                {{ \Carbon\Carbon::parse($log['timestamp'])->format('H:i:s') }}
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Server Details -->
    @if($this->provisioning)
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h4 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">
                Server Configuration
            </h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Server Name</dt>
                    <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ $this->provisioning->server_name }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">IP Address</dt>
                    <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ $this->provisioning->server_ip }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Web Server</dt>
                    <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ ucfirst($this->provisioning->web_server) }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Database</dt>
                    <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ ucfirst($this->provisioning->database_type) }}</dd>
                </div>
                @if($this->provisioning->application)
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Application</dt>
                        <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ ucfirst($this->provisioning->application) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Domain</dt>
                        <dd class="mt-1 text-sm text-gray-900 dark:text-white">{{ $this->provisioning->domain }}</dd>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- Auto-refresh Notice -->
    @if($this->isProcessing)
        <div class="bg-blue-50 border border-blue-200 rounded-md p-3">
            <div class="flex">
                <svg class="w-5 h-5 text-blue-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                </svg>
                <div>
                    <h4 class="text-sm font-medium text-blue-800">Auto-refreshing</h4>
                    <p class="text-sm text-blue-700 mt-1">
                        This page will automatically refresh every {{ $refreshInterval }} seconds to show the latest status.
                    </p>
                </div>
            </div>
        </div>
    @endif
</div>
