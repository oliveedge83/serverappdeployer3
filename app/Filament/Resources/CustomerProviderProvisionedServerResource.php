<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerProviderProvisionedServerResource\Pages;
use App\Models\CustomerProviderProvisionedServer;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\DeleteBulkAction;

class CustomerProviderProvisionedServerResource extends Resource
{
    protected static ?string $model = CustomerProviderProvisionedServer::class;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->label('Server Name'),

                Forms\Components\TextInput::make('provider')
                    ->required()
                    ->maxLength(50)
                    ->disabled()
                    ->label('Provider'),

                Forms\Components\TextInput::make('ip_address')
                    ->required()
                    ->maxLength(45)
                    ->label('IP Address')
                    ->disabled(),

                Forms\Components\TextInput::make('region')
                    ->required()
                    ->maxLength(100)
                    ->label('Region')
                    ->disabled(),

                Forms\Components\TextInput::make('plan_slug')
                    ->required()
                    ->maxLength(100)
                    ->label('Plan')
                    ->disabled(),

                Forms\Components\TextInput::make('serveravatar_server_id')
                    ->maxLength(255)
                    ->label('ServerAvatar ID')
                    ->disabled(),

                Forms\Components\Select::make('status')
                    ->required()
                    ->options([
                        'active' => 'Active',
                        'stopped' => 'Stopped',
                        'terminated' => 'Terminated',
                        'error' => 'Error',
                    ])
                    ->label('Status'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->label('Server Name'),

                Tables\Columns\BadgeColumn::make('provider')
                    ->colors([
                        'primary' => 'linode',
                        'success' => 'hetzner',
                        'warning' => 'vultr',
                        'info' => 'digitalocean',
                    ]),

                Tables\Columns\TextColumn::make('ip_address')
                    ->label('IP Address')
                    ->copyable()
                    ->copyableState(fn ($state) => $state),

                Tables\Columns\TextColumn::make('region')
                    ->label('Region'),

                Tables\Columns\TextColumn::make('plan_slug')
                    ->label('Plan'),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'success' => 'active',
                        'warning' => 'stopped',
                        'danger' => ['terminated', 'error'],
                    ]),

                Tables\Columns\TextColumn::make('serveravatar_server_id')
                    ->label('ServerAvatar ID')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('provider')
                    ->options([
                        'linode' => 'Linode',
                        'hetzner' => 'Hetzner Cloud',
                        'vultr' => 'Vultr',
                        'digitalocean' => 'DigitalOcean',
                    ]),

                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'stopped' => 'Stopped',
                        'terminated' => 'Terminated',
                        'error' => 'Error',
                    ]),
            ])
            ->actions([
                Actions\Action::make('view_details')
                    ->icon('heroicon-o-eye')
                    ->label('Details')
                    ->url(fn ($record) => route('filament.admin.resources.customer-provider-provisioned-servers.view', $record)),

                Actions\Action::make('manage')
                    ->icon('heroicon-o-cog')
                    ->label('Manage')
                    ->url(fn ($record) => route('filament.admin.resources.customer-provider-provisioned-servers.edit', $record)),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->where('user_id', auth()->id()));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomerProviderProvisionedServers::route('/'),
            'view' => Pages\ViewCustomerProviderProvisionedServer::route('/{record}'),
            'edit' => Pages\EditCustomerProviderProvisionedServer::route('/{record}/edit'),
        ];
    }
}