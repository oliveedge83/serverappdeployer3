<?php

namespace App\Filament\Resources\CustomerProviderProvisionedServerResource\Pages;

use App\Filament\Resources\CustomerProviderProvisionedServerResource;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Resources\Pages\EditRecord;

class EditCustomerProviderProvisionedServer extends EditRecord
{
    protected static string $resource = CustomerProviderProvisionedServerResource::class;

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->label('Server Name'),

            Select::make('status')
                ->required()
                ->options([
                    'active' => 'Active',
                    'stopped' => 'Stopped',
                    'terminated' => 'Terminated',
                    'error' => 'Error',
                ])
                ->label('Status'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\DeleteAction::make(),
        ];
    }
}