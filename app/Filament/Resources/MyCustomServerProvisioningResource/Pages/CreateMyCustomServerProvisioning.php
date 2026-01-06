<?php

namespace App\Filament\Resources\MyCustomServerProvisioningResource\Pages;

use App\Filament\Resources\MyCustomServerProvisioningResource;
use App\Jobs\MyCustomServerProvisioningJob;
use App\Services\ServerAvatarService;
use Filament\Actions;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class CreateMyCustomServerProvisioning extends CreateRecord
{
    use CreateRecord\Concerns\HasWizard;

    protected static string $resource = MyCustomServerProvisioningResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        try {
            // Remove confirmation field - it's only for user agreement, not stored in DB
            unset($data['confirmation']);
            
            // Generate random application name if not provided
            if (empty($data['application_name'])) {
                $data['application_name'] = $this->generateRandomApplicationName();
            }

            // Encrypt sensitive data
            if (isset($data['root_password'])) {
                $data['root_password'] = encrypt($data['root_password']);
            }
            if (isset($data['app_system_password'])) {
                $data['app_system_password'] = encrypt($data['app_system_password']);
            }
            if (isset($data['database_password'])) {
                $data['database_password'] = encrypt($data['database_password']);
            }
            if (isset($data['wp_admin_password'])) {
                $data['wp_admin_password'] = encrypt($data['wp_admin_password']);
            }

            // This is the data that will be passed to MyCustomServerProvisioning::create()
            return [
                'user_id' => auth()->id(),
                'status' => 'pending',
                'started_at' => now(),
                ...$data
            ];
        } catch (\Exception $e) {
            \Log::error('MyCustomServerProvisioning form validation failed: ' . $e->getMessage());
            \Log::error('Form data: ' . json_encode($data));
            throw $e;
        }
    }

    protected function afterCreate(): void
    {
        // Dispatch the provisioning job
        MyCustomServerProvisioningJob::dispatch($this->record)->onQueue('custom_provisioning');
    }

    private function generateRandomApplicationName(): string
    {
        $letters = 'abcdefghijklmnopqrstuvwxyz';
        $name = '';
        for ($i = 0; $i < 10; $i++) {
            $name .= $letters[random_int(0, strlen($letters) - 1)];
        }
        
        $dateSuffix = now()->format('Ymd');
        return $name . $dateSuffix;
    }

    protected function getSteps(): array
    {
        return [
            Step::make('Server Details')
                ->description('Provide your server information')
                ->schema([
                    Forms\Components\TextInput::make('server_name')
                        ->label('Server Name')
                        ->helperText('12-character alphabetic string (no dashes or special characters)')
                        ->required()
                        ->maxLength(12)
                        ->regex('/^[a-zA-Z]{12}$/'),
                    Forms\Components\TextInput::make('server_ip')
                        ->label('Server IP Address')
                        ->helperText('The IPv4 address of your server')
                        ->required()
                        ->ip(),
                    Forms\Components\TextInput::make('root_password')
                        ->label('Root Password')
                        ->helperText('Your server\'s root password')
                        ->password()
                        ->required(),
                    Forms\Components\TextInput::make('ssh_port')
                        ->label('SSH Port')
                        ->helperText('SSH port (usually 22)')
                        ->default(22)
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(65535),
                ]),
            
            Step::make('Web Server & Database')
                ->description('Select your preferred web server and database')
                ->schema([
                    Forms\Components\Select::make('web_server')
                        ->label('Web Server')
                        ->options([
                            'nginx' => 'Nginx',
                            'apache2' => 'Apache2',
                            'openlitespeed' => 'OpenLiteSpeed',
                            'mern' => 'MERN Stack',
                        ])
                        ->default('nginx')
                        ->required(),
                    Forms\Components\Select::make('database_type')
                        ->label('Database')
                        ->options(fn(Get $get) => match ($get('web_server')) {
                            'mern' => ['mongodb' => 'MongoDB'],
                            default => ['mysql' => 'MySQL', 'mariadb' => 'MariaDB'],
                        })
                        ->default('mysql')
                        ->required(),
                    Forms\Components\Toggle::make('nodejs')
                        ->label('Install Node.js')
                        ->helperText('Enable Node.js runtime for JavaScript applications')
                        ->default(false),
                ]),
            
            Step::make('Application')
                ->description('Choose which application to install')
                ->schema([
                    Forms\Components\Select::make('application')
                        ->label('Application')
                        ->options(function (Get $get) {
                            $webServer = $get('web_server');
                            
                            // Server type restrictions
                            if ($webServer === 'openlitespeed') {
                                return [
                                    'wordpress' => 'WordPress',
                                    'wordpress_recipe' => 'WordPress Recipe (Clone)',
                                    'custom' => 'Custom PHP Application',
                                ];
                            }
                            
                            if ($webServer === 'mern') {
                                return [
                                    'uptimekuma' => 'Uptime Kuma',
                                    'nodered' => 'Node-RED',
                                    'n8n' => 'n8n',
                                    'nodebb' => 'NodeBB',
                                ];
                            }
                            
                            // For nginx and apache - all PHP applications
                            return [
                                'wordpress' => 'WordPress',
                                'wordpress_recipe' => 'WordPress Recipe (Clone)',
                                'custom' => 'Custom PHP Application',
                                'joomla' => 'Joomla',
                                'prestashop' => 'PrestaShop',
                                'craftcms' => 'Craft CMS',
                                'mautic' => 'Mautic',
                                'akaunting' => 'Akaunting',
                                'statamic' => 'Statamic',
                            ];
                        })
                        ->disableOptionWhen(function ($value, Get $get) {
                            $webServer = $get('web_server');
                            
                            // OpenLiteSpeed restrictions
                            if ($webServer === 'openlitespeed' && !in_array($value, ['wordpress', 'wordpress_recipe', 'custom'])) {
                                return true;
                            }
                            
                            return false;
                        })
                        ->required(),
                    
                    // Conditionally show for WordPress Recipe (Clone)
                    Forms\Components\Select::make('application_id')
                        ->label('Recipe to Clone')
                        ->options([
                            '117397' => 'Blog',
                            '115405' => 'LMS',
                        ])
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress_recipe'),

                    // Conditionally show for standard WordPress
                    Forms\Components\Select::make('site_language')
                        ->label('WordPress Language')
                        ->options(fn(ServerAvatarService $s) => $s->getWpLanguages())
                        ->searchable()
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                    
                    Forms\Components\Select::make('timezone')
                        ->label('WordPress Timezone')
                        ->options(fn(ServerAvatarService $s) => $s->getTimezones())
                        ->searchable()
                        ->required()
                        ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                ]),
            
            Step::make('Domain & Credentials')
                ->description('Configure domain and application credentials')
                ->schema([
                    Forms\Components\TextInput::make('domain')
                        ->label('Domain Name')
                        ->helperText('e.g., example.com')
                        ->required()
                        ->visible(fn(Get $get) => !empty($get('application'))),
                    Forms\Components\Toggle::make('www_enabled')
                        ->label('Enable www-redirect')
                        ->default(true)
                        ->visible(fn(Get $get) => !empty($get('application'))),
                    
                    Section::make('Generated Credentials')
                        ->description('Leave blank to auto-generate secure credentials')
                        ->schema([
                            Forms\Components\TextInput::make('application_name')
                                ->label('Application Name')
                                ->helperText('Optional. If left blank, a random name will be generated.')
                                ->visible(fn(Get $get) => !empty($get('application'))),
                            Forms\Components\Select::make('php_version')
                                ->label('PHP Version')
                                ->options([
                                    '7.4' => 'PHP 7.4',
                                    '8.0' => 'PHP 8.0',
                                    '8.1' => 'PHP 8.1',
                                    '8.2' => 'PHP 8.2',
                                    '8.3' => 'PHP 8.3',
                                ])
                                ->default('8.2')
                                ->required()
                                ->visible(fn(Get $get) => in_array($get('application'), ['custom', 'wordpress', 'joomla', 'prestashop', 'craftcms', 'mautic', 'akaunting', 'statamic'])),
                            Forms\Components\TextInput::make('app_system_user')
                                ->label('System User')
                                ->visible(fn(Get $get) => !empty($get('application'))),
                            Forms\Components\TextInput::make('app_system_password')
                                ->label('System User Password')
                                ->password()
                                ->visible(fn(Get $get) => !empty($get('application'))),
                            Forms\Components\TextInput::make('database_name')
                                ->label('Database Name')
                                ->visible(fn(Get $get) => !empty($get('application'))),
                            Forms\Components\TextInput::make('database_user')
                                ->label('Database User')
                                ->visible(fn(Get $get) => !empty($get('application'))),
                            Forms\Components\TextInput::make('database_password')
                                ->label('Database Password')
                                ->password()
                                ->visible(fn(Get $get) => !empty($get('application'))),
                        ])->columns(2),
                    
                    // WordPress Configuration
                    Section::make('WordPress Configuration')
                        ->description('Configure WordPress settings')
                        ->schema([
                            Forms\Components\TextInput::make('wp_admin_email')
                                ->label('Admin Email')
                                ->email()
                                ->required()
                                ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                            Forms\Components\TextInput::make('wp_admin_user')
                                ->label('Admin Username')
                                ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                            Forms\Components\TextInput::make('wp_admin_password')
                                ->label('Admin Password')
                                ->password()
                                ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                            Forms\Components\TextInput::make('wp_site_title')
                                ->label('Site Title')
                                ->required()
                                ->visible(fn(Get $get) => $get('application') === 'wordpress'),
                            Forms\Components\Checkbox::make('wp_lscache')
                                ->label('Install LiteSpeed Cache Plugin')
                                ->visible(fn(Get $get) => $get('web_server') === 'openlitespeed'),
                        ])->columns(2),
                ]),
            
            Step::make('Review & Provision')
                ->description('Review your configuration before deploying')
                ->schema([
                    Forms\Components\Placeholder::make('summary')
                        ->label('Summary')
                        ->content(function (Get $get) {
                            $summary = "Server Name: {$get('server_name')}\n";
                            $summary .= "Server IP: {$get('server_ip')}\n";
                            $summary .= "SSH Port: {$get('ssh_port')}\n";
                            $summary .= "Web Server: " . Str::title($get('web_server')) . "\n";
                            $summary .= "Database: " . Str::title($get('database_type')) . "\n";
                            $summary .= "Node.js: " . ($get('nodejs') ? 'Yes' : 'No') . "\n";
                            
                            if ($get('application')) {
                                $summary .= "Application: " . Str::title($get('application')) . "\n";
                                $summary .= "Domain: {$get('domain')}\n";
                            }
                            
                            return new HtmlString('<pre>' . e($summary) . '</pre>');
                        }),
                    Forms\Components\Checkbox::make('confirmation')
                        ->label('I confirm the details are correct and I am ready to provision.')
                        ->required()
                        ->live(),
                ]),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Remove confirmation field if present
        unset($data['confirmation']);
        
        return $data;
    }
}
