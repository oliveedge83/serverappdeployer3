<?php

namespace App\Filament\Resources\MyCustomServerProvisionedServerResource\Pages;

use App\Filament\Resources\MyCustomServerProvisionedServerResource;
use Filament\Resources\Pages\ListRecords;

class ListMyCustomServerProvisionedServers extends ListRecords
{
    protected static string $resource = MyCustomServerProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // No create action needed as these are provisioned servers
        ];
    }

    protected function getDefaultTableSortColumn(): ?string
    {
        return 'created_at';
    }

    protected function getDefaultTableSortDirection(): ?string
    {
        return 'desc';
    }
}
