<?php

namespace App\Services\Providers;

interface CloudProviderInterface
{
    public function validateCredentials(): array;
    public function getRegions(): array;
    public function getPlans(string $region = null): array;
    public function getImages(): array;
    public function createServer(array $config): array;
    public function getServer(string $serverId): array;
    public function resetPassword(string $serverId): array;
}