<?php

namespace App\Filament\Resources\MyCustomServerProvisionedServerResource\Pages;

use App\Filament\Resources\MyCustomServerProvisionedServerResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewMyCustomServerProvisionedServer extends ViewRecord
{
    protected static string $resource = MyCustomServerProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Hide sensitive information from the form data
        unset($data['root_password'], $data['generated_ssh_private_key'], $data['app_system_password'], $data['database_password'], $data['wp_admin_password']);
        
        return $data;
    }
}
