<?php

namespace App\Filament\Resources\MyCustomServerProvisioningResource\Pages;

use App\Filament\Resources\MyCustomServerProvisioningResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMyCustomServerProvisioning extends ViewRecord
{
    protected static string $resource = MyCustomServerProvisioningResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
