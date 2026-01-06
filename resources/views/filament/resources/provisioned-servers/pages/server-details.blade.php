<x-filament::page>
    <div class="fi-page-content-ctn">
        <!-- Header -->
        <div class="mb-6">
            <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                <div>
                    <h1 class="fi-page-heading text-2xl font-bold text-gray-900">Server Details</h1>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ $record->name }} • {{ $record->provider }} • {{ $record->ip_address }}
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="fi-badge inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                        <x-filament::icon icon="heroicon-o-check-circle" class="w-3.5 h-3.5 mr-1" />
                        Connected
                    </span>
                    <x-filament::button
                        wire:click="refreshDetails"
                        wire:loading.attr="disabled"
                        icon="heroicon-o-arrow-path"
                        size="sm"
                        class="fi-btn-primary"
                    >
                        Refresh
                    </x-filament::button>
                </div>
            </div>
        </div>

        <!-- Error Message -->
        @if($error)
            <div class="fi-alert fi-alert-danger mb-6 bg-red-50 border border-red-200 rounded-md p-4">
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-exclamation-circle" class="w-5 h-5 text-red-400 mt-0.5" />
                    <div class="flex-1">
                        <h3 class="text-sm font-medium text-red-800 fi-alert-heading">
                            Unable to load server details
                        </h3>
                        <div class="mt-1 text-sm text-red-700 fi-alert-description">
                            <p>{{ $error }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <!-- Debug Information -->
        @if($error || $isLoading)
            <div class="fi-alert fi-alert-neutral mb-6 bg-gray-50 border border-gray-200 rounded-md p-4">
                <h3 class="text-sm font-medium text-gray-800 mb-2 fi-alert-heading">Debug Information</h3>
                <div class="text-sm text-gray-600 space-y-1 fi-alert-description">
                    <p><strong>Server ID:</strong> {{ $record->id ?? 'N/A' }}</p>
                    <p><strong>Server Name:</strong> {{ $record->name ?? 'N/A' }}</p>
                    <p><strong>IP Address:</strong> {{ $record->ip_address ?? 'N/A' }}</p>
                    <p><strong>Provider:</strong> {{ $record->provider ?? 'N/A' }}</p>
                    <p><strong>Status:</strong> {{ $record->status ?? 'N/A' }}</p>
                    <p><strong>Has SSH Key:</strong> {{ $record->sshKey ? 'Yes' : 'No' }}</p>
                    @if($record->sshKey)
                        <p><strong>SSH Key ID:</strong> {{ $record->sshKey->id }}</p>
                        <p><strong>SSH Key Type:</strong> {{ $record->sshKey->key_type }}</p>
                        <p><strong>SSH Key Fingerprint:</strong> {{ $record->sshKey->fingerprint }}</p>
                    @endif
                    @if($error)
                        <p><strong>Error:</strong> {{ $error }}</p>
                    @endif
                </div>
            </div>
        @endif

        <!-- Loading State -->
        @if($isLoading)
            <div class="animate-pulse fi-skeleton-container">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    @for($i = 0; $i < 4; $i++)
                        <div class="fi-skeleton-card bg-white overflow-hidden shadow rounded-lg">
                            <div class="p-5">
                                <div class="h-4 bg-gray-200 rounded w-3/4 mb-4"></div>
                                <div class="h-8 bg-gray-200 rounded w-1/2"></div>
                            </div>
                        </div>
                    @endfor
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    @for($i = 0; $i < 2; $i++)
                        <div class="fi-skeleton-card bg-white overflow-hidden shadow rounded-lg">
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
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <!-- Memory Information -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 fi-icon-wrapper">
                                <x-filament::icon icon="heroicon-o-clock" class="w-6 h-6 text-blue-600" />
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate fi-card-dt">
                                        Memory
                                    </dt>
                                    <dd class="text-lg font-medium text-gray-900 fi-card-dd">
                                        {{ $serverDetails['memory']['total'] ?? 'N/A' }}
                                    </dd>
                                </dl>
                            </div>
                        </div>
                        @if(isset($serverDetails['memory']))
                            <div class="mt-4 text-sm text-gray-600 fi-card-details">
                                <div>Used: {{ $serverDetails['memory']['used'] ?? 'N/A' }}</div>
                                <div>Available: {{ $serverDetails['memory']['available'] ?? 'N/A' }}</div>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Disk Information -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 fi-icon-wrapper">
                                <x-filament::icon icon="heroicon-o-document-duplicate" class="w-6 h-6 text-green-600" />
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate fi-card-dt">
                                        Disk Space
                                    </dt>
                                    <dd class="text-lg font-medium text-gray-900 fi-card-dd">
                                        {{ $serverDetails['disk']['total'] ?? 'N/A' }}
                                    </dd>
                                </dl>
                            </div>
                        </div>
                        @if(isset($serverDetails['disk']))
                            <div class="mt-4 text-sm text-gray-600 fi-card-details">
                                <div>Used: {{ $serverDetails['disk']['used'] ?? 'N/A' }}</div>
                                <div>Available: {{ $serverDetails['disk']['available'] ?? 'N/A' }}</div>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- CPU Information -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 fi-icon-wrapper">
                                <x-filament::icon icon="heroicon-o-cpu-chip" class="w-6 h-6 text-yellow-600" />
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate fi-card-dt">
                                        CPU Cores
                                    </dt>
                                    <dd class="text-lg font-medium text-gray-900 fi-card-dd">
                                        {{ $serverDetails['cpu']['cores'] ?? 'N/A' }}
                                    </dd>
                                </dl>
                            </div>
                        </div>
                        @if(isset($serverDetails['cpu']['model']))
                            <div class="mt-4 text-sm text-gray-600 truncate fi-card-details">
                                {{ $serverDetails['cpu']['model'] }}
                            </div>
                        @endif
                    </div>
                </div>

                <!-- System Information -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0 fi-icon-wrapper">
                                <x-filament::icon icon="heroicon-o-server-stack" class="w-6 h-6 text-purple-600" />
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate fi-card-dt">
                                        System
                                    </dt>
                                    <dd class="text-lg font-medium text-gray-900 fi-card-dd">
                                        {{ $serverDetails['system']['os'] ?? 'N/A' }}
                                    </dd>
                                </dl>
                            </div>
                        </div>
                        @if(isset($serverDetails['system']))
                            <div class="mt-4 text-sm text-gray-600 fi-card-details">
                                <div>{{ $serverDetails['system']['kernel'] ?? 'N/A' }}</div>
                                <div>{{ $serverDetails['system']['architecture'] ?? 'N/A' }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Additional Details -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Network Information -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="px-4 py-5 sm:p-6">
                        <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4 fi-card-heading">
                            Network Information
                        </h3>
                        @if(isset($serverDetails['network']))
                            <div class="space-y-3 fi-card-content">
                                <div class="flex justify-between">
                                    <span class="text-sm text-gray-600">Gateway:</span>
                                    <span class="text-sm font-medium">{{ $serverDetails['network']['gateway'] ?? 'N/A' }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-sm text-gray-600">Interface:</span>
                                    <span class="text-sm font-medium">{{ $serverDetails['network']['interface'] ?? 'N/A' }}</span>
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-gray-500">Network information not available</p>
                        @endif
                    </div>
                </div>

                <!-- Server Summary -->
                <div class="fi-card bg-white overflow-hidden shadow rounded-lg">
                    <div class="px-4 py-5 sm:p-6">
                        <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4 fi-card-heading">
                            Server Summary
                        </h3>
                        <div class="space-y-3 fi-card-content">
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Server Name:</span>
                                <span class="text-sm font-medium">{{ $record->name }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">IP Address:</span>
                                <span class="text-sm font-medium">{{ $record->ip_address }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Provider:</span>
                                <span class="text-sm font-medium">{{ ucfirst($record->provider) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Web Server:</span>
                                <span class="text-sm font-medium">{{ ucfirst($record->web_server) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Database:</span>
                                <span class="text-sm font-medium">{{ ucfirst($record->database_type) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-sm text-gray-600">Created:</span>
                                <span class="text-sm font-medium">{{ $record->created_at ? $record->created_at->format('M d, Y H:i') : 'N/A' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament::page>
