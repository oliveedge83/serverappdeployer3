<?php

namespace App\Filament\Resources\ProvisioningRequestResource\Pages;

use App\Filament\Resources\ProvisioningRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListProvisioningRequests extends ListRecords
{
    protected static string $resource = ProvisioningRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
