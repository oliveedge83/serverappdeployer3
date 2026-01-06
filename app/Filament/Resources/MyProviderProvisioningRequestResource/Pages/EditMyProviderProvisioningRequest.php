<?php

namespace App\Filament\Resources\MyProviderProvisioningRequestResource\Pages;

use App\Filament\Resources\MyProviderProvisioningRequestResource;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\Pages\EditRecord;

class EditMyProviderProvisioningRequest extends EditRecord
{
    protected static string $resource = MyProviderProvisioningRequestResource::class;

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('server_name')
                ->required()
                ->maxLength(255)
                ->label('Server Name'),

            Select::make('web_server')
                ->label('Web Server')
                ->required()
                ->options([
                    'nginx' => 'Nginx',
                    'apache' => 'Apache',
                    'openlitespeed' => 'OpenLiteSpeed',
                ]),

            Select::make('database_type')
                ->label('Database')
                ->required()
                ->options([
                    'mysql' => 'MySQL',
                    'postgresql' => 'PostgreSQL',
                ]),

            Toggle::make('nodejs')
                ->label('Install Node.js'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\DeleteAction::make(),
        ];
    }
}