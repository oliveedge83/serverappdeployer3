<?php

namespace App\Filament\Resources\ProvisionedServers\Pages;

use App\Filament\Resources\ProvisionedServers\ProvisionedServerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProvisionedServers extends ListRecords
{
    protected static string $resource = ProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
