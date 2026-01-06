<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServerProviderResource\Pages;
use App\Models\ServerProvider;
use App\Services\CloudProviderFactory;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Filament\Actions;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Support\Facades\Log;

class ServerProviderResource extends Resource
{
    protected static ?string $model = ServerProvider::class;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->label('Provider Name')
                    ->placeholder('My Hetzner Account'),

                Forms\Components\Select::make('provider')
                    ->required()
                    ->options([
                        'linode' => 'Linode',
                        'hetzner' => 'Hetzner Cloud',
                        'vultr' => 'Vultr',
                        'digitalocean' => 'DigitalOcean',
                    ])
                    ->reactive()
                    ->afterStateUpdated(fn ($state, callable $set) => $set('api_key', null)),

                Forms\Components\TextInput::make('api_key')
                    ->required()
                    ->password()
                    ->maxLength(255)
                    ->label('API Key')
                    ->helperText(fn ($get) => match($get('provider')) {
                        'linode' => 'Get your API key from Linode Cloud Manager > API Tokens',
                        'hetzner' => 'Get your API key from Hetzner Cloud Console > Security > API tokens',
                        'vultr' => 'Get your API key from Vultr Customer Portal > Account > API',
                        'digitalocean' => 'Get your API key from DigitalOcean Control Panel > API',
                        default => 'Enter your cloud provider API key'
                    }),

                Forms\Components\Toggle::make('is_active')
                    ->default(true)
                    ->label('Active'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\BadgeColumn::make('provider')
                    ->colors([
                        'primary' => 'linode',
                        'success' => 'hetzner',
                        'warning' => 'vultr',
                        'info' => 'digitalocean',
                    ]),

                Tables\Columns\IconColumn::make('is_validated')
                    ->boolean()
                    ->label('Validated'),

                Tables\Columns\IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active'),

                Tables\Columns\TextColumn::make('last_validated_at')
                    ->dateTime()
                    ->label('Last Validated')
                    ->sortable(),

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

                Tables\Filters\TernaryFilter::make('is_validated')
                    ->label('Validation Status'),
            ])
            ->actions([
                Actions\Action::make('validate')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->action(function (ServerProvider $record) {
                        Log::info('ServerProvider Validation: Starting validation', [
                            'record_id' => $record->id,
                            'provider' => $record->provider,
                            'user_id' => $record->user_id,
                        ]);
                        
                        try {
                            Log::info('ServerProvider Validation: Creating provider service', [
                                'provider_class' => CloudProviderFactory::class,
                            ]);
                            
                            $provider = CloudProviderFactory::make($record);
                            
                            Log::info('ServerProvider Validation: Calling validateCredentials', [
                                'provider_type' => get_class($provider),
                            ]);
                            
                            $result = $provider->validateCredentials();
                            
                            Log::info('ServerProvider Validation: Result received', [
                                'valid' => $result['valid'],
                                'has_response' => isset($result['response']),
                                'has_error' => isset($result['error']),
                                'error' => $result['error'] ?? 'none',
                            ]);

                            $record->update([
                                'is_validated' => $result['valid'],
                                'last_validated_at' => now(),
                                'validation_response' => $result['response'],
                            ]);

                            if ($result['valid']) {
                                Log::info('ServerProvider Validation: SUCCESS', [
                                    'record_id' => $record->id,
                                    'provider' => $record->provider,
                                ]);
                                
                                Notification::make()
                                    ->title('Validation Successful')
                                    ->success()
                                    ->send();
                            } else {
                                Log::error('ServerProvider Validation: FAILED', [
                                    'record_id' => $record->id,
                                    'provider' => $record->provider,
                                    'error' => $result['error'] ?? 'Invalid credentials',
                                ]);
                                
                                Notification::make()
                                    ->title('Validation Failed')
                                    ->body($result['error'] ?? 'Invalid credentials')
                                    ->danger()
                                    ->send();
                            }
                        } catch (\Exception $e) {
                            Log::error('ServerProvider Validation: EXCEPTION', [
                                'record_id' => $record->id,
                                'provider' => $record->provider,
                                'message' => $e->getMessage(),
                                'trace' => $e->getTraceAsString(),
                            ]);
                            
                            Notification::make()
                                ->title('Validation Error')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->where('user_id', auth()->id()));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServerProviders::route('/'),
            'create' => Pages\CreateServerProvider::route('/create'),
            'edit' => Pages\EditServerProvider::route('/{record}/edit'),
        ];
    }
}