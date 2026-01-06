<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MyCustomServerProvisionedServerResource\Pages;
use App\Models\MyCustomServerProvisionedServer;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\DeleteBulkAction;

class MyCustomServerProvisionedServerResource extends Resource
{
    protected static ?string $model = MyCustomServerProvisionedServer::class;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\Section::make('Server Information')
                    ->schema([
                        Forms\Components\TextInput::make('server_name')
                            ->required()
                            ->maxLength(255)
                            ->label('Server Name'),

                        Forms\Components\TextInput::make('server_ip')
                            ->required()
                            ->maxLength(45)
                            ->label('Server IP Address')
                            ->disabled(),

                        Forms\Components\TextInput::make('ssh_port')
                            ->required()
                            ->default(22)
                            ->numeric()
                            ->label('SSH Port'),

                        Forms\Components\Select::make('web_server')
                            ->required()
                            ->options([
                                'nginx' => 'Nginx',
                                'apache2' => 'Apache2',
                                'openlitespeed' => 'OpenLiteSpeed',
                                'mern' => 'MERN Stack',
                            ])
                            ->label('Web Server'),

                        Forms\Components\Select::make('database_type')
                            ->required()
                            ->options([
                                'mysql' => 'MySQL',
                                'mariadb' => 'MariaDB',
                                'mongodb' => 'MongoDB',
                            ])
                            ->label('Database Type'),

                        Forms\Components\Toggle::make('nodejs')
                            ->label('Enable Node.js')
                            ->default(false),
                    ])->columns(2),

                Forms\Components\Section::make('Application Details')
                    ->schema([
                        Forms\Components\TextInput::make('application')
                            ->maxLength(255)
                            ->label('Application Type'),

                        Forms\Components\TextInput::make('domain')
                            ->maxLength(255)
                            ->label('Domain')
                            ->hint('e.g., example.com'),

                        Forms\Components\Toggle::make('www_enabled')
                            ->label('Enable www subdomain')
                            ->default(true),

                        Forms\Components\TextInput::make('site_language')
                            ->maxLength(10)
                            ->label('Site Language')
                            ->hint('e.g., en, fr, de'),

                        Forms\Components\TextInput::make('timezone')
                            ->maxLength(50)
                            ->label('Timezone')
                            ->hint('e.g., America/New_York'),
                    ])->columns(2),

                Forms\Components\Section::make('Application Configuration')
                    ->schema([
                        Forms\Components\TextInput::make('application_name')
                            ->maxLength(255)
                            ->label('Application Name'),

                        Forms\Components\TextInput::make('php_version')
                            ->default('8.2')
                            ->maxLength(10)
                            ->label('PHP Version'),

                        Forms\Components\TextInput::make('app_system_user')
                            ->maxLength(100)
                            ->label('Application System User'),

                        Forms\Components\TextInput::make('database_name')
                            ->maxLength(100)
                            ->label('Database Name'),

                        Forms\Components\TextInput::make('database_user')
                            ->maxLength(100)
                            ->label('Database User'),
                    ])->columns(2),

                Forms\Components\Section::make('WordPress Configuration')
                    ->schema([
                        Forms\Components\TextInput::make('wp_admin_email')
                            ->email()
                            ->maxLength(255)
                            ->label('WordPress Admin Email'),

                        Forms\Components\TextInput::make('wp_admin_user')
                            ->maxLength(100)
                            ->label('WordPress Admin Username'),

                        Forms\Components\TextInput::make('wp_admin_password')
                            ->password()
                            ->maxLength(255)
                            ->label('WordPress Admin Password'),

                        Forms\Components\TextInput::make('wp_site_title')
                            ->maxLength(255)
                            ->label('WordPress Site Title'),

                        Forms\Components\Toggle::make('wp_lscache')
                            ->label('Enable LSCache')
                            ->default(false),
                    ])->columns(2),

                Forms\Components\Section::make('Status')
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->required()
                            ->options([
                                'pending' => 'Pending',
                                'generating_ssh_keys' => 'Generating SSH Keys',
                                'ssh_keys_generated' => 'SSH Keys Generated',
                                'connecting_to_server' => 'Connecting to Server',
                                'installing_serveravatar' => 'Installing ServerAvatar',
                                'serveravatar_installed' => 'ServerAvatar Installed',
                                'installing_application' => 'Installing Application',
                                'active' => 'Active',
                                'stopped' => 'Stopped',
                                'terminated' => 'Terminated',
                                'failed' => 'Failed',
                            ])
                            ->label('Status'),

                        Forms\Components\Textarea::make('failure_reason')
                            ->maxLength(1000)
                            ->label('Failure Reason')
                            ->visible(fn (Forms\Get $get) => $get('status') === 'failed'),

                        Forms\Components\TextInput::make('serveravatar_server_id')
                            ->maxLength(255)
                            ->label('ServerAvatar Server ID')
                            ->disabled(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('server_name')
                    ->searchable()
                    ->sortable()
                    ->label('Server Name'),

                Tables\Columns\TextColumn::make('server_ip')
                    ->label('Server IP')
                    ->copyable()
                    ->copyableState(fn ($state) => $state),

                Tables\Columns\TextColumn::make('domain')
                    ->label('Domain')
                    ->formatStateUsing(fn ($state) => $state ? ($state . ($record->www_enabled ? ' (www)' : '')) : 'N/A'),

                Tables\Columns\BadgeColumn::make('web_server')
                    ->formatStateUsing(fn ($state) => ucfirst($state)),

                Tables\Columns\BadgeColumn::make('database_type')
                    ->formatStateUsing(fn ($state) => ucfirst($state)),

                Tables\Columns\TextColumn::make('application')
                    ->label('Application')
                    ->formatStateUsing(fn ($state) => $state ? ucfirst($state) : 'N/A'),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'success' => 'active',
                        'warning' => ['pending', 'generating_ssh_keys', 'ssh_keys_generated', 'connecting_to_server', 'installing_serveravatar', 'serveravatar_installed', 'installing_application'],
                        'info' => 'stopped',
                        'gray' => 'terminated',
                        'danger' => 'failed',
                    ]),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'generating_ssh_keys' => 'Generating SSH Keys',
                        'ssh_keys_generated' => 'SSH Keys Generated',
                        'connecting_to_server' => 'Connecting to Server',
                        'installing_serveravatar' => 'Installing ServerAvatar',
                        'serveravatar_installed' => 'ServerAvatar Installed',
                        'installing_application' => 'Installing Application',
                        'active' => 'Active',
                        'stopped' => 'Stopped',
                        'terminated' => 'Terminated',
                        'failed' => 'Failed',
                    ]),

                Tables\Filters\SelectFilter::make('web_server')
                    ->options([
                        'nginx' => 'Nginx',
                        'apache2' => 'Apache2',
                        'openlitespeed' => 'OpenLiteSpeed',
                        'mern' => 'MERN Stack',
                    ]),

                Tables\Filters\SelectFilter::make('database_type')
                    ->options([
                        'mysql' => 'MySQL',
                        'mariadb' => 'MariaDB',
                        'mongodb' => 'MongoDB',
                    ]),

                Tables\Filters\TernaryFilter::make('nodejs')
                    ->label('Node.js Enabled'),

                Tables\Filters\TernaryFilter::make('www_enabled')
                    ->label('WWW Enabled'),
            ])
            ->actions([
                Actions\Action::make('view_details')
                    ->icon('heroicon-o-eye')
                    ->label('View Details')
                    ->url(fn ($record) => route('filament.admin.resources.my-custom-server-provisioned-servers.view', $record)),

                Actions\Action::make('manage')
                    ->icon('heroicon-o-cog')
                    ->label('Manage')
                    ->url(fn ($record) => route('filament.admin.resources.my-custom-server-provisioned-servers.edit', $record)),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->where('user_id', auth()->id()));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMyCustomServerProvisionedServers::route('/'),
            'view' => Pages\ViewMyCustomServerProvisionedServer::route('/{record}'),
            'edit' => Pages\EditMyCustomServerProvisionedServer::route('/{record}/edit'),
        ];
    }
}
