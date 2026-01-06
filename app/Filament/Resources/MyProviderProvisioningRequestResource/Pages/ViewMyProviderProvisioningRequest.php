<?php

namespace App\Filament\Resources\MyProviderProvisioningRequestResource\Pages;

use App\Filament\Resources\MyProviderProvisioningRequestResource;
use App\Models\MyProviderProvisioningRequest;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\TextEntry;
use Filament\Schemas\Components\RepeatableEntry;
use Filament\Schemas\Components\Grid;

class ViewMyProviderProvisioningRequest extends ViewRecord
{
    protected static string $resource = MyProviderProvisioningRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Basic Information')
                    ->schema([
                        TextEntry::make('server_name')
                            ->label('Server Name'),

                        TextEntry::make('serverProvider.name')
                            ->label('Provider'),

                        TextEntry::make('provider')
                            ->label('Provider Type')
                            ->badge(),

                        TextEntry::make('status')
                            ->label('Status')
                            ->badge(),

                        TextEntry::make('server_ip')
                            ->label('IP Address')
                            ->copyable(),

                        TextEntry::make('provider_server_id')
                            ->label('Provider Server ID'),
                    ]),

                Section::make('Server Configuration')
                    ->schema([
                        TextEntry::make('region')
                            ->label('Region'),

                        TextEntry::make('plan_slug')
                            ->label('Plan'),

                        TextEntry::make('image')
                            ->label('Operating System'),

                        TextEntry::make('web_server')
                            ->label('Web Server'),

                        TextEntry::make('database_type')
                            ->label('Database'),

                        TextEntry::make('nodejs')
                            ->label('Node.js')
                            ->formatStateUsing(fn ($state) => $state ? 'Yes' : 'No'),
                    ]),

                Section::make('ServerAvatar Information')
                    ->schema([
                        TextEntry::make('serveravatar_server_id')
                            ->label('ServerAvatar ID'),

                        TextEntry::make('serveravatar_response')
                            ->label('ServerAvatar Response')
                            ->json()
                            ->visible(fn ($record) => !empty($record->serveravatar_response)),
                    ]),

                Section::make('Status Log')
                    ->schema([
                        RepeatableEntry::make('status_log')
                            ->label('Progress Log')
                            ->schema([
                                TextEntry::make('timestamp')
                                    ->label('Time'),

                                TextEntry::make('status')
                                    ->label('Status')
                                    ->badge(),

                                TextEntry::make('message')
                                    ->label('Message'),
                            ])
                            ->visible(fn ($record) => !empty($record->status_log)),
                    ]),

                Section::make('Timing')
                    ->schema([
                        TextEntry::make('started_at')
                            ->label('Started At')
                            ->dateTime(),

                        TextEntry::make('completed_at')
                            ->label('Completed At')
                            ->dateTime(),
                    ]),

                Section::make('Error Information')
                    ->schema([
                        TextEntry::make('failure_reason')
                            ->label('Failure Reason'),
                    ])
                    ->visible(fn ($record) => !empty($record->failure_reason)),
            ]);
    }
}