<?php

namespace App\Filament\Resources\MyCustomServerProvisioningResource\Pages;

use App\Filament\Resources\MyCustomServerProvisioningResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMyCustomServerProvisionings extends ListRecords
{
    protected static string $resource = MyCustomServerProvisioningResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('New Custom Server Provisioning')
                ->icon('heroicon-o-plus'),
        ];
    }
}
