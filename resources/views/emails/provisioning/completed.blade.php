<x-mail::message>
# Your Server is Ready!

Hello {{ $provisioningRequest->user->name }},

Great news! The provisioning for your new application, **{{ $provisioningRequest->applicationConfig->domain }}**, is complete.

Here are some details:
- **Application URL:** [{{ $provisioningRequest->applicationConfig->domain }}](http://{{ $provisioningRequest->applicationConfig->domain }})
- **Server IP:** {{ $provisioningRequest->response_data['server']['ip_address'] ?? 'N/A' }}
- **Provisioned On:** {{ $provisioningRequest->completed_at->format('M d, Y H:i A') }}

You can now log in to your dashboard to view the full details and manage your application. For security, we do not email passwords directly. You can securely download your generated credentials from the provisioning details page.

**Important:** Please note that this provisioning request and its associated credentials will be automatically deleted from our system in 90 days for security purposes. Please save your credentials in a safe place.

<x-mail::button :url="route('provisioning.show', $provisioningRequest->id)">
View Details
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
