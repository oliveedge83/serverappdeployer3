<?php

namespace App\Filament\Resources\ProvisionedServers\Tables;

use App\Models\ProvisionedServer;
use App\Services\SshClientService;
use App\Filament\Resources\ProvisionedServers\ProvisionedServerResource;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class ProvisionedServersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')
                    ->label('Server Name')
                    ->sortable()
                    ->searchable(),
                \Filament\Tables\Columns\TextColumn::make('provider')
                    ->label('Provider')
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('ip_address')
                    ->label('IP Address')
                    ->sortable()
                    ->searchable(),
                \Filament\Tables\Columns\TextColumn::make('region')
                    ->label('Region')
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('size_slug')
                    ->label('Size')
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'provisioning' => 'warning',
                        'ready' => 'success',
                        'failed' => 'danger',
                        default => 'secondary',
                    })
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('web_server')
                    ->label('Web Server')
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('database_type')
                    ->label('Database')
                    ->sortable(),
                \Filament\Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('provider')
                    ->options([
                        'hetzner' => 'Hetzner',
                        'custom_vps' => 'Custom VPS',
                    ]),
                \Filament\Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'provisioning' => 'Provisioning',
                        'ready' => 'Ready',
                        'failed' => 'Failed',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('checkReachable')
                    ->label('Check Reachable')
                    ->icon(fn (ProvisionedServer $record): string => self::getConnectionStatus($record)['connected'] ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
                    ->color(fn (ProvisionedServer $record): string => self::getConnectionStatus($record)['connected'] ? 'success' : 'danger')
                    ->action(function (ProvisionedServer $record) {
                        // This action will be handled by the modal or direct action
                        session()->flash('connection_status', self::getConnectionStatus($record));
                    })
                    ->modalHeading('Server Connection Status')
                    ->modalDescription(fn (ProvisionedServer $record) => self::getConnectionStatus($record)['message'])
                    ->modalSubmitAction(false)
                    ->modalCancelAction(false)
                    ->modalCancelActionLabel('Close')
                    ->extraAttributes(['class' => 'check-reachable-btn']),
                
                Action::make('serverDetails')
                    ->label('Server Details')
                    ->icon('heroicon-o-information-circle')
                    ->color('primary')
                    ->url(fn (ProvisionedServer $record) => ProvisionedServerResource::getUrl('details', ['record' => $record]))
                    ->openUrlInNewTab()
                    ->hidden(fn (ProvisionedServer $record): bool => !self::getConnectionStatus($record)['connected'])
                    ->disabled(fn (ProvisionedServer $record): bool => !self::getConnectionStatus($record)['connected']),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                // User-scoped query - only show servers owned by the authenticated user
                return $query->where('user_id', auth()->id());
            });
    }

    /**
     * Get connection status for a server with caching.
     */
    private static function getConnectionStatus(ProvisionedServer $server): array
    {
        $cacheKey = "server_connection_status_{$server->id}";
        $cacheTime = 5; // Cache for 5 minutes

        return Cache::remember($cacheKey, now()->addMinutes($cacheTime), function () use ($server) {
            $sshClient = app(SshClientService::class);
            return $sshClient->testConnection($server);
        });
    }
}
