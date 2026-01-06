<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MyCustomServerProvisioningResource\Pages;
use App\Models\MyCustomServerProvisioning;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;

class MyCustomServerProvisioningResource extends Resource
{
    protected static ?string $model = MyCustomServerProvisioning::class;

    protected static ?string $navigationLabel = 'Custom Server Provisioning';
    protected static ?int $navigationSort = 3;

    public static function form(Schema $form): Schema
    {
        // The form is defined in the Create page wizard
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('User')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('server_name')
                    ->label('Server Name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('server_ip')
                    ->label('IP Address')
                    ->searchable(),
                Tables\Columns\TextColumn::make('web_server')
                    ->label('Web Server')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'nginx' => 'success',
                        'apache2' => 'warning',
                        'openlitespeed' => 'info',
                        'mern' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('database_type')
                    ->label('Database')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'mysql' => 'success',
                        'mariadb' => 'warning',
                        'mongodb' => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('application')
                    ->label('Application')
                    ->searchable(),
                Tables\Columns\TextColumn::make('domain')
                    ->label('Domain')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'gray',
                        'generating_ssh_keys', 'installing_serveravatar', 'installing_application' => 'warning',
                        'serveravatar_installed', 'completed' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->actions([
                ViewAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMyCustomServerProvisionings::route('/'),
            'create' => Pages\CreateMyCustomServerProvisioning::route('/create'),
            'view' => Pages\ViewMyCustomServerProvisioning::route('/{record}'),
        ];
    }
}
