<?php

namespace App\Filament\Resources\ServerProviderResource\Pages;

use App\Filament\Resources\ServerProviderResource;
use App\Services\CloudProviderFactory;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditServerProvider extends EditRecord
{
    protected static string $resource = ServerProviderResource::class;

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->label('Provider Name'),

            Select::make('provider')
                ->required()
                ->options([
                    'linode' => 'Linode',
                    'hetzner' => 'Hetzner Cloud',
                    'vultr' => 'Vultr',
                    'digitalocean' => 'DigitalOcean',
                ])
                ->disabled()
                ->helperText('Provider type cannot be changed'),

            TextInput::make('api_key')
                ->required()
                ->password()
                ->maxLength(255)
                ->label('API Key')
                ->helperText('Leave blank to keep current key'),

            Toggle::make('is_active')
                ->label('Active'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('validate')
                ->label('Validate Credentials')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->action(function ($record) {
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