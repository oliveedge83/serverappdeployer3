<?php

namespace App\Filament\Resources\CustomerProviderProvisionedServerResource\Pages;

use App\Filament\Resources\CustomerProviderProvisionedServerResource;
use App\Models\CustomerProviderProvisionedServer;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomerProviderProvisionedServer extends ViewRecord
{
    protected static string $resource = CustomerProviderProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function getFormSchema(): array
    {
        return [
            \Filament\Forms\Components\TextInput::make('name')
                ->label('Server Name')
                ->disabled(),

            \Filament\Forms\Components\TextInput::make('provider')
                ->label('Provider')
                ->disabled(),

            \Filament\Forms\Components\TextInput::make('ip_address')
                ->label('IP Address')
                ->disabled(),

            \Filament\Forms\Components\TextInput::make('region')
                ->label('Region')
                ->disabled(),

            \Filament\Forms\Components\TextInput::make('plan_slug')
                ->label('Plan')
                ->disabled(),

            \Filament\Forms\Components\TextInput::make('serveravatar_server_id')
                ->label('ServerAvatar ID')
                ->disabled(),

            \Filament\Forms\Components\Textarea::make('ssh_private_key')
                ->label('SSH Private Key')
                ->disabled()
                ->rows(8)
                ->extraAttributes(['class' => 'font-mono text-xs']),

            \Filament\Forms\Components\TextInput::make('root_password')
                ->label('Root Password')
                ->disabled()
                ->password(),

            \Filament\Forms\Components\KeyValue::make('server_specs')
                ->label('Server Specifications')
                ->disabled()
                ->keyLabel('Setting')
                ->valueLabel('Value'),
        ];
    }
}