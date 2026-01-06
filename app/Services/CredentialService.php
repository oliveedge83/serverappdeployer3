<?php

namespace App\Services;

use App\Models\GeneratedCredential;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class CredentialService
{
    public function generateRandomCredential(int $length = 12, string $type = 'alphanumeric'): string
    {
        $charset = config('provisioning.credentials.charset', 'a-zA-Z0-9');
        $bytes = random_bytes($length);
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $charset[ord($bytes[$i]) % strlen($charset)];
        }
        return $result;
    }

    public function generateMultipleCredentials(array $types): array
    {
        $credentials = [];
        $length = config('provisioning.credentials.default_length', 12);

        foreach ($types as $type) {
            $credentials[$type] = $this->generateRandomCredential($length);
        }

        return $credentials;
    }

    public function encryptCredential(string $value): string
    {
        return Crypt::encryptString($value);
    }

    public function decryptCredential(string $encrypted): string
    {
        return Crypt::decryptString($encrypted);
    }

    public function maskCredential(string $value, int $showChars = 4): string
    {
        return Str::mask($value, '*', $showChars, -abs($showChars));
    }

    public function validateFormat(string $type, string $value): bool
    {
        $patterns = [
            'username' => '/^[a-zA-Z0-9_]{5,32}$/',
            'password' => '/^[a-zA-Z0-9]{8,32}$/',
            'database' => '/^[a-zA-Z0-9_]{3,64}$/',
            'email' => '/^.+@.+$/i', // Basic check, relies on filter_var
            'domain' => '/^([a-z0-9](-?[a-z0-9])*\\.)+[a-z]{2,}$/i',
        ];

        if (!isset($patterns[$type])) {
            return false;
        }
        
        if ($type === 'email') {
            return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        }

        return preg_match($patterns[$type], $value) === 1;
    }

    public function validateAllCredentials(array $state): array
    {
        $errors = [];
        $credentialsToValidate = [
            'app_system_user' => 'username',
            'app_system_password' => 'password',
            'database_name' => 'database',
            'database_user' => 'database',
            'database_password' => 'password',
            'wp_admin_user' => 'username',
            'wp_admin_password' => 'password',
            'wp_admin_email' => 'email',
        ];

        foreach ($credentialsToValidate as $field => $type) {
            if (!empty($state[$field]) && !$this->validateFormat($type, $state[$field])) {
                $errors[$field] = "The {$field} format is invalid.";
            }
        }
        return $errors;
    }

    public function storeCredentials(string $provisioningRequestId, array $credentials): void
    {
        $credentialMap = [
            'system_user' => ['username' => 'app_system_user', 'password' => 'app_system_password'],
            'database_user' => ['username' => 'database_user', 'password' => 'database_password'],
            'wp_admin' => ['username' => 'wp_admin_user', 'password' => 'wp_admin_password'],
            // Add mautic_admin if/when supported
        ];

        foreach ($credentialMap as $type => $keys) {
            if (!empty($credentials[$keys['username']]) && !empty($credentials[$keys['password']])) {
                // Temporarily remove additional_data storage to fix JSON error
                GeneratedCredential::create([
                    'provisioning_request_id' => $provisioningRequestId,
                    'credential_type' => $type,
                    'username' => $this->encryptCredential($credentials[$keys['username']]),
                    'password' => $this->encryptCredential($credentials[$keys['password']]),
                    // Skip additional_data for now to prevent JSON error
                ]);
            }
        }
    }
}
