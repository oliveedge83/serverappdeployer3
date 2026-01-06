<div x-data="{ showModal: @entangle('showModal'), progress: @entangle('progressPercentage'), isCompleted: @entangle('isCompleted'), hasError: @entangle('hasError') }" 
     x-init="
         $watch('showModal', value => {
             if (value) {
                 // Start polling when modal opens
                 setInterval(() => {
                     if (!isCompleted && !hasError) {
                         $wire.pollProgress();
                     }
                 }, 3000);
             }
         })
     "
     @keydown.escape.window="showModal = false"
     class="fixed inset-0 z-50 overflow-y-auto" 
     aria-labelledby="modal-title" 
     role="dialog" 
     aria-modal="true"
     style="display: none;" 
     x-show="showModal">
    
    <!-- Backdrop -->
    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" 
         x-show="showModal" 
         x-transition:enter="ease-out duration-300" 
         x-transition:enter-start="opacity-0" 
         x-transition:enter-end="opacity-100" 
         x-transition:leave="ease-in duration-200" 
         x-transition:leave-start="opacity-100" 
         x-transition:leave-end="opacity-0"
         @click="showModal = false"></div>

    <!-- Modal Panel -->
    <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
        <div class="relative transform overflow-hidden rounded-lg bg-white px-4 pb-4 pt-5 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg sm:p-6"
             x-show="showModal" 
             x-transition:enter="ease-out duration-300" 
             x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" 
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" 
             x-transition:leave="ease-in duration-200" 
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100" 
             x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
            
            <!-- Modal Header -->
            <div class="absolute right-0 top-0 pr-4 pt-4">
                <button type="button" 
                        class="rounded-md bg-white text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                        @click="showModal = false">
                    <span class="sr-only">Close</span>
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="sm:flex sm:items-start">
                <!-- Icon -->
                <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-indigo-100 sm:mx-0 sm:h-10 sm:w-10" 
                     x-show="!isCompleted && !hasError">
                    <svg class="h-6 w-6 text-indigo-600 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                </div>

                <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-green-100 sm:mx-0 sm:h-10 sm:w-10" 
                     x-show="isCompleted">
                    <svg class="h-6 w-6 text-green-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>

                <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10" 
                     x-show="hasError">
                    <svg class="h-6 w-6 text-red-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                    </svg>
                </div>

                <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left w-full">
                    <h3 class="text-base font-semibold leading-6 text-gray-900" id="modal-title">
                        <span x-show="!isCompleted && !hasError">Provisioning in Progress</span>
                        <span x-show="isCompleted">Provisioning Completed Successfully!</span>
                        <span x-show="hasError">Provisioning Failed</span>
                    </h3>
                    
                    <!-- Progress Bar -->
                    <div class="mt-4" x-show="!isCompleted && !hasError">
                        <div class="flex justify-between text-sm font-medium text-gray-700 mb-2">
                            <span>Progress</span>
                            <span x-text="progress + '%'"></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2.5">
                            <div class="bg-indigo-600 h-2.5 rounded-full transition-all duration-300" 
                                 :style="'width: ' + progress + '%'"></div>
                        </div>
                    </div>

                    <!-- Progress Steps -->
                    <div class="mt-4 space-y-3" x-show="!isCompleted && !hasError">
                        @foreach($progressSteps as $stepKey => $step)
                            <div class="flex items-center space-x-3">
                                <div class="flex-shrink-0">
                                    @if($step['status'] === 'completed')
                                        <svg class="h-5 w-5 text-green-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                                        </svg>
                                    @elseif($step['status'] === 'active')
                                        <div class="h-5 w-5 rounded-full bg-indigo-500 animate-pulse"></div>
                                    @else
                                        <div class="h-5 w-5 rounded-full bg-gray-300"></div>
                                    @endif
                                </div>
                                <div class="flex-1">
                                    <span class="text-sm font-medium text-gray-900">{{ $step['label'] }}</span>
                                    <div class="text-xs text-gray-500">{{ $step['status'] === 'completed' ? 'Completed' : ($step['status'] === 'active' ? 'In Progress' : 'Pending') }}</div>
                                </div>
                                <div class="flex-shrink-0">
                                    <span class="text-xs text-gray-500">{{ $step['percentage'] }}%</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Success Message -->
                    <div class="mt-4" x-show="isCompleted">
                        <p class="text-sm text-gray-500">
                            Your server and application have been successfully provisioned. You can now view the details and access your new server.
                        </p>
                    </div>

                    <!-- Error Message -->
                    <div class="mt-4" x-show="hasError">
                        <p class="text-sm text-red-600">
                            {{ $errorMessage }}
                        </p>
                    </div>

                    <!-- Actions -->
                    <div class="mt-5 sm:mt-6 sm:grid sm:grid-flow-row-dense sm:grid-cols-2 sm:gap-3">
                        <button type="button" 
                                class="inline-flex w-full justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 disabled:opacity-50 disabled:cursor-not-allowed"
                                x-bind:disabled="!isCompleted && !hasError"
                                x-show="isCompleted || hasError"
                                x-on:click="window.location.href = '{{ $recordUrl }}'">
                            View Details
                        </button>
                        <button type="button" 
                                class="mt-3 inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:col-start-1 sm:mt-0"
                                @click="showModal = false">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Listen for pollProgress events from Livewire
    window.addEventListener('pollProgress', function() {
        // This will trigger the Livewire polling via the x-init directive
        console.log('Polling for progress...');
    });
});
</script>
@endpush
