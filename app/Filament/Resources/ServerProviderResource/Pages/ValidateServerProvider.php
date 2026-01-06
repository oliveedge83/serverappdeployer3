<?php

namespace App\Filament\Resources\ServerProviderResource\Pages;

use App\Filament\Resources\ServerProviderResource;
use App\Models\ServerProvider;
use App\Services\CloudProviderFactory;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class ValidateServerProvider extends EditRecord
{
    protected static string $resource = ServerProviderResource::class;

    public static function getNavigationLabel(): string
    {
        return 'Validate Provider';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-check-circle';
    }

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->label('Provider Name')
                ->disabled(),

            TextInput::make('provider')
                ->required()
                ->maxLength(50)
                ->label('Provider Type')
                ->disabled(),

            TextInput::make('api_key')
                ->required()
                ->password()
                ->maxLength(255)
                ->label('API Key')
                ->disabled(),

            \Filament\Forms\Components\Placeholder::make('validation_status')
                ->label('Validation Status')
                ->content(function (ServerProvider $record) {
                    if ($record->is_validated) {
                        return "✅ Validated on {$record->last_validated_at?->format('Y-m-d H:i:s')}";
                    }
                    return '❌ Not validated yet';
                }),

            \Filament\Forms\Components\Placeholder::make('validation_response')
                ->label('Last Validation Response')
                ->visible(fn (ServerProvider $record) => !empty($record->validation_response))
                ->content(fn (ServerProvider $record) => json_encode($record->validation_response, JSON_PRETTY_PRINT)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('validate')
                ->label('Validate Credentials')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->action(function (ServerProvider $record) {
                    try {
                        $provider = CloudProviderFactory::make($record);
                        $result = $provider->validateCredentials();

                        $record->update([
                            'is_validated' => $result['valid'],
                            'last_validated_at' => now(),
                            'validation_response' => $result['response'],
                        ]);

                        if ($result['valid']) {
                            Notification::make()
                                ->title('Validation Successful')
                                ->body('Your API credentials have been validated successfully.')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Validation Failed')
                                ->body($result['error'] ?? 'Invalid credentials')
                                ->danger()
                                ->send();
                        }
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Validation Error')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),

            \Filament\Actions\DeleteAction::make(),
        ];
    }
}