<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MyProviderProvisioningRequestResource\Pages;
use App\Models\{MyProviderProvisioningRequest, ServerProvider};
use App\Services\CloudProviderFactory;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;

class MyProviderProvisioningRequestResource extends Resource
{
    protected static ?string $model = MyProviderProvisioningRequest::class;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\Select::make('server_provider_id')
                    ->label('Cloud Provider')
                    ->required()
                    ->relationship(
                        name: 'serverProvider',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query) => $query->where('user_id', auth()->id())
                            ->where('is_active', true)
                            ->where('is_validated', true)
                    )
                    ->reactive()
                    ->afterStateUpdated(function (callable $set) {
                        $set('region', null);
                        $set('plan_slug', null);
                    }),

                Forms\Components\TextInput::make('server_name')
                    ->required()
                    ->maxLength(255)
                    ->label('Server Name')
                    ->placeholder('my-production-server'),

                Forms\Components\Hidden::make('provider')
                    ->reactive()
                    ->afterStateUpdated(function (callable $set, callable $get) {
                        $providerId = $get('server_provider_id');
                        if ($providerId) {
                            $serverProvider = \App\Models\ServerProvider::find($providerId);
                            if ($serverProvider) {
                                $set('provider', $serverProvider->provider);
                            }
                        }
                    }),

                Forms\Components\Select::make('region')
                    ->label('Region')
                    ->required()
                    ->options(function (callable $get) {
                        $providerId = $get('server_provider_id');
                        if (!$providerId) return [];
                        
                        try {
                            $serverProvider = ServerProvider::find($providerId);
                            if (!$serverProvider) return [];
                            
                            $provider = CloudProviderFactory::make($serverProvider);
                            $regions = $provider->getRegions();
                            
                            return collect($regions)->pluck('label', 'id')->toArray();
                        } catch (\Exception $e) {
                            return [];
                        }
                    })
                    ->reactive()
                    ->afterStateUpdated(fn (callable $set) => $set('plan_slug', null)),

                Forms\Components\Select::make('plan_slug')
                    ->label('Server Plan')
                    ->required()
                    ->options(function (callable $get) {
                        $providerId = $get('server_provider_id');
                        $region = $get('region');
                        if (!$providerId || !$region) return [];
                        
                        try {
                            $serverProvider = ServerProvider::find($providerId);
                            if (!$serverProvider) return [];
                            
                            $provider = CloudProviderFactory::make($serverProvider);
                            $plans = $provider->getPlans($region);
                            
                            return collect($plans)->mapWithKeys(function ($plan) {
                                return [$plan['id'] => "{$plan['label']} - {$plan['vcpus']} vCPU, {$plan['memory']}MB RAM, {$plan['disk']}GB SSD - \${$plan['price']}/hr"];
                            })->toArray();
                        } catch (\Exception $e) {
                            return [];
                        }
                    }),

                Forms\Components\Select::make('image')
                    ->label('Operating System')
                    ->required()
                    ->default('ubuntu-24.04')
                    ->options(function (callable $get) {
                        $providerId = $get('server_provider_id');
                        if (!$providerId) return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                        
                        try {
                            $serverProvider = ServerProvider::find($providerId);
                            if (!$serverProvider) return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                            
                            $provider = CloudProviderFactory::make($serverProvider);
                            $images = $provider->getImages();
                            
                            return collect($images)->pluck('label', 'id')->toArray();
                        } catch (\Exception $e) {
                            return ['ubuntu-24.04' => 'Ubuntu 24.04 LTS'];
                        }
                    }),

                Forms\Components\TextInput::make('root_password')
                    ->label('Root Password')
                    ->password()
                    ->helperText('Required for Linode. Leave empty for auto-generated password on other providers.')
                    ->visible(function (callable $get) {
                        $providerId = $get('server_provider_id');
                        if (!$providerId) return false;
                        
                        $serverProvider = ServerProvider::find($providerId);
                        return $serverProvider?->provider === 'linode';
                    })
                    ->required(function (callable $get) {
                        $providerId = $get('server_provider_id');
                        if (!$providerId) return false;
                        
                        $serverProvider = ServerProvider::find($providerId);
                        return $serverProvider?->provider === 'linode';
                    }),

                Section::make('ServerAvatar Configuration')
                    ->schema([
                        Forms\Components\Select::make('web_server')
                            ->label('Web Server')
                            ->required()
                            ->default('nginx')
                            ->options([
                                'nginx' => 'Nginx',
                                'apache' => 'Apache',
                                'openlitespeed' => 'OpenLiteSpeed',
                            ]),

                        Forms\Components\Select::make('database_type')
                            ->label('Database')
                            ->required()
                            ->default('mysql')
                            ->options([
                                'mysql' => 'MySQL',
                                'postgresql' => 'PostgreSQL',
                            ]),

                        Forms\Components\Toggle::make('nodejs')
                            ->label('Install Node.js')
                            ->default(false),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('server_name')
                    ->label('Server Name')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('serverProvider.name')
                    ->label('Provider')
                    ->sortable(),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'warning' => ['pending', 'creating_server', 'setting_up_ssh'],
                        'primary' => ['server_created', 'ssh_configured', 'installing_serveravatar'],
                        'info' => ['serveravatar_installed', 'installing_application'],
                        'success' => 'completed',
                        'danger' => 'failed',
                    ]),

                Tables\Columns\TextColumn::make('server_ip')
                    ->label('IP Address')
                    ->copyable()
                    ->copyableState(fn ($state) => $state)
                    ->placeholder('Pending'),

                Tables\Columns\TextColumn::make('region')
                    ->label('Region'),

                Tables\Columns\TextColumn::make('plan_slug')
                    ->label('Plan'),

                Tables\Columns\TextColumn::make('started_at')
                    ->label('Started')
                    ->dateTime()
                    ->sortable(),

                Tables\Columns\TextColumn::make('completed_at')
                    ->label('Completed')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'creating_server' => 'Creating Server',
                        'server_created' => 'Server Created',
                        'setting_up_ssh' => 'Setting up SSH',
                        'ssh_configured' => 'SSH Configured',
                        'installing_serveravatar' => 'Installing ServerAvatar',
                        'serveravatar_installed' => 'ServerAvatar Installed',
                        'installing_application' => 'Installing Application',
                        'completed' => 'Completed',
                        'failed' => 'Failed',
                    ]),

                Tables\Filters\SelectFilter::make('provider')
                    ->relationship('serverProvider', 'provider')
                    ->options([
                        'linode' => 'Linode',
                        'hetzner' => 'Hetzner Cloud',
                        'vultr' => 'Vultr',
                        'digitalocean' => 'DigitalOcean',
                    ]),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\Action::make('view_server')
                    ->icon('heroicon-o-eye')
                    ->label('View Server')
                    ->url(fn ($record) => $record->status === 'completed' 
                        ? route('filament.admin.resources.customer-provider-provisioned-servers.view', $record->customerProviderProvisionedServer)
                        : null)
                    ->visible(fn ($record) => $record->status === 'completed'),
            ])
            ->bulkActions([])
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->where('user_id', auth()->id()));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMyProviderProvisioningRequests::route('/'),
            'create' => Pages\CreateMyProviderProvisioningRequest::route('/create'),
            'view' => Pages\ViewMyProviderProvisioningRequest::route('/{record}'),
        ];
    }
}
