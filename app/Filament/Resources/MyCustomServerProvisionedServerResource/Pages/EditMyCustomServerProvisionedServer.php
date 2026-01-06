<?php

namespace App\Filament\Resources\MyCustomServerProvisionedServerResource\Pages;

use App\Filament\Resources\MyCustomServerProvisionedServerResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMyCustomServerProvisionedServer extends EditRecord
{
    protected static string $resource = MyCustomServerProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Encrypt sensitive fields before saving
        $passwordFields = [
            'root_password',
            'generated_ssh_private_key',
            'app_system_password',
            'database_password',
            'wp_admin_password',
        ];

        foreach ($passwordFields as $field) {
            if (!empty($data[$field])) {
                $data[$field] = encrypt($data[$field]);
            } elseif (isset($this->record->{$field})) {
                // Keep existing value if empty
                unset($data[$field]);
            }
        }

        return $data;
    }

    protected function afterSave(): void
    {
        // Add status log entry for the update
        $this->record->addStatusLog('updated', 'Server configuration updated via Filament');
    }
}
