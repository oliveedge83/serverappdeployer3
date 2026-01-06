<x-mail::message>
# Provisioning Failed

Hello {{ $provisioningRequest->user->name }},

We're sorry, but there was an issue with your provisioning request for the domain **{{ $provisioningRequest->applicationConfig->domain ?? 'N/A' }}**.

**Error Details:**
```
{{ $provisioningRequest->error_message }}
```

Our team has been notified of this issue. We recommend waiting a short while before trying again. If the problem persists, please contact our support team.

You can view the details of the failed request in your dashboard.

<x-mail::button :url="route('provisioning.show', $provisioningRequest->id)">
View Request Details
</x-mail::button>

We apologize for the inconvenience.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
