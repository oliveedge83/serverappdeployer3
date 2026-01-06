<?php

namespace App\Filament\Resources\MyProviderProvisioningRequestResource\Pages;

use App\Filament\Resources\MyProviderProvisioningRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMyProviderProvisioningRequests extends ListRecords
{
    protected static string $resource = MyProviderProvisioningRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('New Provisioning Request')
                ->icon('heroicon-o-plus')
                ->button(),
        ];
    }
}