<?php

namespace App\Filament\Resources\ProvisionedServers\Pages;

use App\Filament\Resources\ProvisionedServers\ProvisionedServerResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProvisionedServer extends EditRecord
{
    protected static string $resource = ProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
