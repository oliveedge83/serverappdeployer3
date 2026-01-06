<?php

namespace App\Filament\Resources\ProvisionedServers\Schemas;

use App\Models\ProvisionedServer;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProvisionedServerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Server Information')
                    ->schema([
                        TextInput::make('name')
                            ->label('Server Name')
                            ->required()
                            ->maxLength(255),
                        
                        Select::make('provider')
                            ->label('Provider')
                            ->options([
                                'hetzner' => 'Hetzner',
                                'custom_vps' => 'Custom VPS',
                            ])
                            ->required(),
                        
                        TextInput::make('provider_server_id')
                            ->label('Provider Server ID')
                            ->required()
                            ->numeric(),
                        
                        TextInput::make('ip_address')
                            ->label('IP Address')
                            ->ip()
                            ->required(),
                        
                        TextInput::make('region')
                            ->label('Region')
                            ->required()
                            ->maxLength(100),
                        
                        TextInput::make('size_slug')
                            ->label('Size')
                            ->required()
                            ->maxLength(50),
                        
                        TextInput::make('os_version')
                            ->label('OS Version')
                            ->required()
                            ->maxLength(20),
                    ])
                    ->columns(2),
                
                Section::make('Configuration')
                    ->schema([
                        Select::make('web_server')
                            ->label('Web Server')
                            ->options([
                                'nginx' => 'Nginx',
                                'apache' => 'Apache',
                                'openlitespeed' => 'OpenLiteSpeed',
                            ])
                            ->required(),
                        
                        Select::make('database_type')
                            ->label('Database Type')
                            ->options([
                                'mysql' => 'MySQL',
                                'postgresql' => 'PostgreSQL',
                                'sqlite' => 'SQLite',
                            ])
                            ->required(),
                        
                        TextInput::make('status')
                            ->label('Status')
                            ->required()
                            ->maxLength(50),
                        
                        Toggle::make('www_enabled')
                            ->label('WWW Enabled')
                            ->default(false),
                    ])
                    ->columns(2),
                
                Section::make('Metadata')
                    ->schema([
                        Textarea::make('metadata')
                            ->label('Metadata (JSON)')
                            ->rows(5)
                            ->helperText('Additional server metadata in JSON format'),
                    ]),
            ]);
    }
}
