<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Header -->
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Server Details</h1>
                <p class="mt-2 text-sm text-gray-600">
                    {{ $server->name }} • {{ $server->provider }} • {{ $server->ip_address }}
                </p>
            </div>
            <div class="flex items-center space-x-4">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800">
                    <svg class="w-2 h-2 fill-current mr-2" viewBox="0 0 8 8">
                        <circle cx="4" cy="4" r="4"/>
                    </svg>
                    Connected
                </span>
                <button 
                    wire:click="refreshDetails"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500"
                >
                    <svg wire:loading class="animate-spin -ml-1 mr-3 h-5 w-5 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    Refresh
                </button>
            </div>
        </div>
    </div>

    <!-- Error Message -->
    @if($error)
        <div class="mb-6 bg-red-50 border border-red-200 rounded-md p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                    </svg>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-red-800">
                        Unable to load server details
                    </h3>
                    <div class="mt-2 text-sm text-red-700">
                        <p>{{ $error }}</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Loading State -->
    @if($isLoading)
        <div class="animate-pulse">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                @for($i = 0; $i < 4; $i++)
                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="p-5">
                            <div class="h-4 bg-gray-200 rounded w-3/4 mb-4"></div>
                            <div class="h-8 bg-gray-200 rounded w-1/2"></div>
                        </div>
                    </div>
                @endfor
            </div>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @for($i = 0; $i < 2; $i++)
                    <div class="bg-white overflow-hidden shadow rounded-lg">
                        <div class="px-4 py-5 sm:p-6">
                            <div class="h-4 bg-gray-200 rounded w-1/4 mb-4"></div>
                            <div class="space-y-3">
                                @for($j = 0; $j < 4; $j++)
                                    <div class="h-3 bg-gray-200 rounded w-full"></div>
                                @endfor
                            </div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>
    @else
        <!-- Server Information Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Memory Information -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">
                                    Memory
                                </dt>
                                <dd class="text-lg font-medium text-gray-900">
                                    {{ $details['memory']['total'] ?? 'N/A' }}
                                </dd>
                            </dl>
                        </div>
                    </div>
                    @if(isset($details['memory']))
                        <div class="mt-4 text-sm text-gray-600">
                            <div>Used: {{ $details['memory']['used'] ?? 'N/A' }}</div>
                            <div>Available: {{ $details['memory']['available'] ?? 'N/A' }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Disk Information -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">
                                    Disk Space
                                </dt>
                                <dd class="text-lg font-medium text-gray-900">
                                    {{ $details['disk']['total'] ?? 'N/A' }}
                                </dd>
                            </dl>
                        </div>
                    </div>
                    @if(isset($details['disk']))
                        <div class="mt-4 text-sm text-gray-600">
                            <div>Used: {{ $details['disk']['used'] ?? 'N/A' }}</div>
                            <div>Available: {{ $details['disk']['available'] ?? 'N/A' }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- CPU Information -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">
                                    CPU Cores
                                </dt>
                                <dd class="text-lg font-medium text-gray-900">
                                    {{ $details['cpu']['cores'] ?? 'N/A' }}
                                </dd>
                            </dl>
                        </div>
                    </div>
                    @if(isset($details['cpu']['model']))
                        <div class="mt-4 text-sm text-gray-600 truncate">
                            {{ $details['cpu']['model'] }}
                        </div>
                    @endif
                </div>
            </div>

            <!-- System Information -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-purple-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">
                                    System
                                </dt>
                                <dd class="text-lg font-medium text-gray-900">
                                    {{ $details['system']['os'] ?? 'N/A' }}
                                </dd>
                            </dl>
                        </div>
                    </div>
                    @if(isset($details['system']))
                        <div class="mt-4 text-sm text-gray-600">
                            <div>{{ $details['system']['kernel'] ?? 'N/A' }}</div>
                            <div>{{ $details['system']['architecture'] ?? 'N/A' }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Additional Details -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Network Information -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="px-4 py-5 sm:p-6">
                    <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">
                        Network Information
                    </h3>
                    @if(isset($details['network']))
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Gateway:</span>
                                <span class="text-sm font-medium">{{ $details['network']['gateway'] ?? 'N/A' }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Interface:</span>
                                <span class="text-sm font-medium">{{ $details['network']['interface'] ?? 'N/A' }}</span>
                            </div>
                        </div>
                    @else
                        <p class="text-sm text-gray-500">Network information not available</p>
                    @endif
                </div>
            </div>

            <!-- Server Summary -->
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="px-4 py-5 sm:p-6">
                    <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">
                        Server Summary
                    </h3>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">Server Name:</span>
                            <span class="text-sm font-medium">{{ $server->name }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">IP Address:</span>
                            <span class="text-sm font-medium">{{ $server->ip_address }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">Provider:</span>
                            <span class="text-sm font-medium">{{ ucfirst($server->provider) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">Web Server:</span>
                            <span class="text-sm font-medium">{{ ucfirst($server->web_server) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">Database:</span>
                            <span class="text-sm font-medium">{{ ucfirst($server->database_type) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-sm text-gray-600">Created:</span>
                            <span class="text-sm font-medium">{{ $server->created_at->format('M d, Y H:i') }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
