<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProvisioningRequestResource\Pages;
use App\Models\ProvisioningRequest;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;

class ProvisioningRequestResource extends Resource
{
    protected static ?string $model = ProvisioningRequest::class;

    // protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    // protected static ?string $navigationGroup = 'Provisioning';

    public static function form(Schema $form): Schema
    {
        // The form is defined in the Create page wizard
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'pending' => 'gray',
                    'server_creating', 'app_deploying' => 'warning',
                    'server_ready' => 'info',
                    'app_active' => 'success',
                    'failed' => 'danger',
                }),
                Tables\Columns\TextColumn::make('provider_type')->label('Provider'),
                Tables\Columns\TextColumn::make('applicationConfig.domain')->label('Domain')->searchable(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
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
            ]);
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
            'index' => Pages\ListProvisioningRequests::route('/'),
            'create' => Pages\CreateProvisioningRequest::route('/create'),
            'view' => Pages\ViewProvisioningRequest::route('/{record}'),
        ];
    }
}
