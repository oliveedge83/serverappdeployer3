<?php

namespace App\Filament\Resources\ProvisionedServers\Pages;

use App\Filament\Resources\ProvisionedServers\ProvisionedServerResource;
use App\Models\ProvisionedServer;
use App\Services\SshClientService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewProvisionedServer extends ViewRecord
{
    protected static string $resource = ProvisionedServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runCommand')
                ->label('Run Command')
                ->icon('heroicon-o-terminal')
                ->color('primary')
                ->form([
                    Select::make('command')
                        ->label('Select Command')
                        ->options(app(SshClientService::class)->getDiagnosticCommands())
                        ->required()
                        ->searchable()
                        ->placeholder('Select a diagnostic command'),
                ])
                ->action(function (array $data, ProvisionedServer $record) {
                    $sshClient = app(SshClientService::class);
                    $command = $data['command'];
                    
                    // Execute the command
                    $result = $sshClient->executeCommand($record, $command);
                    
                    // Display result in a modal or notification
                    if ($result['error']) {
                        Notification::make()
                            ->title('Command Failed')
                            ->danger()
                            ->body("Error: {$result['error']}")
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Command Executed')
                            ->success()
                            ->body("Exit Status: {$result['exit_status']}")
                            ->send();
                        
                        // Log the command execution
                        \Log::info("SSH command executed by user", [
                            'user_id' => Auth::id(),
                            'server_id' => $record->id,
                            'server_name' => $record->name,
                            'command' => $command,
                            'exit_status' => $result['exit_status'],
                            'output_length' => strlen($result['output'])
                        ]);
                    }
                })
                ->visible(fn (ProvisionedServer $record) => $record->status === 'ready')
                ->authorize('runCommand', ProvisionedServer::class),
        ];
    }
}
