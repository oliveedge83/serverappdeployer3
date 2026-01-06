<div class="space-y-6">
    <!-- Status Header -->
    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between">
            <div class="flex-1">
                <h3 class="text-lg font-semibold text-gray-900 mb-2">Provisioning Status</h3>
                <p class="text-sm text-gray-600">{{ $currentStatus }}</p>
            </div>
            
            @if($isComplete)
                <div class="flex items-center space-x-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                        Complete
                    </span>
                </div>
            @elseif($hasError)
                <div class="flex items-center space-x-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                        Failed
                    </span>
                </div>
            @else
                <div class="flex items-center space-x-2">
                    <div class="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>
                    <span class="text-sm text-gray-500">Updating...</span>
                </div>
            @endif
        </div>

        <!-- Progress Bar -->
        <div class="mt-4">
            <div class="flex justify-between text-sm text-gray-600 mb-2">
                <span>Progress</span>
                <span>{{ $progressPercentage }}%</span>
            </div>
            <div class="w-full bg-gray-200 rounded-full h-6">
                <div 
                    class="h-6 rounded-full transition-all duration-500 ease-in-out flex items-center justify-end pr-3 text-xs font-semibold text-white shadow-md"
                    style="width: {{ $progressPercentage }}%; background: linear-gradient(90deg, #3b82f6, #22c55e); box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);"
                >
                    @if($progressPercentage > 0)
                        <span class="text-white font-medium">{{ $progressPercentage }}%</span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Current Stage Details -->
        @if(!empty($progress))
            <div class="mt-4 grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
                <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-3 rounded-lg border border-blue-200">
                    <span class="text-blue-600 font-medium">Current Stage</span>
                    <p class="font-semibold mt-1 text-blue-900">{{ $progress['key'] ?? 'Unknown' }}</p>
                </div>
                <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-3 rounded-lg border border-blue-200">
                    <span class="text-blue-600 font-medium">Status</span>
                    <p class="font-semibold mt-1">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium 
                            {{ $progress['status'] === 'completed' ? 'bg-green-100 text-green-800' : 
                               ($progress['status'] === 'installing' ? 'bg-blue-100 text-blue-800' : 
                               'bg-yellow-100 text-yellow-800') }}">
                            {{ ucfirst($progress['status'] ?? 'Unknown') }}
                        </span>
                    </p>
                </div>
                <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-3 rounded-lg border border-blue-200">
                    <span class="text-blue-600 font-medium">Progress</span>
                    <p class="font-semibold mt-1 text-blue-900">{{ $progress['percentage'] ?? 0 }}%</p>
                </div>
                <div class="bg-gradient-to-r from-blue-50 to-blue-100 p-3 rounded-lg border border-blue-200">
                    <span class="text-blue-600 font-medium">Label</span>
                    <p class="font-semibold mt-1 text-blue-900">{{ $progress['label'] ?? 'Unknown' }}</p>
                </div>
            </div>
        @endif

        <!-- Stage History -->
        @if(!empty($stageHistory) && count($stageHistory) > 0)
            <div class="mt-6">
                <h4 class="text-sm font-medium text-gray-900 mb-3">Stage History</h4>
                <div class="space-y-2">
                    @foreach($stageHistory as $stage)
                        <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg border-l-4 
                            {{ $stage['status'] === 'completed' ? 'border-green-500 bg-green-50' : 
                               ($stage['status'] === 'installing' ? 'border-blue-500 bg-blue-50' : 
                               'border-yellow-500 bg-yellow-50') }}">
                            <div class="flex items-center space-x-3">
                                <div class="flex-shrink-0">
                                    @if($stage['status'] === 'completed')
                                        <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                    @elseif($stage['status'] === 'installing')
                                        <svg class="w-5 h-5 text-blue-500 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                        </svg>
                                    @else
                                        <svg class="w-5 h-5 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    @endif
                                </div>
                                <div>
                                    <p class="font-medium text-gray-900">{{ $stage['label'] ?? $stage['key'] ?? 'Unknown' }}</p>
                                    <p class="text-sm text-gray-600">{{ ucfirst($stage['status'] ?? 'Unknown') }}</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-sm font-medium text-gray-500">{{ $stage['percentage'] ?? 0 }}%</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Error Message -->
        @if($hasError && $errorMessage)
            <div class="mt-4 p-4 bg-red-50 border border-red-200 rounded-lg">
                <h4 class="text-sm font-medium text-red-800 mb-2">Error Details</h4>
                <p class="text-sm text-red-700">{{ $errorMessage }}</p>
            </div>
        @endif
    </div>

    <!-- Server Information -->
    @if($request->server_id)
        <div class="bg-white rounded-lg shadow p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Server Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <span class="text-sm text-gray-500">Server ID</span>
                    <p class="font-medium mt-1">{{ $request->server_id }}</p>
                </div>
                <div>
                    <span class="text-sm text-gray-500">Provider</span>
                    <p class="font-medium mt-1">{{ ucfirst($request->provider_type) }}</p>
                </div>
                <div>
                    <span class="text-sm text-gray-500">Domain</span>
                    <p class="font-medium mt-1">{{ $request->applicationConfig?->domain ?? 'Not set' }}</p>
                </div>
                <div>
                    <span class="text-sm text-gray-500">Framework</span>
                    <p class="font-medium mt-1">{{ $request->applicationConfig?->framework ?? 'Not set' }}</p>
                </div>
            </div>
        </div>
    @endif

    <!-- Instructions -->
    <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4">
        <h4 class="text-sm font-medium text-blue-900 mb-2">What's Happening?</h4>
        <p class="text-sm text-blue-800">
            The system is automatically polling the ServerAvatar API every 45 seconds to check the provisioning progress. 
            When the server is ready (100% complete), the application deployment will begin automatically.
        </p>
        <div class="mt-2 text-xs text-blue-600">
            <span class="font-medium">Next update in:</span> {{ round($pollingInterval / 1000) }} seconds
        </div>
    </div>
</div>

@script
<script>
    // Auto-refresh every 45 seconds
    setInterval(() => {
        $wire.refresh();
    }, {{ $pollingInterval }});
    
    // Add smooth animation classes for better visual feedback
    document.addEventListener('DOMContentLoaded', function() {
        const progressBars = document.querySelectorAll('.transition-all');
        progressBars.forEach(bar => {
            bar.style.transition = 'width 0.5s ease-in-out, background-color 0.3s ease';
        });
    });
</script>
@endscript
