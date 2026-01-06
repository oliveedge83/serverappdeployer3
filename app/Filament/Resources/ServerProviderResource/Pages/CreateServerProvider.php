<?php

namespace App\Filament\Resources\ServerProviderResource\Pages;

use App\Filament\Resources\ServerProviderResource;
use App\Services\CloudProviderFactory;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateServerProvider extends CreateRecord
{
    protected static string $resource = ServerProviderResource::class;

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(255)
                ->label('Provider Name')
                ->placeholder('My Hetzner Account'),

            Select::make('provider')
                ->required()
                ->options([
                    'linode' => 'Linode',
                    'hetzner' => 'Hetzner Cloud',
                    'vultr' => 'Vultr',
                    'digitalocean' => 'DigitalOcean',
                ])
                ->reactive()
                ->afterStateUpdated(fn ($state, callable $set) => $set('api_key', null))
                ->helperText('Select your cloud provider'),

            TextInput::make('api_key')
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

            Toggle::make('is_active')
                ->default(true)
                ->label('Active')
                ->helperText('Enable or disable this provider account'),
        ];
    }

    protected function afterCreate(): void
    {
        // Auto-validate the credentials after creation
        try {
            $provider = CloudProviderFactory::make($this->record);
            $result = $provider->validateCredentials();

            $this->record->update([
                'is_validated' => $result['valid'],
                'last_validated_at' => now(),
                'validation_response' => $result['response'],
            ]);

            if ($result['valid']) {
                Notification::make()
                    ->title('Provider Added Successfully')
                    ->body('Your credentials have been validated and the provider is ready to use.')
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title('Validation Warning')
                    ->body('Provider was added but credentials could not be validated. Please check your API key and try validating later.')
                    ->warning()
                    ->send();
            }
        } catch (\Exception $e) {
            Notification::make()
                ->title('Validation Error')
                ->body('Provider was added but validation failed: ' . $e->getMessage())
                ->warning()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}