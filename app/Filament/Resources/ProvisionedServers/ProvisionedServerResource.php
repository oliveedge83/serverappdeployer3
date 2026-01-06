<?php

namespace App\Filament\Resources\ProvisionedServers;

use App\Filament\Resources\ProvisionedServers\Pages\CreateProvisionedServer;
use App\Filament\Resources\ProvisionedServers\Pages\EditProvisionedServer;
use App\Filament\Resources\ProvisionedServers\Pages\ListProvisionedServers;
use App\Filament\Resources\ProvisionedServers\Pages\ViewProvisionedServer;
use App\Filament\Resources\ProvisionedServers\Schemas\ProvisionedServerForm;
use App\Filament\Resources\ProvisionedServers\Tables\ProvisionedServersTable;
use App\Models\ProvisionedServer;
use App\Policies\ProvisionedServerPolicy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProvisionedServerResource extends Resource
{
    protected static ?string $model = ProvisionedServer::class;

    protected static ?string $policy = ProvisionedServerPolicy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;


    public static function form(Schema $schema): Schema
    {
        return ProvisionedServerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProvisionedServersTable::configure($table);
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
            'index' => ListProvisionedServers::route('/'),
            'create' => CreateProvisionedServer::route('/create'),
            'view' => ViewProvisionedServer::route('/{record}'),
            'edit' => EditProvisionedServer::route('/{record}/edit'),
            'details' => Pages\ServerDetails::route('/{record}/details'),
        ];
    }
}
