<?php

namespace App\Filament\Resources\CustomerProviderProvisionedServerResource\Pages;

use App\Filament\Resources\CustomerProviderProvisionedServerResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCustomerProviderProvisionedServers extends ListRecords
{
    protected static string $resource = CustomerProviderProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}