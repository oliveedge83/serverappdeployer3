<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\CredentialService;
use App\Services\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProvisioningServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ProvisioningService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ProvisioningService(new CredentialService());
    }

    public function test_prepare_provisioning_payload_generates_missing_credentials()
    {
        $formState = [
            'provider_type' => 'hetzner',
            'domain' => 'example.com',
            'app_system_user' => 'myuser',
            // Missing password
        ];

        $payload = $this->service->prepareProvisioningPayload($formState);

        $this->assertArrayHasKey('app_system_password', $payload);
        $this->assertNotEmpty($payload['app_system_password']);
    }

    public function test_create_provisioning_request_persists_to_database()
    {
        $user = User::factory()->create();
        $formState = [
            'provider_type' => 'custom',
            'domain' => 'test.dev',
            // ... other fields
        ];
        
        $payload = $this->service->prepareProvisioningPayload($formState);
        $request = $this->service->createProvisioningRequest($user->id, $payload);

        $this->assertDatabaseHas('provisioning_requests', [
            'id' => $request->id,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
    }

    public function test_it_throws_validation_exception_for_invalid_data()
    {
        $this->expectException(ValidationException::class);
        
        $formState = [
            'provider_type' => 'invalid-provider', // This is invalid
            'domain' => 'test.dev',
        ];

        $this->service->prepareProvisioningPayload($formState);
    }
}
