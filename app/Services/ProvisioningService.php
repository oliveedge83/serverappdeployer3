<?php

namespace App\Services;

use App\Models\ProvisioningRequest;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProvisioningService
{
    public function __construct(private CredentialService $credentialService)
    {
    }

    public function prepareProvisioningPayload(array $formState): array
    {
        // 1. Validate the full state
        $validator = Validator::make($formState, [
            'provider_type' => ['required', 'in:hetzner,custom'],
            'server_name' => ['required', 'string', 'regex:/^[a-zA-Z]{12}$/'],
            'domain' => ['required', 'string'],
            // Hetzner-specific validation
            'hetzner_region' => ['required_if:provider_type,hetzner'],
            'sizeSlug' => ['required_if:provider_type,hetzner'],
            'os_version' => ['required_if:provider_type,hetzner'],
            'ssh_key_enabled' => ['required_if:provider_type,hetzner', 'boolean'],
            'public_ssh_key' => ['required_if:ssh_key_enabled,true', 'string'],
            'nodejs_enabled' => ['required_if:provider_type,hetzner', 'boolean'],
            // Web server and database validation
            'web_server' => ['required', 'in:openlitespeed,nginx,apache2,mern'],
            'database_type' => ['required', 'in:mysql,mariadb,mongodb'],
            // Application validation
            'application' => ['required', 'string'],
            'application_id' => ['required_if:application,wordpress_recipe'],
            // Domain validation
            'www_enabled' => ['required', 'boolean'],
        // Credentials validation - make these optional since they can be auto-generated
        'app_system_user' => ['nullable', 'string', 'min:3', 'max:32'],
        'app_system_password' => ['nullable', 'string', 'min:8', 'max:64'],
        'database_name' => ['nullable', 'string', 'min:3', 'max:64'],
        'database_user' => ['nullable', 'string', 'min:3', 'max:32'],
        'database_password' => ['nullable', 'string', 'min:8', 'max:64'],
            // WordPress specific validation
            'wp_admin_email' => ['required_if:application,wordpress', 'email'],
            'wp_admin_user' => ['string', 'min:3', 'max:32'],
            'wp_admin_password' => ['string', 'min:8', 'max:64'],
            'wp_site_title' => ['required_if:application,wordpress', 'string'],
            'site_language' => ['required_if:application,wordpress'],
            'timezone' => ['required_if:application,wordpress'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // 2. Validate SSH key requirements
        if ($formState['provider_type'] === 'hetzner' && ($formState['ssh_key_enabled'] ?? false)) {
            if (empty($formState['public_ssh_key'])) {
                throw ValidationException::withMessages([
                    'public_ssh_key' => 'Public SSH key is required when SSH key authentication is enabled.',
                ]);
            }
            
            // Basic SSH key format validation
            $publicKey = $formState['public_ssh_key'];
            if (!preg_match('/^ssh-rsa\s+[A-Za-z0-9\/+]+={0,2}/', $publicKey)) {
                throw ValidationException::withMessages([
                    'public_ssh_key' => 'Invalid SSH public key format. Please provide a valid SSH public key.',
                ]);
            }
        }

        // 3. Validate required fields based on application type
        if ($formState['application'] === 'wordpress_recipe' && empty($formState['application_id'])) {
            throw ValidationException::withMessages([
                'application_id' => 'Recipe to clone is required for WordPress Recipe applications.',
            ]);
        }

        // 4. Validate WordPress specific fields
        if ($formState['application'] === 'wordpress') {
            if (empty($formState['wp_site_title'])) {
                throw ValidationException::withMessages([
                    'wp_site_title' => 'Site title is required for WordPress applications.',
                ]);
            }
            if (empty($formState['site_language'])) {
                throw ValidationException::withMessages([
                    'site_language' => 'Site language is required for WordPress applications.',
                ]);
            }
            if (empty($formState['timezone'])) {
                throw ValidationException::withMessages([
                    'timezone' => 'Timezone is required for WordPress applications.',
                ]);
            }
        }

        $credentialErrors = $this->credentialService->validateAllCredentials($formState);
        if (!empty($credentialErrors)) {
            // This is a simplified way to handle it; in a real app, you might use a custom exception
            throw ValidationException::withMessages($credentialErrors);
        }

        // 2. Generate missing credentials
        $credentialsToGenerate = [];
        if (empty($formState['app_system_user'])) $credentialsToGenerate[] = 'app_system_user';
        if (empty($formState['app_system_password'])) $credentialsToGenerate[] = 'app_system_password';
        if (empty($formState['database_name'])) $credentialsToGenerate[] = 'database_name';
        if (empty($formState['database_user'])) $credentialsToGenerate[] = 'database_user';
        if (empty($formState['database_password'])) $credentialsToGenerate[] = 'database_password';
        // ... and so on for wp_admin etc.

        $generated = $this->credentialService->generateMultipleCredentials($credentialsToGenerate);
        $formState = array_merge($formState, $generated);

        // 3. Normalize values for the API
        // This is where you would transform the form state into the exact payload
        // the ServerAvatarService and ProvisioningJob expect.
        // For simplicity, we'll return the merged state here.
        return $formState;
    }

    public function getDetails(string $id): array
    {
        return ProvisioningRequest::with(['applicationConfig', 'generatedCredentials'])->findOrFail($id)->toArray();
    }
}
