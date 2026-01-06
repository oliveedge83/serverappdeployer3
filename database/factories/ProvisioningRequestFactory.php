<?php

namespace Database\Factories;

use App\Models\ProvisioningRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProvisioningRequestFactory extends Factory
{
    protected $model = ProvisioningRequest::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'organization_id' => $this->faker->uuid,
            'status' => 'pending',
            'provider_type' => 'hetzner',
            'request_data' => [
                'domain' => $this->faker->domainName,
            ],
        ];
    }
}
