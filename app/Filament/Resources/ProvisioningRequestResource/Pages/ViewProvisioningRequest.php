<?php

namespace App\Filament\Resources\ProvisioningRequestResource\Pages;

use App\Filament\Resources\ProvisioningRequestResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewProvisioningRequest extends ViewRecord
{
    protected static string $resource = ProvisioningRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('downloadCredentials')
                ->label('Download Credentials')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->url(fn () => route('provisioning.credentials.download', $this->record->id))
                ->visible(fn () => $this->record->isComplete())
                ->disabled(fn () => !$this->record->isComplete()),
        ];
    }

    protected function getFormSchema(): array
    {
        return [
            \Filament\Forms\Components\View::make('livewire.provisioning-status-tracker')
                ->viewData([
                    'request' => $this->record,
                ]),
        ];
    }
}
